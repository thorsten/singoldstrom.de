# „Sonnenstrom am Strommarkt“ – Entwurf

Stand: 19.12.2026. Gehört zu Phase 6 „Strom und Markt“ in `docs/PLAN.md` (Teile Marktwert und negative Strompreise).
Die Stromampel für morgen ist ein eigener, späterer Schritt.

## Ziel

Bürgerinnen und Bürger sehen, was der Sonnenstrom aus Schwabmünchen am Strommarkt wert ist und wie oft die Börsenpreise
negativ sind, während die Anlagen der Stadt erzeugen. Schwerpunkt ist Aufklärung über die Mittagsspitze, nicht
Tarifberatung.

Erfolgskriterien:
- Marktwert und Stunden mit negativen Preisen für heute (bisher) stehen auf der Startseite.
- Ein Verlauf pro Tag im laufenden Monat, ab zwei Monaten Daten zusätzlich pro Monat über die letzten 12 Monate.
- Klar als Schätzung gekennzeichnet und von der tatsächlichen Vergütung der Betreiber abgegrenzt.
- Ein Ausfall von Energy-Charts oder der Berechnung beeinträchtigt den Einstrahlungs-Lauf nicht.

## Entscheidungen

| Frage | Entscheidung |
|-------|--------------|
| Historie | Ab Go-live sammeln, kein rückwirkendes Auffüllen |
| Platz im UI | Eigene Karte direkt unter „Beste Zeit für Strom“ |
| Datenhaltung | Tagesaggregat `market_day`, `grid_signal` behält 7 Tage Aufbewahrung |
| Heute | Wert „bisher“ aus der geschätzten Erzeugung bis jetzt, Balken als „läuft noch“ markiert |
| Wortwahl | „erzeugt“, nicht „eingespeist“: Der Eigenverbrauch ist unbekannt |
| `?date=` am Endpoint | Entfällt; gestern steckt in `days` |

Alle Entscheidungen vom Betreiber am 19.12.2026 bestätigt.

## Berechnung

Eingaben je Viertelstunde (UTC-Zeitstempel): geschätzte Erzeugung in kW aus `generation_estimate` und Day-Ahead-Preis
in €/MWh aus `grid_signal`. Ein lokaler Tag (Europe/Berlin) hat 92, 96 oder 100 Viertelstunden.

- `energyKwh` = Σ kW × 0,25 über alle Viertelstunden des Tages
- `valueEur` = Σ (kW × 0,25) × Preis / 1000 über die Viertelstunden mit Preis; negative Preise mindern den Wert
- `negativeQuarterHours` = Anzahl der Viertelstunden mit Preis < 0 (unabhängig von der Erzeugung); im UI als Stunden
  = Anzahl / 4
- `negativeEnergyKwh` = Σ kW × 0,25 über die Viertelstunden mit Preis < 0
- `pricedShare` = Erzeugung mit Preis / gesamte Erzeugung; 1,0, wenn die Erzeugung 0 ist
- Ein Tag gilt als `complete`, wenn er vorbei ist und `pricedShare` ≥ 0,95

Für heute zählen nur Viertelstunden, die bereits begonnen haben (geschätzte Ist-Erzeugung, keine Prognose).

### Konfiguration (`config/packages/singoldstrom.yaml`)

```yaml
# Marktwert: Tage, deren Erzeugung zu weniger als diesem Anteil einen Preis hat, gelten als unvollständig
app.market.min_priced_share: 0.95
# Neu berechnet werden heute und so viele Vortage (Satellitenkorrektur überschreibt die letzten 24–48 h)
app.market.recompute_days: 2
```

## Datenmodell

Neue Entity `MarketDay`, Tabelle `market_day`:

| Feld | Typ | Bedeutung |
|------|-----|-----------|
| `date` | date_immutable, eindeutig | Lokaler Kalendertag |
| `energyKwh` | float | Geschätzte Erzeugung |
| `valueEur` | float | Geschätzter Marktwert |
| `negativeQuarterHours` | int | Viertelstunden mit negativem Preis |
| `negativeEnergyKwh` | float | Erzeugung in diesen Viertelstunden |
| `pricedShare` | float | Anteil der Erzeugung mit Preis (0–1) |
| `computedAt` | datetime_immutable | Zeitpunkt der letzten Berechnung, UTC |

Upsert pro Tag, nie gelöscht. Neue Doctrine-Migration.

## Backend

Neuer Namespace `src/Market/`:

- **`MarketDayCalculator`**: reine Logik ohne I/O, siehe Abschnitt Berechnung. Eingabe: Reihen Zeitstempel → kW und
  Zeitstempel → Preis sowie ein optionales „bis“. Ausgabe: die Kennzahlen eines Tages.
- **`MarketDayUpdater`**: liest für heute und die `recompute_days` Vortage Erzeugung und Preise, ruft den Calculator auf
  und speichert per Upsert. Gibt eine kurze Meldung zurück: `market days updated` oder `market days failed: …`.
  Tage ohne jeden Preis werden übersprungen, damit ein bereits berechneter Tag nach Ablauf der 7-Tage-Aufbewahrung von
  `grid_signal` nicht mit leeren Werten überschrieben wird.
- **`MarketProvider`**: baut die API-Antwort aus `market_day`.

Einbindung: Der `IrradianceUpdater` ruft nach dem `GridSignalUpdater` den `MarketDayUpdater` auf und hängt dessen Meldung
an die Lauf-Meldung an. Fehler lassen den Einstrahlungs-Lauf nie scheitern.

Lizenz: `grid_signal` speichert das `license`-Feld nicht. Der `EnergyChartsClient` bricht aber jeden Abruf ab, dessen
Preis-Antwort nicht CC BY 4.0 lautet. Damit gelangen nur CC-BY-Preise in die Berechnung.

### Endpoint `GET /api/market`

`#[Cache(maxage: 300, public: true)]`, wie die übrigen öffentlichen Endpoints.

```json
{
  "today": {
    "date": "2026-12-19",
    "complete": false,
    "energyKwh": 4210.0,
    "valueEur": 452.1,
    "negativeHours": 0.0,
    "negativeEnergyKwh": 0.0,
    "pricedShare": 1.0
  },
  "days": [
    {"date": "2026-12-18", "complete": true, "energyKwh": 10700.0, "valueEur": 1020.5, "negativeHours": 0.0,
     "negativeEnergyKwh": 0.0, "pricedShare": 1.0}
  ],
  "months": [
    {"month": "2026-12", "energyKwh": 81000.0, "valueEur": 7400.0, "negativeHours": 0.0, "negativeEnergyKwh": 0.0,
     "days": 14}
  ],
  "updatedAt": "2026-12-19T10:15:02+01:00",
  "attribution": "Börsenstrompreise: Bundesnetzagentur | SMARD.de (CC BY 4.0) via Energy-Charts"
}
```

- `today` ist `null`, wenn es für heute noch keinen Eintrag gibt.
- `days`: alle Tage des laufenden Monats inklusive heute, aufsteigend.
- `months`: die letzten 12 Kalendermonate mit Daten inklusive des laufenden, aufsteigend; `days` = Anzahl der Tage mit
  Eintrag.
- `negativeHours` = `negativeQuarterHours` / 4.
- `updatedAt` = jüngstes `computedAt`, `null` ohne Daten.
- Die Werte sind auf eine Nachkommastelle gerundet (Euro auf zwei).

`GET /api/meta` liefert `app.market.min_priced_share` für `/ueber` mit.

## Frontend

Neue Karte „Sonnenstrom am Strommarkt“ auf der Startseite, direkt unter „Beste Zeit für Strom“ (in `docs/DESIGN.md`
als Punkt 4c ergänzen). Daten über `useApi('/api/market')`.

- **Kennzahlen** nebeneinander, unter etwa 900 px untereinander:
  - „Marktwert heute bisher“: „≈ 452 €“, darunter klein „bei 4,2 MWh geschätzter Erzeugung“
  - „Negative Preise heute“: „4 Stunden“, darunter „dabei 6,2 MWh erzeugt“; ohne negative Preise
    „Heute keine negativen Preise“
- **Balkendiagramm** (Recharts): Marktwert pro Tag im laufenden Monat. Heute abgeschwächt mit „läuft noch“,
  unvollständige Tage schraffiert. Tooltip: Datum, Marktwert, Erzeugung, durchschnittlicher Erlös in ct/kWh, Stunden
  mit negativen Preisen.
- **Umschalter „Monat | Jahr“**, nur sichtbar, wenn `months` mindestens zwei Einträge hat. Jahr: Balken pro Monat.
- **Aufklapper** „Was bedeuten negative Strompreise?“ mit drei bis vier Sätzen: Mittagsspitze bei viel Sonne und Wind,
  Speicher und flexible Verbraucher (E-Auto, Wärmepumpe) helfen, Betreiber bekommen je nach Anlage trotzdem eine
  EEG-Vergütung.
- **Hinweis** klein unter der Karte: „Schätzung: erzeugte Energie × Day-Ahead-Börsenpreis. Nicht die tatsächliche
  Vergütung der Anlagenbetreiber.“
- **Barrierefreiheit**: vorhandene `ChartTable` als Textalternative zum Diagramm; die Kennzahlen stehen als Text da.
- **Farben**: Tokens für hell und dunkel bei der Umsetzung mit dem dataviz-Skill festlegen und in `docs/DESIGN.md`
  eintragen.
- **Footer**: Die SMARD-Attribution steht schon dort, kein doppelter Eintrag.
- **`/ueber`**: Abschnitt zur Methode (Formel, Schwelle für unvollständige Tage, Abgrenzung zur Vergütung).
- Leer-Zustand: Platzhalter wie die übrigen Kacheln, solange `today` `null` und `days` leer ist.

## Fehlerfälle

| Fall | Verhalten |
|------|-----------|
| Keine Preise für heute | Tag wird übersprungen, Karte zeigt den Platzhalter bzw. die Vortage |
| Preise fehlen teilweise | Wert nur aus Viertelstunden mit Preis, Tag `complete: false`, Balken schraffiert |
| Berechnung wirft eine Exception | Einstrahlungs-Lauf erfolgreich, Meldung `market days failed: …` |
| Cron fällt länger als 7 Tage aus | Betroffene Tage bleiben unvollständig; das bestehende Monitoring meldet den Ausfall |
| Zeitumstellung | Tag mit 92 bzw. 100 Viertelstunden, Summen stimmen |

## Tests

- **Calculator** (Unit): Summen, negative Preise mindern den Wert, Viertelstunden ohne Preis, `pricedShare` bei
  Erzeugung 0, „bis jetzt“ für heute, Tage mit 23 und 25 Stunden.
- **Updater** (Funktional): Upsert, Neuberechnung der Vortage, Tag ohne Preise wird nicht überschrieben, Fehler lässt
  den Cron-Lauf erfolgreich.
- **Endpoint** (Funktional): Antwortformat, `today: null`, Monatsaggregation, Cache-Header.
- **Frontend** (Vitest): Kennzahlen, Text ohne negative Preise, Umschalter versteckt bzw. sichtbar, Leer-Zustand,
  Markierung von heute.
- Externe HTTP-Calls sind in allen Tests gemockt. Abdeckung bleibt bei mindestens 80 %.

## Nicht Teil dieses Entwurfs

- Stromampel für morgen (`/v2/signal`)
- Rückwirkendes Auffüllen von Preisen und Erzeugung
- Tatsächliche Einspeisung oder Vergütung der Betreiber
