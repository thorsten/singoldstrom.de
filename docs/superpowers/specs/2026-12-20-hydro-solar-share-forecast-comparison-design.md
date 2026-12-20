# Wasserkraft im Rückblick, Solaranteil, Prognose Deutschland und Vergleich je Einwohner – Entwurf

Stand: 20.12.2026. Auftrag des Betreibers: den offenen Punkt aus Phase 9 und drei Punkte aus „Ideen für später“ in
`docs/PLAN.md` in einem Durchgang bauen. Vier Entscheidungen hat der Betreiber am 20.12.2026 im Chat getroffen
(siehe „Entscheidungen“), den Entwurf hat er am selben Tag freigegeben.

Umfang:
1. Wasserkraft mit dem Jahresertrag in Rückblick, Gedankenspiel und CO₂
2. Solaranteil der Stadt gegen den bundesweiten
3. Solar- und Lastprognose für Deutschland als Hintergrund der Tageskurve
4. Vergleich „kWp pro Einwohner“ mit Bobingen, Königsbrunn und dem Landkreis Augsburg

Nicht im Umfang: ein aktueller Wert für die Wasserkraft, Wasserkraft in Live-Werten, Eigenversorgungsquote, Rekorden,
„Beste Zeit“, Widget, Kiosk und `/api/now`; ein Vergleich mit weiteren Gemeinden; ein Ausbauziel; Windprognose;
Dach-Rechner; Ausschöpfung des Dachpotenzials.

## Entscheidungen des Betreibers (20.12.2026)

- **Wasserkraft im Gedankenspiel:** gleichmäßiges Band. Der Jahresertrag geteilt durch 8.760 Stunden geht als
  konstante Leistung in jede Stunde ein, fest eingerechnet und ohne Regler.
- **Solaranteil Deutschland:** aus dem schon abgerufenen Strommix (`grid_mix`, Solar ÷ Last), kein neuer Abruf.
- **Tageskurve:** zwei Linien „Solar Deutschland“ und „Last Deutschland“, jede als Anteil ihres Tageshöchstwerts auf
  einer zweiten Achse in Prozent.
- **Einwohnerzahlen:** Der Agent sucht sie und trägt sie mit Quelle und Stand in die Config ein, der Betreiber liest
  sie gegen.

## Rahmen für alle Punkte

- Keine Cookies, kein Tracking, keine Drittanbieter-Skripte. Der Browser ruft nur singoldstrom.de auf; der
  Zustand der Legende in der Tageskurve wird nicht gespeichert.
- Keine personenbezogenen Daten. Für die Nachbargemeinden und den Landkreis werden nur Summen gespeichert, keine
  einzelne Anlage.
- UI und Doku auf Deutsch, Schätzungen als solche gekennzeichnet. Annahmen stehen in
  `config/packages/singoldstrom.yaml` und auf `/methodik`.
- Keine neuen Composer- oder npm-Pakete. Diagramme mit Recharts, Farben nach `docs/DESIGN.md`, hell und dunkel.
- Externe HTTP-Calls (Energy-Charts) sind in Tests gemockt, Fixtures in `tests/Fixtures/energy-charts/`.
- Zwei neue Migrationen: `Version20261220700000` (`grid_forecast`) und `Version20261220800000`
  (`comparison_capacity`).
- Neue öffentliche Endpunkte stehen in `/api/openapi.json` und auf `/entwickler`.
- Testabdeckung bleibt über 80 % in Backend und Frontend.

## Geprüfte und unbestätigte Annahmen

- **Unbestätigt: `/public_power_forecast` von Energy-Charts.** Die Sandbox erreicht `api.energy-charts.info` nicht.
  Angenommen wird: Parameter `country=de`, `production_type` (`solar`, `load`), `forecast_type` (`current`,
  `intraday`, `day-ahead`); Antwort mit `unix_seconds` und `forecast_values` (MW) gleicher Länge, Werte können
  `null` sein. Pfad, Parameterwerte und Feldnamen stehen deshalb als Konstanten bzw. in der Config, der Parser
  wirft bei abweichender Form eine Ausnahme mit dem Namen des fehlenden Felds. Der Betreiber prüft nach dem Deploy
  mit `curl` (siehe „Schritte des Betreibers“).
- **Lizenz Energy-Charts:** für `/public_power` und `/frequency` vom Betreiber am 20.12.2026 geprüft (passt). Für
  `/public_power_forecast` wird dieselbe Lizenz erwartet; der Betreiber liest das gegen.
- **Einwohnerzahlen:** Stand 31.12.2025. Schwabmünchen 15.512 stammt aus einem Suchtreffer auf den Bericht
  A1210C 202500 des Bayerischen Landesamts für Statistik. Bobingen 18.108, Königsbrunn 27.847 und Landkreis Augsburg
  263.381 stammen aus dem Wikipedia-Artikel „Landkreis Augsburg“; die Wikipedia-Liste der Gemeinden nennt andere
  Werte. Das PDF des Landesamts ließ sich in der Sandbox nicht öffnen. Die vier Werte gelten bis zur Prüfung durch
  den Betreiber als vorläufig.
- **Geprüft im Code:** `grid_mix` speichert `mix` (Gruppen in MW, darunter `solar`) und `loadMw`.
  `ConsumptionEstimator::kw()` liefert den Verbrauch zu einem beliebigen Zeitpunkt. `HydroUnit` hat
  `commissionedAt` und `decommissionedAt`. Die AGS von Bobingen (`09772125`) und Königsbrunn (`09772163`) stehen
  schon in `app.ev_share.municipalities` und sind dort am 19.12.2026 geprüft worden.

## 1. Wasserkraft in Rückblick, Gedankenspiel und CO₂

### Rückblick (`GET /api/review/{year}`)

Neues Feld `hydro`, `null` ohne Wasserkraft-Einheit:

```json
"hydro": { "units": 6, "capacityKw": 2760.0, "annualMwh": 11404.0, "fullLoadHours": 4132 }
```

- Gezählt werden die Einheiten, die am 31.12. des Jahres in Betrieb waren: `commissionedAt` fehlt oder liegt nicht
  nach dem 31.12., `decommissionedAt` fehlt oder liegt nach dem 31.12. Für das laufende Jahr gibt es keinen
  Rückblick, die Frage nach einem Teiljahr stellt sich nicht.
- `annualMwh` = Summe der Nettoleistung × `app.hydro.full_load_hours` ÷ 1.000. Derselbe Wert für jedes Jahr mit
  gleichem Bestand: Es ist ein erwarteter Ertrag, kein gemessener. Das steht auf der Seite.
- Die Rechnung „Leistung × Volllaststunden“ wandert in eine gemeinsame Stelle (`HydroProvider` bekommt eine Methode
  für einen Stichtag), damit Kachel, Rückblick und Gedankenspiel gleich rechnen.
- `co2` bekommt `hydroTonnes` (`null` ohne Wasserkraft). `tonnes` bleibt der Wert für die Sonne; die Seite zeigt
  die Summe und „davon Wasserkraft“.
- `ReviewPage`: eigene Zeile „Wasserkraft: rund 11.400 MWh erwartet (2.760 kW × 4.132 Volllaststunden)“ mit dem
  Hinweis, dass es dafür keine Monatswerte gibt. Das Monatsdiagramm bleibt bei der Sonne. `energyMwh`,
  `previousYear`, `bestMonth` und `worstMonth` bleiben ohne Wasserkraft.

### Kachel „Wasserkraft“ (`GET /api/hydro`)

Neues Feld `co2Tonnes` (`null` ohne CO₂-Faktor). Die Kachel zeigt „vermeidet rund X t CO₂ im Jahr (geschätzt)“.

### Gedankenspiel (`GET /api/scenario`)

- `current.hydroKw`: mittlere Leistung, Jahresertrag des heutigen Bestands × 1.000 ÷ 8.760. `0.0` ohne Wasserkraft.
- `assumptions.hydro`: `{ fullLoadHours, source, constant: true }` oder `null`.
- `simulate()` bekommt `hydroKw` (Standard 0) und addiert den Wert in jeder Stunde zur Erzeugung. Das Ergebnis
  bekommt `hydroMwh`; `balanceShare` und `coveredShare` rechnen mit Sonne, Wind und Wasserkraft.
- `ScenarioPage`: Die Ergebniszeile nennt die Wasserkraft neben Sonne und Wind. Ein Hinweis erklärt die Annahme:
  „Wasserkraft ist als gleichmäßiges Band eingerechnet. In Wirklichkeit schwankt sie mit dem Abfluss.“ Kein Regler,
  kein Schalter.
- Die Referenzjahr-Dateien bleiben unverändert.

### Unverändert ohne Wasserkraft

Live-Werte, Eigenversorgungsquote, „Heute bisher“ in der Live-Kachel, „Dieses Jahr“ auf `/rekorde`, Rekorde,
„Beste Zeit“, Widget, Kiosk, `/api/now`. Grund: Dafür bräuchte es einen aktuellen Wert, den es nicht gibt.

`/methodik`, Abschnitt Wasserkraft: ergänzt um Rückblick, Gedankenspiel (Band) und CO₂.

## 2. Solaranteil der Stadt gegen den bundesweiten (`GET /api/solar-share`)

```json
{
  "timestamp": "2026-06-20T13:45:00+02:00",
  "city": { "share": 0.38 },
  "germany": { "share": 0.24 },
  "source": "Energy-Charts (Fraunhofer ISE), eigene Schätzung"
}
```

- Deutschland: jüngste Zeile in `grid_mix`, `mix.solar ÷ loadMw`.
- Stadt: PV-Schätzung zur selben Viertelstunde (`generation_estimate`) ÷ `ConsumptionEstimator::kw()` zum selben
  Zeitpunkt. So stehen zwei Werte desselben Augenblicks nebeneinander; der Strommix hinkt der Gegenwart rund eine
  Stunde hinterher.
- Ohne Daten antwortet der Endpunkt mit HTTP 200 und `timestamp`, `city` und `germany` gleich `null`. Das gilt,
  wenn die Zeile älter ist als `app.grid.mix_max_age_hours`, `loadMw` fehlt oder null ist, es für die Viertelstunde keine
  Schätzung gibt oder das Lastprofil fehlt.
- Anteile über 1 sind möglich (mehr Sonne als Verbrauch) und werden nicht gekappt.
- Neuer Provider `App\Grid\SolarShareProvider`, Route in `GridController`. Cache wie `/api/grid/mix`.
- Anzeige in der Live-Kachel unter der Eigenversorgung: „Sonne deckt 38 % des Verbrauchs in Schwabmünchen, in
  Deutschland 24 % (Stand 13:45 Uhr)“. Ausgeblendet ohne Daten und wenn beide Anteile unter 1 % liegen (nachts).
- `/methodik`: beide Werte sind Erzeugung ÷ Verbrauch; für die Stadt geschätzt, für Deutschland Nettostromerzeugung
  aus Sonne ÷ Last laut Energy-Charts.
- Nicht in Widget, Kiosk und `/api/now`.

## 3. Prognose Deutschland in der Tageskurve (`GET /api/grid/forecast`)

### Abruf und Speicherung

- `EnergyChartsGridClient::publicPowerForecast(string $productionType, string $forecastType)` liefert
  `array{times: list<int>, values: list<?float>}`.
- Config:
  - `app.grid.forecast_series: { solar: { production_type: 'solar', forecast_type: 'current' }, load: { production_type: 'load', forecast_type: 'day-ahead' } }`
  - `app.grid.forecast_refresh_minutes: 60`
  - `app.grid.forecast_max_age_hours: 24`
- `App\Grid\ForecastUpdater::updateIfDue()` läuft im bestehenden Cron-Endpunkt neben `PowerMixUpdater`, mit demselben
  Muster: Abruf nur, wenn der letzte älter ist als die Frist; ein Fehler bricht den Cron nicht ab und wird geloggt;
  HTTP 429 wird wie beim Strommix behandelt. Schlägt eine der beiden Reihen fehl, wird die andere trotzdem
  gespeichert.
- Entity `GridForecast` (Tabelle `grid_forecast`): `timestamp` (UTC, eindeutig), `solarMw` (nullable), `loadMw`
  (nullable), `fetchedAt`. Upsert je Viertelstunde, Zeilen älter als zwei Tage werden gelöscht.
- Import-Typ für das Monitoring wie beim Strommix; Eintrag „Prognose Deutschland (Energy-Charts)“ auf `/status`.

### API

```json
{
  "date": "2026-06-20",
  "fetchedAt": "2026-06-20T13:02:11+02:00",
  "points": [ { "time": "2026-06-20T00:00:00+02:00", "solarMw": 0.0, "loadMw": 41230.0 } ],
  "source": "Energy-Charts (Fraunhofer ISE)"
}
```

Die Viertelstunden des heutigen lokalen Tages. `points` ist leer, wenn der letzte Abruf älter ist als
`app.grid.forecast_max_age_hours`. Die Normierung macht das Frontend.

### Tageskurve

- `dayChartData.ts`: `DayRow` bekommt `germanySolar` und `germanyLoad` (Anteil am jeweiligen Tageshöchstwert, 0–1,
  `null` ohne Wert). Zusammengeführt über „HH:MM“ wie die übrigen Reihen. Eine Reihe mit Höchstwert 0 oder ohne
  Werte bleibt weg.
- `DayChart`: zweite Y-Achse rechts (0–100 %, ohne Teilstriche, nur „0 %“ und „100 %“), zwei dünne Linien ohne
  Fläche in gedämpften Farben aus `docs/DESIGN.md` (neue Tokens für die Heldenfläche, hell und dunkel, falls keine
  vorhandenen passen). Die Linien liegen hinter der Fläche „Heute“.
- Legende: „Solar Deutschland“ und „Last Deutschland“ als Schaltflächen (`aria-pressed`), Standard an. Der Zustand
  gilt bis zum Neuladen.
- Tooltip: zusätzlich „Solar Deutschland: 82 % der Tagesspitze“ und „Last Deutschland: 91 % der Tagesspitze“.
- `aria-label` und `ChartTable` nennen die beiden Reihen.
- Unter der Kurve ein Satz: „Dünne Linien: Prognose für Deutschland, jeweils im Verhältnis zur eigenen Tagesspitze.
  Quelle: Energy-Charts.“
- Ohne Prognosedaten sieht die Tageskurve aus wie bisher; ein Fehler von `/api/grid/forecast` stört sie nicht.
- Widget und Kiosk zeigen die Linien nicht.

## 4. kWp pro Einwohner (`GET /api/comparison`)

### Config

```yaml
app.comparison.population_date: '2025-12-31'
app.comparison.population_source: 'Bayerisches Landesamt für Statistik, Einwohnerzahlen am 31. Dezember 2025 (A1210C 202500)'
app.comparison.areas:
    - { key: '09772200', name: 'Schwabmünchen', population: 15512, own: true }
    - { key: '09772125', name: 'Bobingen', population: 18108 }
    - { key: '09772163', name: 'Königsbrunn', population: 27847 }
    - { key: '09772', name: 'Landkreis Augsburg', population: 263381 }
```

Ein Schlüssel mit acht Stellen ist eine Gemeinde, einer mit fünf Stellen ein Landkreis (Präfix des
Gemeindeschlüssels). Eine leere Liste schaltet den Vergleich ab.

### Extraktion und Import

- `app:mastr:extract` zählt beim Lesen von `EinheitenSolar` je Gebiet die Bruttoleistung und die Zahl der Einheiten
  in Betrieb (derselbe Status wie beim eigenen Bestand), zugeordnet nur über `Gemeindeschluessel`. Der schnelle
  Vorfilter auf dem rohen XML lässt zusätzlich alles durch, was einen der Schlüssel bzw. das Präfix enthält.
- Neue Klasse `App\Mastr\ComparisonCounter`; der bestehende Weg für Schwabmünchen (Schlüssel oder Postleitzahl,
  Statistik-Zähler) bleibt unverändert.
- Das Export-JSON bekommt `comparison: [{ key, kwp, units }]`. Ein älteres JSON ohne das Feld bleibt importierbar;
  dann ändert sich `comparison_capacity` nicht.
- Entity `ComparisonCapacity` (Tabelle `comparison_capacity`): `areaKey` (eindeutig), `kwp`, `units`, `importedAt`.
  Der Import ersetzt alle Zeilen in einer eigenen Transaktion, wie bei Wasserkraft und den übrigen
  Erzeugungsanlagen; ein fehlerhaftes Feld `comparison` weist den ganzen Import ab, bevor etwas gespeichert wird.
- Es werden keine Einheiten, Betreiber oder Adressen anderer Gemeinden gespeichert.

### API und Anzeige

```json
{
  "areas": [
    { "name": "Schwabmünchen", "own": true, "kwp": 31234.5, "units": 1502, "population": 15512, "kwpPerCapita": 2.01 }
  ],
  "populationDate": "2025-12-31",
  "populationSource": "Bayerisches Landesamt für Statistik, …",
  "importedAt": "2026-12-17T03:12:00+01:00"
}
```

- `areas` in der Reihenfolge der Config; ein Gebiet ohne Zeile in `comparison_capacity` fehlt. Leer, solange kein
  Import mit dem neuen Feld gelaufen ist.
- Schwabmünchen wird für den Vergleich wie die anderen nur nach Schlüssel gezählt. Der Wert kann leicht vom Bestand
  der Startseite abweichen (dort zählt auch die Postleitzahl als Fallback); das steht auf `/methodik`.
- Karte „Sonnenstrom pro Kopf“ auf der Startseite beim Ausbau: vier waagrechte Balken, absteigend sortiert,
  Schwabmünchen hervorgehoben, Wert direkt am Balken („2,01 kWp“). Darunter Quelle und Stand der Einwohnerzahlen
  und des MaStR-Imports. Tabelle für Screenreader über `ChartTable`.
- Die Karte fehlt bei weniger als zwei Gebieten.
- `/methodik`: Rechenweg, Quellen, Stichtag; der Landkreis enthält die drei Städte.

## Reihenfolge und Commits

1. Wasserkraft: Backend (Stichtag, Rückblick, Kachel, Gedankenspiel), dann Frontend, dann `/methodik`
2. Solaranteil: Provider und Route, dann Live-Kachel
3. Prognose: Client, Entity und Migration, Updater und Cron, API, Status, dann Tageskurve
4. Vergleich: Config, Zähler und Export, Entity und Migration, Import, API, dann Karte
5. Doku: `docs/PLAN.md` (Haken, Schritte des Betreibers, Abschnitt 9 bereinigen), `docs/DECISIONS.md`

Ein Commit pro logischer Änderung nach Conventional Commits, Tests jeweils im selben Commit.

## Tests

- Backend: Stichtag der Wasserkraft (vor Inbetriebnahme, nach Stilllegung), Rückblick mit und ohne Wasserkraft,
  Gedankenspiel ohne Wasserkraft (`hydroKw` 0); Solaranteil mit alten Daten, ohne Last, ohne Schätzung, über 100 %;
  Prognose-Client mit Fixture, mit `null`-Werten, mit falscher Form, mit HTTP 429, eine Reihe schlägt fehl;
  Zähler für Gemeinde, Präfix, Einheit nicht in Betrieb, fehlender Schlüssel; Import mit und ohne `comparison`.
- Frontend: `simulate()` mit Band, Rückblick-Zeile, Kachel mit CO₂, Live-Kachel mit und ohne Solaranteil und nachts,
  `buildDayRows` mit Prognose (Normierung, leere Reihe, Zeitumstellung), Legende schaltet Linien, Vergleichskarte
  mit vier, einem und keinem Gebiet.

## Schritte des Betreibers

- Einwohnerzahlen gegen den Bericht A1210C 202500 des Landesamts lesen (Schlüssel 772125, 772163, 772200 und die
  Kreissumme 772) und `app.comparison.areas` korrigieren.
- Nach dem Deploy: beide Migrationen laufen lassen, dann den MaStR-Import (GitHub Action), damit
  `comparison_capacity` gefüllt ist.
- `curl -s 'https://api.energy-charts.info/public_power_forecast?country=de&production_type=solar&forecast_type=current'`
  und dasselbe mit `production_type=load&forecast_type=day-ahead` ansehen; `/status` zeigt „Prognose Deutschland“
  grün. Weicht das Format ab, die Antwort an den Agenten geben.
- Lizenz von Energy-Charts für `/public_power_forecast` gegenlesen.
- Ansehen: Rückblick (Zeile Wasserkraft), Gedankenspiel (Hinweis zum Band), Live-Kachel (Solaranteil tagsüber),
  Tageskurve (zwei Linien, Legende), Karte „Sonnenstrom pro Kopf“.

## Abweichungen bei der Umsetzung

- Die Summen des Vergleichs speichert ein eigener Importer in einer eigenen Transaktion nach den PV-Einheiten (wie
  Wasserkraft und übrige Erzeuger), nicht in der Transaktion der PV-Einheiten. Geprüft werden sie vorher: Eine
  fehlerhafte Liste `comparison` lässt den ganzen Import scheitern, bevor etwas gespeichert ist.
- Der Importer weist außer den genannten Fällen auch leere oder zu lange Schlüssel (über 8 Zeichen) und doppelte
  Schlüssel ab.
- Das Zählen im Abzug liegt in einer eigenen Klasse (`ComparisonCounter`), nicht im `MastrExtractor`.
- Prognose: Zeitschritte ohne jeden Wert bekommen keine Zeile; der Zustand auf `/status` richtet sich nach dem Alter
  des letzten Abrufs. Liegt für heute nur eine der beiden Reihen vor, ist der Eintrag gelb. Vor dem ersten gelungenen
  Abruf bleibt er „unbekannt“, auch wenn der Abruf dauerhaft scheitert.
- Stichtag der Wasserkraft: Eine Einheit ohne Stilllegungsdatum zählt, außer sie ist heute endgültig stillgelegt
  (seit wann, weiß niemand) oder nur geplant. Eine heute vorübergehend stillgelegte Einheit zählt für vergangene
  Jahre weiter.
- Karte „Sonnenstrom pro Kopf“: Der Satz zum Landkreis erscheint nur, wenn ein Landkreis in der Liste steht, und
  nennt die Zahl der Städte aus den Daten. `app.comparison.population_source` enthält nur den Namen des Landesamts,
  weil der Stichtag schon daneben steht.
- Der CO₂-Wert der Wasserkraft im Rückblick wird aus dem gerundeten Jahresertrag gerechnet, damit er zur gezeigten
  MWh-Zahl passt.
