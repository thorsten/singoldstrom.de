# Jahresrückblick, Balkonkraftwerke, Wärmepumpen-Wetter – Entwurf

Stand: 19.12.2026. Der Betreiber hat den Entwurf am 19.12.2026 abschnittsweise im Chat freigegeben.

Umfang: drei Punkte, gebaut in einem Durchgang.
- **Jahresrückblick:** stammt aus „Ideen für später“ in `docs/PLAN.md`
- **Balkonkraftwerke:** stammt aus „Ideen für später“
- **Wärmepumpen-Wetter:** zweiter Punkt von Phase 9. Die **Wasserkraft** aus Phase 9 ist nicht Teil dieses Entwurfs.

Reihenfolge, je Punkt ein Commit bzw. eine kleine Commit-Folge:
1. Balkonkraftwerke
2. Jahresrückblick
3. Wärmepumpen-Wetter

Der Rückblick nutzt den Zubau der Balkonkraftwerke aus Punkt 1, deshalb kommt dieser zuerst.

## Rahmen für alle Punkte

- Keine personenbezogenen Daten. Keine Werte, aus denen sich die Leistung einzelner Anlagen zurückrechnen lässt.
- Neue Migration: Versionsnummer vorher auf Kollision prüfen. Zuletzt vergeben ist `Version20261219600000`, vorgesehen ist
  `Version20261219700000`.
- Alles im UI auf Deutsch, Schätzungen und Richtwerte als solche gekennzeichnet. Methodik und Annahmen stehen auf `/ueber`.
- Neue Werte und Schwellen kommen in `config/packages/singoldstrom.yaml`, nicht in den Code.
- Keine neuen Composer- oder npm-Pakete.
- Externe HTTP-Calls (Open-Meteo Forecast und Archiv) sind in Tests immer gemockt.

## 1. Balkonkraftwerke (`GET /api/balcony`)

**Ziel:** Balkonkraftwerke (Steckersolargeräte) bekommen eine eigene Kennzahl auf der Startseite. Bisher tauchen sie
nur als Zeile in der Tabelle der Nutzungsbereiche und als Anzahl im Ticker „Neu diese Woche“ auf.

**Erkennung:** `PvLocation::Balcony`, wie im bestehenden `CatalogMapper`. Am Import ändert sich nichts.

**`BalconyProvider`** (`src/Api/`):

```json
{
  "units": 412,
  "kwp": 318.4,
  "shareOfUnits": 0.2015,
  "addedThisYear": 97,
  "minGroup": 3,
  "byYear": [
    { "year": 2019, "added": 2, "addedKwp": null },
    { "year": 2020, "added": 5, "addedKwp": 3.1 }
  ]
}
```

- `units`, `kwp`: Balkonkraftwerke in Betrieb (`findOperating()`)
- `shareOfUnits`: Anteil an allen PV-Anlagen in Betrieb, nach Anzahl. Nicht nach Leistung, weil das wenig aussagt.
- `addedThisYear`: Anzahl mit Inbetriebnahme im laufenden Kalenderjahr (Europe/Berlin)
- `byYear`: Zubau je Jahr nach Inbetriebnahmedatum
  - umfasst auch inzwischen stillgelegte Geräte, analog zu `BuildoutProvider`
  - reicht vom ersten Jahr mit einem Gerät bis zum laufenden Jahr, Jahre ohne Zubau mit 0
  - `addedKwp` ist `null`, wenn `added` < `app.mastr.ticker_min_group` (derzeit 3)
- Ohne Balkonkraftwerke: `units` = 0, `byYear` = []

Eine öffentliche Methode `addedInYear(int $year): array{added: int, addedKwp: ?float}` mit derselben Schwelle nutzt
auch der Jahresrückblick.

**Endpoint:** `GET /api/balcony` im `DashboardController`, gecacht wie die übrigen MaStR-Endpoints.

**Frontend:** Karte `BalconyCard` auf der Startseite neben der Tabelle der Nutzungsbereiche.
- Anzahl groß, darunter „318 kWp“ und „+97 in diesem Jahr“
- kleines Balkendiagramm (Recharts) mit dem Zubau pro Jahr als Anzahl
- Hinweis: „Gezählt sind nur im Marktstammdatenregister gemeldete Geräte; tatsächlich sind es mehr.“
- Link „Balkonkraftwerk anmelden“ auf `/meine-anlage`
- Ohne Geräte wird die Karte nicht angezeigt.

## 2. Jahresrückblick (`/rueckblick`, `GET /api/review`)

**Ziel:** Ein Jahr auf einen Blick: Sonnenstrom, Monate, Zubau, CO₂ und E-Auto-Anteil.

### Datenbasis

In `daily_generation` liegen Tage erst ab Anfang Dezember 2026. Deshalb rechnet der Rückblick mit den
Referenzjahr-Dateien.
- `app:scenario:build-reference --year=JJJJ` schreibt `config/scenario/reference-JJJJ.json`. Der Befehl ist unverändert.
- Der Inhalt ist der stündliche Flottenertrag pro kWp aus dem Open-Meteo-Archiv. Stunde i deckt [1. Jan 00:00 UTC + i h, + 1 h) ab.
- Für 2025 liegt die Datei vor. Die Datei für 2026 erzeugt der Betreiber Anfang Januar 2027 lokal und checkt sie ein,
  denn das Archiv hinkt etwa fünf Tage hinterher.
- Verfügbare Jahre sind alle Dateien `reference-*.json` im Verzeichnis von `app.scenario.reference_file`.
- Nachtrag 19.12.2026: Ab dem 8. Januar (`app.review.build_from_day`) baut der Server die Datei des Vorjahres selbst
  (`ReferenceYearUpdater` im Irradiance-Cron, `ImportType::ReferenceYear`, nach einem Fehler höchstens stündlich neu) nach
  `var/review/` (`app.review.generated_directory`, vom FTP-Deploy ausgenommen). Eingecheckte Dateien haben Vorrang.
- Unvollständige Dateien gelten nicht: Ein Jahr zählt nur, wenn `pvPerKwp` so viele Werte hat wie das Jahr Stunden.

**Erzeugung:** Für jede Stunde h gilt `pvPerKwp[h] × Flottenleistung(Tag von h)`.
- Die Flottenleistung eines Tages ist die Summe `grossKwp` aller PV-Anlagen mit Inbetriebnahme ≤ Tag und ohne
  Stilllegung ≤ Tag. Für den Status gilt dieselbe Logik wie in `BuildoutProvider::span()`. Diese Logik wird in eine
  kleine gemeinsame Klasse ausgelagert, damit sie nicht doppelt existiert.
- Für die Zuordnung von Monat und Tag zählt die Ortszeit (Europe/Berlin).
- Gezählt wird die ganze Flotte, inklusive Balkonkraftwerke.

### `ReviewProvider` und Endpoints

- `GET /api/review` liefert `{ "years": [2026, 2025] }`, absteigend sortiert.
- `GET /api/review/{year}` liefert den Rückblick. Ohne gültige Datei für das Jahr kommt 404 mit JSON-Fehler.

```json
{
  "year": 2025,
  "energyMwh": 27400.5,
  "previousYear": { "year": 2024, "energyMwh": 25100.0 },
  "months": [ { "month": "2025-01", "energyMwh": 640.2 } ],
  "bestMonth": { "month": "2025-06", "energyMwh": 3900.1 },
  "worstMonth": { "month": "2025-12", "energyMwh": 410.7 },
  "buildout": {
    "addedKwp": 3100.4, "addedUnits": 310, "addedStorageKwh": 2900.0,
    "addedChargePoints": 8, "balcony": { "added": 120, "addedKwp": 95.2 }
  },
  "co2": { "tonnes": 9425.8, "factorYear": 2025 },
  "evShare": { "from": { "period": "2025-01-01", "sharePercent": 2.9 }, "to": { "period": "2026-01-01", "sharePercent": 4.1 } },
  "source": "Open-Meteo Archiv, Schätzung ohne Satellitenkorrektur"
}
```

- `previousYear`: `null`, wenn es für das Vorjahr keine gültige Datei gibt.
- `buildout`: die Zeile des Jahres aus `BuildoutProvider::years()`, `balcony` aus `BalconyProvider::addedInYear()`.
- `co2`: `null`, solange kein Faktor konfiguriert ist (`Co2Factor::meta()`). `factorYear` ist das Jahr des Faktors.
  Weicht es vom Rückblick-Jahr ab, steht im Frontend „mit dem Faktor für {factorYear}“.
- `evShare`: der erste und der letzte KBA-Stand der Stadt (`EvShare`) mit `period` im Rückblick-Jahr oder am 1.1. des
  Folgejahres. Gibt es weniger als zwei Stände, ist der Wert `null`.
- Vergleiche wie „entspricht X Haushalten“ rechnet das Frontend mit den vorhandenen Werten aus `/api/meta`
  (`lib/equivalents.ts`, Haushalt 3.000 kWh). Neue Config ist dafür nicht nötig.

### Frontend

- Route `/rueckblick` zeigt das neueste verfügbare Jahr, `/rueckblick/JJJJ` ein bestimmtes Jahr. Eine Jahresauswahl
  zeigt die Jahre aus `GET /api/review`.
- Ein Jahr ohne Datei zeigt eine freundliche Meldung („Für JJJJ liegt noch kein Rückblick vor“) und Links auf die
  verfügbaren Jahre.
- Aufbau der Seite:
  - Jahressumme groß, mit Vergleich zum Vorjahr in Prozent
  - Monatsbalken (Recharts) mit hervorgehobenem bestem und schwächstem Monat
  - Zubau-Kacheln: PV, Anlagen, Speicher, Balkonkraftwerke, Ladepunkte
  - CO₂ und Vergleiche
  - E-Auto-Anteil vorher und nachher
- Der Seitenkopf trägt den Hinweis „Schätzung aus Wetterarchivdaten“ mit Link auf `/ueber#rueckblick`.
- Footer: Link „Jahresrückblick“. In der Hauptnavigation steht er nicht.
- Startseite: Teaser-Karte „Rückblick {Vorjahr}“ im Januar (Monat 1, Europe/Berlin), aber nur, wenn das Vorjahr in
  `GET /api/review` vorkommt.
- `FrontendController`: Seitentitel und Beschreibung für `review`, gemeinsam für beide Routen.
- `/ueber#rueckblick` erklärt die Methodik: Archiv-Einstrahlung, Ausrichtung der Flotte zum Zeitpunkt der Erstellung,
  keine Satellitenkorrektur, daher Abweichung zu Live-Werten und Rekorden.

## 3. Wärmepumpen-Wetter (`GET /api/heat-pump`)

**Ziel:** Ein Richtwert dafür, wie effizient Luft-Wasser-Wärmepumpen heute und morgen arbeiten, dazu Heizgradtage
mit Vorjahresvergleich.

### Daten: Tabelle `weather_hour`

| Feld | Typ | Bedeutung |
|---|---|---|
| `hour` | `DATETIME_IMMUTABLE`, eindeutig | Beginn der Stunde in UTC |
| `temperatureC` | float | Lufttemperatur in 2 m Höhe (`temperature_2m`) |
| `source` | string(8) | `forecast` oder `archive` |
| `updatedAt` | `DATETIME_IMMUTABLE` | letzte Änderung |

Die Tabelle kommt mit Migration `Version20261219700000`, getestet gegen MariaDB mit `doctrine:schema:validate`.

### Abruf: `WeatherUpdater` und `ImportType::Weather`

- Neuer Fall `ImportType::Weather = 'weather'`. Jeder Lauf schreibt einen `ImportRun`.
- Der Updater läuft im bestehenden Cron `/api/internal/cron/irradiance` nach der Einstrahlung mit.
  - Er ruft Open-Meteo nur ab, wenn der letzte erfolgreiche Weather-Lauf älter als `app.weather.interval_minutes`
    (60) ist. Sonst überspringt er den Lauf ohne `ImportRun`.
  - Einen neuen all-inkl-Cron braucht es nicht.
- Fehler beim Wetter dürfen die Antwort des Irradiance-Crons nicht verändern. Der Fehler landet im eigenen
  `ImportRun` (Status `failed`) und im Log.
- **Forecast:** `WeatherClient` fragt `https://api.open-meteo.com/v1/forecast` mit `hourly=temperature_2m`,
  `past_days=2`, `forecast_days=2` und `timezone=GMT` ab, Koordinaten aus `app.city.*`. Die Werte werden per Upsert
  geschrieben. Bestehende `archive`-Zeilen bleiben stehen und werden nicht überschrieben.
- **Archiv-Backfill:** Fehlen Daten ab dem 1.1. des Vorjahres, also die früheste Stunde liegt danach oder die Tabelle
  ist leer, holt der Updater sie in einem Aufruf.
  - Quelle: `https://archive-api.open-meteo.com/v1/archive` mit `hourly=temperature_2m`, `start_date` = 1.1. des
    Vorjahres, `end_date` = heute − 6 Tage.
  - Die Zeilen bekommen `source` = `archive`.
  - Der Archiv-Endpoint steht als Konstante wie in `ArchiveIrradianceClient`.
  - Danach füllt der laufende Forecast die Lücke der letzten Tage. Bleibt ein Loch von wenigen Tagen, ist das
    unkritisch: Gradtage summieren nur vorhandene Tage, siehe unten.
- `/status` zeigt das Wetter als eigene Quelle mit Ampel. Neue Schwellen in der Config neben den bestehenden
  `app.status.*`: `app.status.weather_warn_minutes: 120` (Gelb) und `app.status.weather_error_minutes: 360` (Rot).

### Modell (`HeatPumpModel`, reine Funktionen)

Parameter in `app.heat_pump.*`:

```yaml
app.heat_pump.carnot_efficiency: 0.45   # Gütegrad η
app.heat_pump.flow_temp_floor: 35       # °C, Fußbodenheizung
app.heat_pump.flow_temp_radiator: 55    # °C, Heizkörper
app.heat_pump.max_cop: 7.0              # Deckel für den Stunden-COP
app.heat_pump.indoor_temp: 20           # °C, Raumtemperatur (Gradtagzahl, Gewichtung)
app.heat_pump.heating_limit: 15         # °C, Heizgrenze (Gradtagzahl)
```

- **COP je Stunde:** `min(max_cop, η × T_V / (T_V − T_A))` mit Temperaturen in Kelvin. Gilt T_A ≥ T_V, ist der Wert `max_cop`.
- **COP des Tages:** Die Stunden werden nach Heizbedarf gewichtet, `Q_h = max(0, indoor_temp − T_h)`. Der Tageswert
  ist `ΣQ_h / Σ(Q_h / COP_h)`. Ist ΣQ_h = 0, ist der Wert `null` und das Frontend zeigt „kaum Heizbedarf“.
  - Beispiel bei konstant 2 °C mit η = 0,45: Fußbodenheizung ≈ 4,2, Heizkörper ≈ 2,8.
- **Tagesmittel:** Durchschnitt der Stundenwerte des lokalen Tages (Europe/Berlin, 23 bis 25 Stunden). Ein Tag mit
  weniger als 20 Stundenwerten gilt als unvollständig und zählt nicht.
- **Gradtagzahl G20/15** nach VDI 4710 bzw. VDI 3807: `indoor_temp − Tagesmittel`, wenn das Tagesmittel unter
  `heating_limit` liegt, sonst 0.
- **Monat bis heute:** Summe der Gradtagzahlen vom 1. des Monats bis gestern, denn heute ist noch nicht vollständig.
  Verglichen wird mit derselben Spanne im Vorjahr, nur über Tage, die in beiden Jahren vollständig sind. Am 1. des
  Monats ist der Wert `null`.

### API und Frontend

`GET /api/heat-pump`:

```json
{
  "today": { "date": "2026-12-19", "meanC": 1.8, "minC": -2.1, "maxC": 5.0,
             "copFloor": 4.2, "copRadiator": 2.8, "degreeDays": 18.2 },
  "tomorrow": { "date": "2026-12-20", "meanC": 3.0, "minC": 0.4, "maxC": 6.1,
                "copFloor": 4.4, "copRadiator": 2.9, "degreeDays": 17.0 },
  "monthToDate": { "from": "2026-12-01", "to": "2026-12-18", "degreeDays": 290.4,
                   "previousYear": 270.1, "changePercent": 7.5 },
  "assumptions": { "carnotEfficiency": 0.45, "flowTempFloor": 35, "flowTempRadiator": 55, "maxCop": 7.0,
                   "indoorTemp": 20, "heatingLimit": 15 }
}
```

- `today` und `tomorrow` sind `null`, wenn ihre Stunden fehlen. Für „heute“ zählen Messwerte und Prognose gemeinsam
  als ein Tag, die 20-Stunden-Regel gilt auch hier.
- `monthToDate` ist `null` am 1. des Monats oder ohne Daten. `previousYear` und `changePercent` sind `null` ohne
  Vorjahresdaten.
- Cache-Header passend zum stündlichen Abruf.

**Karte `HeatPumpCard`** auf der Startseite:
- Spalten „Heute“ und „Morgen“, je mit Ø-Temperatur, COP für Fußbodenheizung und für Heizkörper (eine
  Nachkommastelle) und Gradtagzahl
- darunter: „Dezember bisher: 290 Gradtage, 7 % mehr als im Vorjahr“
- Kennzeichnung „Richtwert“ mit Link auf `/ueber#waermepumpen`
- Nachtrag 19.12.2026: Die saisonale Position entfällt, die Karte steht das ganze Jahr ganz am Ende (Entscheidung des Betreibers).
- **Saisonale Position:** von Oktober bis März direkt unter den Hero-Kacheln, von April bis September weiter unten
  vor den Datenquellen. Maßgeblich ist der Monat im Browser (Europe/Berlin).

`/ueber#waermepumpen` erklärt die Formel, den Gütegrad, die Gewichtung nach Heizbedarf, die Gradtagzahl G20/15 und
die Parameter aus `assumptions`. Footer: Open-Meteo ist als Quelle schon genannt, ergänzt wird „Temperatur“.

## Routen, Navigation, `/ueber`, PLAN.md

- Neue Frontend-Routen: `/rueckblick`, `/rueckblick/:jahr`. Footer-Link „Jahresrückblick“.
- `/ueber`: neue Abschnitte `#rueckblick` und `#waermepumpen`, Balkonkraftwerke mit Hinweis auf die Meldepflicht und
  die Dunkelziffer.
- `docs/PLAN.md`: In Phase 9 wird „Wärmepumpen-Wetter“ abgehakt. Jahresrückblick und Balkonkraftwerke wandern aus
  „Ideen für später“ als abgehakte Punkte in Phase 9. Schritte des Betreibers:
  - Anfang Januar 2027 `app:scenario:build-reference --year=2026` ausführen und `config/scenario/reference-2026.json`
    einchecken
  - Nach dem Deploy prüfen, dass der erste Weather-Lauf den Archiv-Backfill erledigt hat (`/status`)

## Tests und Abschluss

- **PHPUnit:**
  - `BalconyProvider` mit Schwelle, Jahresgrenzen und stillgelegten Geräten
  - Flottenleistung je Tag
  - `ReviewProvider` mit Fixture-Referenzdatei, Vorjahr fehlt und unvollständiger Datei
  - `HeatPumpModel`: COP, Deckel, Gewichtung, Gradtage, Sommerzeit-Tage
  - `WeatherUpdater`: Intervall, Upsert, Archiv wird nicht überschrieben, Backfill-Auslösung, Fehler isoliert vom
    Irradiance-Cron
  - Funktionstests der neuen Endpoints, inklusive 404
- **Vitest:**
  - `BalconyCard`, `ReviewPage` (Jahresauswahl, fehlendes Jahr, ohne CO₂, ohne E-Auto-Anteil), `HeatPumpCard`
    (kaum Heizbedarf, fehlende Daten)
  - saisonale Position, Januar-Teaser
- Abdeckung ≥ 80 % in beiden Teilen. Vor dem Abschluss laufen `make precommit` und `make check`. Was in der Sandbox
  nicht läuft, steht ausdrücklich im Bericht.
