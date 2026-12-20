# Strommix, Netzseite, offene API, Widget und Kiosk – Entwurf

Stand: 20.12.2026. Auftrag des Betreibers: sieben Punkte aus „Ideen für später“ in `docs/PLAN.md` in einem Durchgang
bauen. Drei Entscheidungen hat der Betreiber am 20.12.2026 im Chat getroffen (siehe „Entscheidungen“).

Umfang:
1. Preis-Heatmap (Viertelstundenpreise der letzten 30 Tage)
2. Strommix Deutschland jetzt
3. Netzfrequenz live
4. Strommix der Stadt (alle Erzeugungsanlagen aus dem MaStR, PV als Live-Wert)
5. Offene API mit OpenAPI und Home-Assistant-Vorlage
6. Widget zum Einbetten
7. Kiosk-Modus

Nicht im Umfang: Wasserkraft live (Phase 9), Ladesäulen live (Phase 10), Solaranteil lokal gegen bundesweit als
eigene Kennzahl, Last- und Erzeugungsprognose, eine eigene Home-Assistant-Integration in Python.

## Entscheidungen des Betreibers (20.12.2026)

- **Netzfrequenz:** Der Server holt den Wert bei Bedarf von Energy-Charts und merkt ihn sich rund 30 Sekunden.
  Der Browser der Besucher spricht nur mit singoldstrom.de.
- **Home Assistant:** ein kompakter API-Endpunkt und eine YAML-Vorlage für den REST-Sensor, keine eigene Integration.
- **Platzierung:** Strommix Deutschland, Netzfrequenz und Preis-Heatmap stehen auf einer neuen Seite `/netz`.
  Der Strommix der Stadt steht auf der Startseite.

Eigene Festlegung: Das Widget ist ein iframe. So läuft auf fremden Seiten kein Skript von Singoldstrom.

## Rahmen für alle Punkte

- Keine Cookies, kein Tracking, keine Drittanbieter-Skripte, keine extern geladenen Fonts. Der Browser ruft nur
  singoldstrom.de auf.
- Keine personenbezogenen Daten. Keine Werte, aus denen sich die Leistung einer einzelnen privaten Anlage
  zurückrechnen lässt.
- UI und Doku auf Deutsch, Schätzungen als solche gekennzeichnet. Annahmen und Schwellen stehen in
  `config/packages/singoldstrom.yaml` und auf `/methodik`.
- Keine neuen Composer- oder npm-Pakete. Diagramme mit Recharts oder eigenem SVG, Farben nach `docs/DESIGN.md`,
  hell und dunkel.
- Externe HTTP-Calls (Energy-Charts) sind in Tests immer gemockt. Fixtures liegen in `tests/Fixtures/energy-charts/`.
- Zwei neue Migrationen: `Version20261220100000` (Strommix Deutschland) und `Version20261220200000`
  (`generation_unit`). Korrigiert bei der Umsetzung; geplant war eine.
- Neue Quellen stehen im Footer und in `/api/meta`.
- Testabdeckung bleibt über 80 % in Backend und Frontend.

## Geprüfte und unbestätigte Annahmen

Die Sandbox erreicht `api.energy-charts.info` nicht. Der Betreiber holt deshalb echte Antworten.

**Geprüft am 20.12.2026** mit einer echten Antwort von `/public_power?country=de`:
- Schlüssel `unix_seconds`, `production_types` (Liste aus `name` und `data`) und `deprecated`
- Viertelstundenwerte in MW ab Mitternacht Ortszeit, der jüngste vollständige Wert lag rund 100 Minuten zurück
  (bei der Umsetzung nachgemessen; zuerst standen hier 40 Minuten)
- 21 Reihen, darunter „Load“, „Residual load“, „Cross border electricity trading“, „Hydro pumped storage
  consumption“ und zwei Anteile in Prozent, die nicht zur Erzeugung zählen
- Die Antwort hat kein Lizenzfeld. Die Lizenz (CC BY 4.0 laut Dokumentation von Energy-Charts) prüft der
  Betreiber von Hand.

**Geprüft am 20.12.2026** mit einer echten Antwort von `/frequency?region=DE-Freiburg`:
- Schlüssel `unix_seconds`, `data` (Hz) und `deprecated`, ein Wert je Sekunde ab 00:00 Uhr UTC
- Der jüngste Wert lag beim Abruf rund 155 Sekunden zurück. Die Anzeige ist also nie echt live, sondern
  zwei bis drei Minuten verzögert.
- Ohne Parameter kommt der ganze Tag (um 08:06 Uhr UTC rund 550 kB, abends etwa das Dreifache). Kein Lizenzfeld.

**Noch unbestätigt:** ob `/frequency` die Parameter `start` und `end` annimmt und damit nur die letzten Minuten
liefert. Nimmt die API sie nicht an, steigt `app.grid.frequency_cache_seconds` auf 120, damit nicht alle
30 Sekunden der ganze Tag geladen wird.

Die Parser prüfen die Struktur und werfen bei Abweichung einen Fehler, statt falsche Werte zu zeigen.

## 1. Preis-Heatmap (`GET /api/grid/prices`)

**Ziel:** Ein Kalender zeigt, wann Strom an der Börse in den letzten 30 Tagen billig, teuer oder negativ war.

**Daten:** Die Viertelstundenpreise liegen schon in `grid_signal.price_eur_mwh`, werden aber nach 7 Tagen gelöscht.

- `app.best_times.retention_days` steigt von 7 auf 35.
- Neuer Wert `app.grid.price_history_days: 30`.
- Nachladen: Fehlen im Fenster der letzten 30 Tage ganze Tage, holt `GridSignalUpdater` sie beim nächsten
  fälligen Lauf mit einem einzigen Aufruf von `/price` (Start und Ende als Datum). Das passiert einmal nach dem
  Deploy und danach nur nach längeren Ausfällen.

**Antwort:**

```json
{
  "unit": "ct/kWh",
  "from": "2026-11-21",
  "to": "2026-12-20",
  "min": -4.2,
  "max": 31.7,
  "days": [
    { "date": "2026-12-20", "average": 9.4, "slots": [8.1, 7.9, null] }
  ],
  "attribution": "Börsenstrompreise: Bundesnetzagentur | SMARD.de (CC BY 4.0) via Energy-Charts"
}
```

- `slots`: 96 Werte je Tag in Ortszeit (Europe/Berlin), Index 0 ist 00:00 bis 00:15 Uhr. Fehlende Werte sind `null`.
  Am Tag der Zeitumstellung im März bleiben die vier Viertelstunden der fehlenden Stunde `null`. Im Oktober steht
  in der doppelten Stunde der Mittelwert beider Stunden.
- Umrechnung: €/MWh geteilt durch 10 ergibt ct/kWh, gerundet auf eine Nachkommastelle.
- `average`: Mittel der vorhandenen Werte des Tages, `null` ohne Werte.
- Cache 15 Minuten.

**Darstellung auf `/netz`:** Raster mit einer Zeile je Tag (neuester oben) und 96 Spalten. Farbskala von günstig
bis teuer, negative Preise in einer eigenen, klar anderen Farbe. Legende mit Zahlen. Zeigen oder Antippen nennt
Tag, Uhrzeit und Preis. Für Screenreader und als Alternative gibt es eine Tabelle je Tag mit niedrigstem,
höchstem und mittlerem Preis. Bei 320 px Breite bleibt das Raster ohne seitliches Scrollen lesbar.

Hinweis im Text: Es ist der Börsenpreis (Day-Ahead), ohne Steuern, Umlagen und Netzentgelte.

## 2. Strommix Deutschland jetzt (`GET /api/grid/mix`)

**Ziel:** Ein kleines Diagramm zeigt, woraus Deutschland gerade Strom erzeugt, neben dem lokalen Solarwert.

**Abruf:** Neuer `PowerMixUpdater` im bestehenden 15-Minuten-Cron. Er ruft `/public_power?country=de` für den
laufenden Tag ab, wenn der letzte Abruf älter als `app.grid.mix_refresh_minutes` (30) ist. Fehler werden
geloggt und brechen den Cron nicht ab.

**Speicher:** Tabelle `grid_mix` mit einer Zeile je Viertelstunde: `timestamp` (UTC, eindeutig), `fetched_at`,
`mix` (JSON, Gruppe zu MW), `load_mw`. Zeilen älter als 2 Tage werden gelöscht.

**Gruppen** (Zuordnung der Energy-Charts-Namen in der Config `app.grid.mix_groups`):
- Sonne: „Solar“
- Wind: „Wind onshore“, „Wind offshore“
- Wasser: „Hydro Run-of-River“, „Hydro water reservoir“
- Biomasse: „Biomass“
- Kohle: „Fossil brown coal / lignite“, „Fossil hard coal“
- Erdgas: „Fossil gas“
- Sonstige: „Fossil oil“, „Fossil coal-derived gas“, „Geothermal“, „Hydro pumped storage“, „Others“, „Waste“

Nicht zur Erzeugung zählen „Hydro pumped storage consumption“, „Cross border electricity trading“, „Load“,
„Residual load“ und die beiden Reihen „Renewable share of …“. „Load“ wird als `load_mw` gespeichert. Unbekannte
Namen landen in „Sonstige“ und werden geloggt.

**Antwort:** die jüngste Viertelstunde, in der alle Gruppen einen Wert haben.

```json
{
  "timestamp": "2026-12-20T10:45:00+01:00",
  "totalMw": 61240,
  "renewableShare": 0.47,
  "groups": [
    { "key": "wind", "label": "Wind", "mw": 21300, "share": 0.348 }
  ],
  "attribution": "Energy-Charts / Fraunhofer ISE (CC BY 4.0)"
}
```

- `renewableShare`: Sonne, Wind, Wasser und Biomasse an der Erzeugung, selbst gerechnet aus den Gruppen
- Ohne Daten oder wenn die jüngsten Daten älter als 3 Stunden sind: HTTP 200 mit `timestamp: null` und leeren
  Gruppen. Die Karte zeigt dann „gerade keine Daten“.
- Cache 15 Minuten. `/status` bekommt die Quelle „Strommix Deutschland (Energy-Charts)“.

**Darstellung auf `/netz`:** ein gestapelter Balken mit Legende und Prozentwerten, darunter der Zeitpunkt. Daneben
der lokale Wert aus `/api/summary`: „Schwabmünchen deckt gerade rund X % seines Bedarfs aus Sonne (geschätzt)“.
Beide Zahlen sind klar getrennt beschriftet, weil die eine den Anteil an der Erzeugung und die andere den Anteil
am Verbrauch meint.

## 3. Netzfrequenz (`GET /api/grid/frequency`)

**Ziel:** Ein Tacho um 50,00 Hz mit kurzer Erklärung.

**Abruf:** `FrequencyProvider` holt bei einer Anfrage die letzten `app.grid.frequency_window_seconds` (300)
von `/frequency?region=DE-Freiburg` und legt das Ergebnis `app.grid.frequency_cache_seconds` (30) in einem
eigenen Cache-Pool `cache.grid` ab (Dateisystem). Es gibt keinen Cron und keine Tabelle.

- Höchstens ein Abruf bei Energy-Charts je 30 Sekunden, und nur wenn jemand die Seite offen hat.
- Antwortet Energy-Charts mit 429, merkt sich der Provider die Wartezeit aus `Retry-After` und fragt so lange
  nicht nach.
- Schlägt der Abruf fehl, liefert der Endpunkt den letzten Wert bis zu 5 Minuten weiter. Danach HTTP 503.

**Antwort:**

```json
{
  "timestamp": "2026-12-20T10:58:31+01:00",
  "hz": 50.012,
  "deviationMhz": 12,
  "minHz": 49.981,
  "maxHz": 50.024,
  "ageSeconds": 44,
  "attribution": "Netzfrequenz: Energy-Charts / Fraunhofer ISE (CC BY 4.0)"
}
```

- `hz`: jüngster Messwert, `minHz` und `maxHz` über das Fenster
- `ageSeconds`: Alter des Messwerts zum Zeitpunkt der Antwort
- HTTP-Cache 30 Sekunden

**Darstellung auf `/netz`:** Halbkreis-Tacho von 49,80 bis 50,20 Hz als SVG. Markiert sind der Normalbereich
(±20 mHz, Totband der Regelung) und ±200 mHz (volle Primärregelleistung). Grenzen in der Config
`app.grid.frequency_*`. Darunter der Zahlenwert mit drei Nachkommastellen und „Stand HH:MM:SS Uhr“. Ist der Wert
älter als 5 Minuten, steht dort zusätzlich „Daten verzögert“. Die Karte heißt „Netzfrequenz“ ohne das Wort
„live“ und nennt den üblichen Verzug von zwei bis drei Minuten. Die Seite fragt alle 30 Sekunden neu, aber
nur solange der Tab sichtbar ist. Der Tacho hat einen Textersatz für Screenreader. Die Erklärung sagt in drei
Sätzen, was die Frequenz über Erzeugung und Verbrauch aussagt.

## 4. Seite `/netz` („Stromnetz“)

Neue Seite mit drei Karten in dieser Reihenfolge: Netzfrequenz, Strommix Deutschland, Preis-Heatmap. Jede Karte
lädt für sich und zeigt bei einem Fehler einen eigenen Hinweis, die anderen bleiben sichtbar.

- Route in `FrontendController` und `App.tsx`, Titel „Stromnetz – Singoldstrom“
- Verlinkt im Footer und aus der Karte „Strom und Markt“ auf der Startseite. Die Hauptnavigation bleibt bei fünf
  Einträgen.
- Abschnitt „Stromnetz“ auf `/methodik` mit Quellen, Gruppen und Grenzen

## 5. Strommix der Stadt (`GET /api/mix`)

**Ziel:** Eine Karte auf der Startseite zeigt, welche Erzeugungsanlagen es in Schwabmünchen gibt, nicht nur PV.

**Datenlage** (Export vom 17.12.2026, AGS `09772200`): 23 Verbrennungsanlagen, davon 19 in Betrieb, fast alle
Erdgas-BHKW, zusammen rund 5 MW. 1 Biomasse-Anlage mit 50 kW. Keine Windkraft, keine Geothermie, keine Kernkraft.
Dazu die schon importierten PV-Anlagen (25,1 MWp) und 6 Wasserkraft-Einheiten.

**Import:**
- Neuer `GenerationUnitExtractor` liest `EinheitenBiomasse`, `EinheitenVerbrennung`, `EinheitenWind` und
  `EinheitenGeothermieGrubengasDruckentspannung` für die Gemeinde.
- Neuer Datensatz `GenerationUnitRecord` und Tabelle `generation_unit`: `mastr_number` (eindeutig), `carrier`,
  `gross_kw`, `net_kw`, `commissioned_at`, `decommissioned_at`, `status`. Keine Koordinaten, keine Adresse, kein
  Betreiber.
- `carrier` ist ein Enum: `biomass`, `natural_gas`, `other_gas`, `wind`, `other`. Die Zuordnung läuft über den
  Katalogwert von `Energietraeger`, wie beim bestehenden `CatalogMapper`. Unbekannte Werte werden `other`.
- Der Export bekommt den Schlüssel `generationUnits`. `MastrImporter` ersetzt die Tabelle nur, wenn der Schlüssel
  im Payload steht (wie bei `hydroUnits`), damit ältere Exporte weiter funktionieren.

**Gruppen der Anzeige** (fest): Sonne, Wasserkraft, Wind, Blockheizkraftwerke (Erdgas, Biomasse und andere Gase).
Gezählt werden nur Einheiten in Betrieb. Leistung ist die Nettonennleistung, bei PV die installierte Leistung
wie auf dem Dashboard.

**Schutzregel:** Hat eine Gruppe weniger als `app.mastr.ticker_min_group` (3) Einheiten, nennt die Antwort nur
die Anzahl. `kw` und `share` sind `null`, und die Gruppe fehlt im Balken. Innerhalb der Blockheizkraftwerke
nennt die Karte je Brennstoff nur die Anzahl, nie die Leistung.

**Antwort:**

```json
{
  "totalKw": 35480,
  "groups": [
    { "key": "solar", "label": "Sonne", "units": 2045, "kw": 25100, "share": 0.707 },
    { "key": "thermal", "label": "Blockheizkraftwerke", "units": 20, "kw": 5020, "share": 0.141,
      "fuels": [ { "key": "natural_gas", "units": 19 }, { "key": "biomass", "units": 1 } ] }
  ],
  "solarNowKw": 3120,
  "solarNowShareOfCapacity": 0.124,
  "asOf": "2026-12-17"
}
```

- `solarNowKw`: aktuelle PV-Schätzung wie in `/api/summary`
- `asOf`: Datum des MaStR-Exports
- Cache 15 Minuten

**Darstellung:** Karte „Strommix der Stadt“ auf der Startseite vor dem Wärmepumpen-Wetter. Gestapelter Balken
der installierten Leistung mit Legende, Anzahl und Leistung je Gruppe. Darunter: „Die Sonne liefert gerade rund
X kW, das sind Y % der installierten Solarleistung (geschätzt).“ Hinweis: „Für Wasserkraft und
Blockheizkraftwerke gibt es keine Live-Werte. Gezeigt ist die installierte Leistung, nicht die Erzeugung.“

## 6. Offene API und Home Assistant

**`GET /api/now`:** die wichtigsten aktuellen Werte in einer flachen Antwort, für Home Assistant, das Widget und
den Kiosk.

```json
{
  "timestamp": "2026-12-20T11:00:00+01:00",
  "pvKw": 3120,
  "todayKwh": 4210,
  "todayForecastKwh": 9800,
  "installedKwp": 25100,
  "selfSufficiencyNow": 0.38,
  "selfSufficiencyToday": 0.21,
  "priceCtKwh": 9.4,
  "trafficLight": "green",
  "attribution": "Singoldstrom (Schätzung aus MaStR und Open-Meteo), Preise: SMARD.de via Energy-Charts"
}
```

Die Werte kommen aus den bestehenden Providern (`SummaryProvider`, `BestTimesProvider`), nichts wird neu
berechnet. Fehlende Werte sind `null`. Cache 5 Minuten.

**CORS:** Alle öffentlichen `GET /api/*`-Antworten bekommen `Access-Control-Allow-Origin: *`. `/api/internal/*`
bekommt den Header nie. Umsetzung als Response-Listener, mit Test für beide Fälle.

**OpenAPI:** `config/openapi.json` (OpenAPI 3.1, von Hand gepflegt), ausgeliefert unter `GET /api/openapi.json`.
Beschrieben sind alle öffentlichen Endpunkte mit Zweck, Parametern, Antwortschema der obersten Ebene und einem
Beispiel. Ein PHPUnit-Test vergleicht die Pfade der Datei mit den Routen: Jede öffentliche Route `/api/*` steht
in der Datei, und jeder Pfad der Datei existiert als Route. `/api/internal/*` steht nicht darin.

**Seite `/entwickler`** („API und Home Assistant“):
- Liste der Endpunkte, erzeugt aus `/api/openapi.json` (Pfad, Zweck, Link zum Aufruf). Kein Swagger UI.
- Nutzungsregeln: Daten sind Schätzungen. Abruf höchstens alle 5 Minuten. Quellenangabe wie im Feld `attribution`.
  Felder können dazukommen; wird eines entfernt, steht das vorher auf dieser Seite.
- Home-Assistant-Vorlage zum Kopieren: REST-Sensor auf `/api/now` mit `scan_interval: 900` und Template-Sensoren
  für PV-Leistung (kW, `device_class: power`), Erzeugung heute (kWh, `device_class: energy`), Eigenversorgung (%)
  und Börsenpreis (ct/kWh). Dieselbe Vorlage liegt als `docs/home-assistant.md` im Repo.

Die Lizenz der eigenen Schätzwerte folgt der Angabe auf `/daten`. Dort steht sie schon für die CSV-Dateien, die
API-Seite verweist darauf.

## 7. Widget (`/widget`) und Seite `/einbetten`

**`/widget`:** eine eigene, schlanke Ansicht ohne Kopf, Navigation und Footer. Inhalt: „Schwabmünchen erzeugt
gerade“ mit der PV-Leistung, darunter Erzeugung heute und Eigenversorgung, Stand-Uhrzeit, der Hinweis
„Schätzung · kein offizielles Angebot der Stadt“ und der Link „singoldstrom.de“ (öffnet in neuem Tab).

- Daten aus `/api/now`, neu geladen alle 5 Minuten
- Parameter `theme=hell|dunkel|auto` (Standard `auto`, folgt dem System). Das Widget liest und schreibt keinen
  lokalen Speicher.
- Passt sich der Breite an, ab 240 × 160 px nutzbar
- `<meta name="robots" content="noindex">` für `/widget` und `/kiosk`
- Kein Service Worker, kein Manifest in dieser Ansicht

**`/einbetten`:** Vorschau des Widgets, Auswahl von Farbschema und Größe, dazu der fertige Code zum Kopieren:

```html
<iframe src="https://singoldstrom.de/widget" title="Sonnenstrom in Schwabmünchen" width="320" height="200"
        loading="lazy" style="border:0"></iframe>
```

Hinweis für Betreiber fremder Seiten: Beim Laden des Widgets fragt der Browser ihrer Besucher singoldstrom.de an.
Dabei fällt die IP-Adresse im Server-Log an, sonst nichts; es gibt keine Cookies. Derselbe Satz kommt in die
Datenschutzerklärung.

Bisher setzt die Anwendung keine Header gegen das Einbetten. Daran ändert sich nichts.

## 8. Kiosk-Modus (`/kiosk`)

**Ziel:** eine Vollbildansicht für einen Bildschirm im Rathaus, in der Stadthalle oder in einer Schule, die ohne
Bedienung läuft.

**Ansichten** (Schlüssel für den Parameter in Klammern):
1. Jetzt (`jetzt`): PV-Leistung groß, Eigenversorgung, Erzeugung heute
2. Tageskurve (`kurve`): Erzeugung und Prognose heute
3. Ausbau (`ausbau`): Anlagen, installierte Leistung, Speicher, Zubau im laufenden Jahr
4. Strommix der Stadt (`mix`)
5. Beste Zeit für Strom (`zeit`): Stromampel und günstigste Zeitfenster heute
6. Stromnetz (`netz`): Netzfrequenz und Strommix Deutschland

**Verhalten:**
- Wechsel alle `sekunden` (Parameter, Standard 20, erlaubt 10 bis 120). `ansichten=jetzt,kurve` wählt aus und
  legt die Reihenfolge fest. Unbekannte Schlüssel werden ignoriert, bei leerer Auswahl gelten alle.
- `theme=hell|dunkel|auto` wie beim Widget
- Daten werden alle 5 Minuten neu geladen, die Frequenz alle 30 Sekunden, solange ihre Ansicht dran ist. Schlägt
  das Laden fehl, bleiben die letzten Werte stehen und die Fußzeile nennt „Daten von HH:MM Uhr“. Eine Ansicht
  ohne Daten wird übersprungen.
- Einmal am Tag um 04:00 Uhr lädt die Seite sich neu, damit ein neuer Stand der Anwendung ankommt.
- Die Seite hält den Bildschirm wach (Wake Lock), wo der Browser das kann.
- Knopf „Vollbild“, weil Browser Vollbild nur nach einer Eingabe erlauben. Der Mauszeiger verschwindet nach
  5 Sekunden ohne Bewegung. Leertaste pausiert, Pfeiltasten blättern.
- Mit `prefers-reduced-motion` wechseln die Ansichten ohne Überblendung.
- Fußzeile auf jeder Ansicht: Uhrzeit, „singoldstrom.de“, „Schätzung · kein offizielles Angebot der Stadt“,
  Fortschritt der Ansichten.
- Schrift und Zahlen sind auf Lesbarkeit aus einigen Metern ausgelegt und skalieren mit der Bildschirmgröße.

Die Ansichten sind eigene Komponenten unter `frontend/src/components/kiosk/`. Sie nutzen die bestehenden
API-Hooks und, wo es passt, die bestehenden Diagramme.

Der Link zum Kiosk und seine Parameter stehen auf `/einbetten`.

## Reihenfolge und Commits

Je Schritt ein Commit oder eine kleine Folge, nach jedem Schritt laufen die Checks:

1. Preis-Historie und `/api/grid/prices`
2. `grid_mix`, `PowerMixUpdater`, `/api/grid/mix`, Quelle auf `/status`
3. `/api/grid/frequency`
4. Seite `/netz` mit den drei Karten
5. `generation_unit`, Extraktor, Import, `/api/mix`, Karte auf der Startseite
6. `/api/now`, CORS, OpenAPI, Seite `/entwickler`, `docs/home-assistant.md`
7. `/widget` und `/einbetten`
8. `/kiosk`
9. Doku: `docs/PLAN.md` (neue Phase 12, Ideen abgehakt), `docs/DECISIONS.md`, `/methodik`, Datenschutz, Footer

## Tests

- **Backend:** Unit-Tests für die Umrechnung der Preise in Ortszeit-Slots (auch beide Tage der Zeitumstellung),
  die Gruppenzuordnung des Strommix, die Schutzregel des Stadt-Mix, den Frequenz-Cache (Treffer, abgelaufen,
  Fehler mit altem Wert, 429 mit Wartezeit). Funktionstests je Endpunkt, für CORS und für den Abgleich von
  OpenAPI und Routen. Extraktor-Test mit neuen XML-Fixtures für Biomasse und Verbrennung.
- **Frontend:** Tests je Karte, Seite und Kiosk-Ansicht, dazu Wechsel, Pause, Parameter und Fehlerfall des
  Kiosks mit gefälschter Uhr. Widget-Test für die Parameter und den Link.
- Vor „fertig“: `make check`. In der Sandbox laufen Mago, PHPUnit gegen SQLite, `tsc` und Vitest mit Coverage.
  Nicht prüfbar sind dort die Migration gegen MariaDB und der Vite-Build; das steht im Abschlussbericht.

## Schritte des Betreibers

Vor dem Bau, damit die Parser gegen echte Antworten gebaut werden:

```
curl -s 'https://api.energy-charts.info/public_power?country=de' -o var/public_power.json
curl -s 'https://api.energy-charts.info/frequency?region=DE-Freiburg' -o var/frequency.json
```

Die Dateien landen in `var/` (nicht im Repo). Daraus entstehen gekürzte Fixtures in
`tests/Fixtures/energy-charts/`, denn die Frequenz-Antwort kann mehrere Megabyte groß sein.

Nach dem Deploy:
- den MaStR-Import einmal laufen lassen (GitHub Action), damit `generation_unit` gefüllt ist
- `/netz` öffnen und prüfen, wie alt der Frequenzwert ist („Stand“ gegen die Uhr)
- `/status` prüfen: „Strommix Deutschland (Energy-Charts)“ ist grün
- die Lizenzangaben von Energy-Charts für `/public_power` und `/frequency` prüfen (erwartet: CC BY 4.0)
- Widget auf einer fremden Testseite einbetten und den Kiosk auf dem Zielbildschirm ansehen

## Abweichungen bei der Umsetzung (20.12.2026)

- `generation_unit` trägt zusätzlich Postleitzahl, Ort, Koordinaten und Betreiber (Organisation, Name), weil der
  Betreiber Biogas, Blockheizkraftwerke und Windkraft auch auf der Anlagenkarte sehen wollte. Es gilt die Anzeigeregel
  der Karte: Punkte nur für Organisationen ohne Personenbezug, alles andere im Aggregat.
- Die Anlagenkarte hat drei neue Ebenen: „Biogas und Biomasse“, „Blockheizkraftwerke“, „Windkraft“.
- Anzeigereihenfolge im Strommix Deutschland: Sonne, Wasserkraft, Wind, Biomasse, Kohle, Gas, Sonstige.
- Die Tageskurve im Kiosk wird über die Höhe vergrößert, nicht über CSS-`zoom`.
- `start`/`end` von `/frequency` sind mit einer echten Antwort geprüft (301 Werte für fünf Minuten).
