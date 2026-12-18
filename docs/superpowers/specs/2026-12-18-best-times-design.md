# „Beste Zeit für Strom“ – Entwurf

Stand: 18.12.2026. Gehört zu Phase 6 in `docs/PLAN.md`. Lizenzprüfung der Energy-Charts-API siehe dort.

## Ziel

Bürgerinnen und Bürger sehen für heute und morgen, wann Strom besonders grün und günstig ist, und können
danach E-Auto-Laden, Waschmaschine oder Spülmaschine planen („Heute 11–14 Uhr“).

Erfolgskriterien:
- Pro Tag genau ein empfohlenes Zeitfenster, als Text und als Stundenband.
- Die Empfehlung für morgen erscheint am selben Tag, sobald die Day-Ahead-Preise veröffentlicht sind.
- Ein Ausfall von Energy-Charts beeinträchtigt die Einstrahlung und das übrige Dashboard nicht.
- Gewichte und Annahmen sind auf `/ueber` erklärt, die Quellen stehen im Footer.

## Entscheidungen

| Frage | Entscheidung |
|-------|--------------|
| Bewertung | Gewichteter Mix aus Erneuerbaren-Anteil im Netz, Börsenpreis und lokaler PV, Schwerpunkt Netz |
| Darstellung | Text mit dem Fenster oben, Stundenband darunter |
| Abruf | Im bestehenden 15-Minuten-Cron, nur wenn nötig, kein eigener KAS-Cronjob |
| Morgen ohne Preise | Keine vorläufige Empfehlung, stattdessen „Empfehlung ab etwa 13 Uhr“ |

## Datenquellen

Alle über die API von Energy-Charts (Fraunhofer ISE), nie über die Chart-JSON-Dateien der Website.

- **Preis:** `GET /v2/price?bzn=DE-LU&start=…&end=…`, Day-Ahead in €/MWh, 15-Minuten-Raster.
  Das Feld `license` muss „CC BY 4.0“ enthalten, sonst bricht der Abruf ab (andere Gebotszonen sind nur
  für private Nutzung freigegeben).
- **Erneuerbaren-Anteil:** `GET /v2/ren_share_forecast?country=de`, Prognose des Anteils an
  der Last in Prozent.
- **Lokale PV:** vorhandene Tabelle `generation_estimate` (Open-Meteo-Prognose, 2 Tage).

Basis-URL, Pfade, Parameter und das genaue Antwortformat sind aus der Sandbox nicht prüfbar; die Pfade folgen
der Lizenzprüfung in `docs/PLAN.md`. Erster Schritt der Umsetzung:
Der Betreiber liefert je eine echte Antwort, die als Fixture unter `tests/Fixtures/energy-charts/` abgelegt wird.
Parser und Tests richten sich danach.

Rate-Limits laut API: etwa 2 Anfragen pro Minute für `price`. Pro Abruf werden genau zwei Anfragen gestellt.

## Datenmodell

Neue Entity `GridSignal`, Tabelle `grid_signal`:

| Feld | Typ | Bedeutung |
|------|-----|-----------|
| `timestamp` | datetime_immutable, eindeutig | Beginn des 15-Minuten-Intervalls, UTC |
| `priceEurMwh` | float, nullable | Day-Ahead-Preis |
| `renewableShare` | float, nullable | Erneuerbaren-Anteil in Prozent (0–100) |
| `fetchedAt` | datetime_immutable | Zeitpunkt des letzten Abrufs dieses Werts |

Upsert pro Zeitstempel. Werte älter als 7 Tage werden beim Abruf gelöscht. Neue Doctrine-Migration.

## Bewertung

Der `BestTimeCalculator` arbeitet auf Stunden in lokaler Zeit (Europe/Berlin). Eine lokale Stunde fasst die
15-Minuten-Werte als Mittelwert zusammen. Tage mit Zeitumstellung haben 23 bzw. 25 Stunden.

Teilwerte pro Stunde, jeweils 0 bis 1:
- **Netz** = Erneuerbaren-Anteil / 100 (absolut, damit ein grauer Tag nicht künstlich gut aussieht)
- **Preis** = (Maximum − Preis) / (Maximum − Minimum) über die Stunden desselben Tages; sind alle Preise gleich: 0,5
- **PV** = PV-Leistung / höchste PV-Leistung beider Tage; liefert die PV an beiden Tagen nichts: 0

Gesamtwert = 0,5 × Netz + 0,3 × Preis + 0,2 × PV.

Eine Stunde ohne Preis hat keinen Gesamtwert. Im Band ist sie als „keine Daten“ markiert, und sie kann nicht Teil
eines Fensters sein.

Eine Stunde mit Preis, aber ohne Erneuerbaren-Anteil wird nur nach Preis und PV bewertet, mit hochgerechneten
Gewichten: (0,3 × Preis + 0,2 × PV) / 0,5. Energy-Charts prognostiziert den Erneuerbaren-Anteil nur für den laufenden
Tag (geprüft am 18.12.2026 mit `/ren_share_forecast`, `/signal` und `/v2/signal`), die Preise für morgen gibt es
dagegen ab etwa 13 Uhr. Der Tag bekommt dann `withoutGridForecast: true`, und die Karte zeigt „Ohne Netzprognose: nur
Börsenpreis und Solarprognose“. Entscheidung des Betreibers vom 18.12.2026.

Fenster: die zusammenhängenden 3 Stunden mit dem höchsten durchschnittlichen Gesamtwert. Bei Gleichstand gilt das
frühere Fenster. Für heute zählen nur Stunden, die noch nicht begonnen haben. Gibt es keine 3 passenden Stunden
mehr, hat der Tag kein Fenster.

Morgen gilt als `pending`, solange für keine Stunde von morgen ein Preis vorliegt. Dann liefert die API für morgen
weder Stunden noch Fenster.

### Konfiguration (`config/packages/singoldstrom.yaml`)

```yaml
app.best_times.weight_renewable: 0.5
app.best_times.weight_price: 0.3
app.best_times.weight_pv: 0.2
app.best_times.window_hours: 3
# Day-Ahead-Preise erscheinen gegen 13 Uhr; ab dann wird auf die Werte für morgen gewartet
app.best_times.publish_hour: 13
# Erneuerbaren-Prognose auffrischen, wenn der letzte Abruf älter ist
app.best_times.refresh_hours: 3
# Ab dieser Stunde meldet das Monitoring fehlende Preise für morgen
app.best_times.stale_hour: 15
app.best_times.retention_days: 7
```

Die Gewichte und die Fensterlänge gehen über `GET /api/meta` an `/ueber`.

## Backend

Neuer Namespace `src/Grid/`:

- **`EnergyChartsClient`**: holt Preis und Erneuerbaren-Anteil (zwei Anfragen, `timeout` 15 s) und liefert je eine
  Reihe Zeitstempel → Wert. Prüft das Lizenzfeld des Preises. Fehlerhafte Antworten führen zu einer
  `RuntimeException` mit verständlicher Meldung; bei HTTP 429 wird `Retry-After` in der Meldung genannt, aber nicht
  abgewartet.
- **`GridSignalUpdater`**: entscheidet, ob ein Abruf nötig ist, speichert per Upsert und räumt alte Werte ab. Abruf,
  wenn
  - der letzte Abruf länger als `refresh_hours` zurückliegt oder es noch keinen gibt, oder
  - es nach `publish_hour` Uhr lokaler Zeit ist und für morgen noch kein Preis vorliegt.

  Gibt eine kurze Meldung zurück: `grid signals updated`, leer bei übersprungenem Abruf, oder
  `grid signals failed: …`.
- **`BestTimeCalculator`**: reine Logik ohne I/O, siehe Abschnitt Bewertung.
- **`BestTimesProvider`**: liest Signale und PV-Schätzung für heute und morgen, ruft den Calculator auf und baut die
  API-Antwort.

Einbindung: Der `IrradianceUpdater` ruft nach Prognose und Satellitenkorrektur den `GridSignalUpdater` auf und hängt
dessen Meldung an die Lauf-Meldung an. Fehler von Energy-Charts lassen den Einstrahlungs-Lauf nie scheitern.

### Endpoint `GET /api/best-times`

`#[Cache(maxage: 300, public: true)]`, wie die übrigen öffentlichen Endpoints.

```json
{
  "days": [
    {
      "date": "2026-12-18",
      "pending": false,
      "withoutGridForecast": false,
      "window": {"from": "11:00", "to": "14:00"},
      "hours": [
        {"start": "2026-12-18T00:00:00+01:00", "score": 0.42, "renewableShare": 61.0, "priceEurMwh": 87.3, "pvKw": 0.0}
      ]
    },
    {"date": "2026-12-19", "pending": true, "window": null, "hours": []}
  ],
  "updatedAt": "2026-12-18T13:15:02+01:00",
  "attribution": "Börsenstrompreise: Bundesnetzagentur | SMARD.de (CC BY 4.0) via Energy-Charts. Erneuerbaren-Anteil: Energy-Charts / Fraunhofer ISE (CC BY 4.0)"
}
```

`score`, `renewableShare` und `priceEurMwh` sind `null`, wenn Werte fehlen. `window` ist `null`, wenn es kein
Fenster gibt.

### Monitoring

`DataHealth` meldet „Die Strompreise für morgen fehlen.“, wenn es nach `stale_hour` Uhr lokaler Zeit ist und für
morgen kein Preis vorliegt. Die Mail läuft über den vorhandenen `AdminNotifier`.

## Frontend

Neuer Abschnitt „Beste Zeit für Strom“ auf der Startseite, direkt nach dem Hinweisband „grün laden“ und vor dem
PV-Zubau (in `docs/DESIGN.md` als Punkt 4b ergänzen). Daten über `useApi('/api/best-times')`.

- Karte mit zwei Spalten „Heute“ und „Morgen“, unter etwa 900 px untereinander.
- **Text** pro Spalte: Fenster groß („11–14 Uhr“), darunter klein „E-Auto laden, Waschmaschine, Spülmaschine“.
  Pending: „Empfehlung ab etwa 13 Uhr“. Kein Fenster mehr: „Für heute keine Empfehlung mehr“.
- **Stundenband**: eine Zelle pro Stunde, eingefärbt nach `score` in einer Skala aus Abstufungen von `teal`.
  Das Fenster ist umrandet, vergangene Stunden von heute sind abgeschwächt, Stunden ohne Daten schraffiert.
  Achse bei 0, 6, 12, 18 und 24 Uhr. Die neuen Farbtokens für hell und dunkel werden bei der Umsetzung mit dem
  dataviz-Skill festgelegt und in `docs/DESIGN.md` eingetragen. `sun` wird nicht verwendet.
- **Tooltip** am Desktop: Uhrzeit, Erneuerbaren-Anteil, Börsenpreis in ct/kWh mit dem Hinweis „ohne Steuern und
  Netzentgelte“, lokale PV in kW.
- **Aufklapper** „Stundenwerte anzeigen“ mit einer Tabelle derselben Werte, für Touch und Screenreader.
- **Barrierefreiheit**: Das Band hat `role="img"` und ein `aria-label` wie „Beste Zeit heute 11 bis 14 Uhr“;
  dazu die vorhandene `ChartTable`. Das Fenster steht immer auch als Text da.
- **Footer**: Quellentext aus `attribution` ergänzen.
- **`/ueber`**: Abschnitt mit Gewichten, Fensterlänge und dem Hinweis, dass es sich um eine Schätzung und keine
  Tarifberatung handelt.

## Fehlerfälle

| Fall | Verhalten |
|------|-----------|
| Energy-Charts nicht erreichbar, 429 oder kaputte Antwort | Einstrahlungs-Lauf erfolgreich, Meldung `grid signals failed: …`, nächster Lauf versucht es erneut |
| Lizenzfeld nicht CC BY 4.0 | Abruf bricht ab, nichts wird gespeichert, Meldung nennt das Lizenzfeld |
| Preise für morgen fehlen | Morgen `pending`; nach 15 Uhr Monitoring-Mail |
| Keine Signale für heute | Heute ohne Fenster, Band zeigt „keine Daten“ |
| Endpoint ohne Daten | Abschnitt zeigt einen Platzhalter wie die übrigen Kacheln |

## Tests

- **Calculator** (Unit): Gewichtung, Normalisierung, Gleichstand, Fenster nur in der Zukunft, fehlende Werte,
  Tage mit 23 und 25 Stunden, gleiche Preise, PV ohne Leistung.
- **Client** (Unit, `MockHttpClient` mit den Fixtures): Parsing, Lizenzprüfung, Fehlerstatus und 429.
- **Updater** (Funktional): Abruf nötig oder nicht, Upsert, Aufräumen, Fehler lässt den Cron-Lauf erfolgreich.
- **Endpoint** (Funktional): Antwortformat, `pending`, Cache-Header.
- **Monitoring**: Meldung nach 15 Uhr ohne Preise für morgen.
- **Frontend** (Vitest): Text, Pending- und Leer-Zustand, Markierung des Fensters, Aufklapper, `aria-label`.
- Externe HTTP-Calls sind in allen Tests gemockt. Abdeckung bleibt bei mindestens 80 %.

## Nicht Teil dieses Entwurfs

- CO₂-Intensität (die API hat keinen Endpoint dafür)
- Mehrere Fenster pro Tag oder Fenster pro Gerät
- Benachrichtigungen oder Tagespost
- Dynamische Tarife einzelner Anbieter
