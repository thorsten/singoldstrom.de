# SingoldStrom – Projektplan

Energie-Dashboard für Schwabmünchen: Wie viel Sonnenstrom erzeugt die Stadt gerade, wie
schnell wächst die PV, und wo kann man laden?

Live unter https://singoldstrom.de

---

## 1. Ziele

- **Live-Kachel:** geschätzte aktuelle PV-Leistung der Stadt (kW) und Tagesertrag (kWh)
- **Tageskurve:** geschätzte Erzeugung heute im 15-Minuten-Raster, dazu gestern zum Vergleich
- **Ausbaukurve:** installierte PV-Leistung (kWp), Anzahl der Anlagen und Speicherkapazität pro Jahr
- **Ortsteile:** kWp je Ortsteil und kWp pro Einwohner (Einwohnerzahlen optional)
- **Ladesäulen:** Karte aller öffentlichen Ladepunkte mit Leistung, Steckertyp und Betreiber,
  dazu die Ausbaukurve der Ladeleistung
- **„Jetzt grün laden“-Hinweis:** abgeleitet aus der aktuellen PV-Schätzung im Verhältnis zum Tagesmaximum

Nicht-Ziele (vorerst): Nutzerkonten, Tracking, Live-Belegung der Ladesäulen (kommt in Phase 10),
genaue Ertragsmodellierung mit Verschattung und Temperatur.

---

## 2. Stack

| Bereich       | Wahl                                                                 |
|---------------|----------------------------------------------------------------------|
| Backend       | Symfony 8, PHP 8.5, Doctrine ORM, reine JSON-API unter `/api`        |
| Datenbank     | MariaDB                                                              |
| Frontend      | React 19, TypeScript (strict), Tailwind CSS 4, Vite                  |
| Integration   | `pentatrion/vite-bundle`: Symfony rendert eine Twig-Shell, Vite liefert das Bundle |
| Charts        | Recharts oder ECharts (in Phase 3 entscheiden)                       |
| Karte         | Leaflet über `react-leaflet`                                          |
| Tests Backend | PHPUnit 13, Mago (Lint, Format, Analyse), Abdeckung ≥ 80 %           |
| Tests Frontend| Vitest und Testing Library, Abdeckung ≥ 80 % (v8-Coverage)           |
| Lokal         | Docker Compose: PHP-FPM, Nginx, MariaDB (Dev und Test), Node/Vite, Adminer, Cron-Simulation |
| Commits       | Conventional Commits, lokaler Hook und commitlint in der CI          |
| Hosting       | all-inkl (FTP, kein SSH), Domain `singoldstrom.de`                   |
| Build         | ausschließlich GitHub Actions (Tests, Composer `--no-dev`, Vite-Build) |
| Deployment    | FTP auf all-inkl aus GitHub Actions, bei Push auf `main` nach grüner CI |

### Verzeichnisstruktur

```
/                 Symfony-Projekt (bin/, config/, src/, templates/, public/, tests/)
/frontend         React-App (Vite, TS, Tailwind), Build nach public/build
/docs             Plan, Entscheidungen, Datenquellen
/.github/workflows  ci.yml, deploy.yml, import-mastr.yml, import-ladesaeulen.yml
```

---

## 3. Datenquellen

### 3.1 Marktstammdatenregister (MaStR), Bundesnetzagentur
- **Inhalt:** Solaranlagen und Stromspeicher, je Einheit mit MaStR-Nummer, Bruttoleistung (kWp),
  Nettonennleistung, Inbetriebnahme, Stilllegung, Lage (Gebäude/Freifläche), Hauptausrichtung,
  Neigung, PLZ, Ort, Gemeindeschlüssel
- **Zugang:** täglicher Gesamtdatenexport (ZIP mit XML-Dateien, mehrere GB). Der Dateiname enthält
  das Datum, deshalb den Link von der Downloadseite auslesen und nicht fest verdrahten.
- **Filter:** Gemeindeschlüssel von Schwabmünchen (im Export prüfen), zusätzlich PLZ 86830 als Plausibilitätscheck
- **Wichtig:**
  - Der Export ist zu groß für das Webhosting. Der Import läuft deshalb in **GitHub Actions**
    (siehe 5.1) und überträgt nur das gefilterte Ergebnis.
  - Bei kleinen Anlagen natürlicher Personen gibt es keine genauen Koordinaten. Solche Anlagen
    **nie einzeln auf der Karte zeigen**, sondern immer aggregiert (Ortsteil bzw. Stadt).
  - Stillgelegte Anlagen und Anlagen „in Planung“ beim Summieren herausrechnen.
- **Lizenz:** Datenlizenz Deutschland – Namensnennung (vor Veröffentlichung prüfen), Quellenangabe im Footer.

### 3.2 Ladesäulenregister, Bundesnetzagentur
- **Inhalt:** öffentlich zugängliche Ladepunkte mit Betreiber, Adresse, Koordinaten, Nennleistung,
  Anzahl Ladepunkte, Steckertypen, Inbetriebnahme, Normal-/Schnellladen
- **Zugang:** CSV- bzw. XLSX-Download (Link ebenfalls von der Seite auslesen). Spaltennamen
  ändern sich gelegentlich, deshalb ein Mapping per Header-Namen statt nach Spaltenposition.
- **Filter:** Ort Schwabmünchen bzw. Umkreis (konfigurierbar, Standard 5 km um den Stadtmittelpunkt)
- **Lizenz:** vor Veröffentlichung prüfen, Quellenangabe im Footer.

### 3.3 Einstrahlung: Open-Meteo
- **Endpoint:** Forecast-API mit `minutely_15` bzw. `hourly`, Parameter `global_tilted_irradiance`
  mit `tilt` und `azimuth` (Open-Meteo-Konvention: 0 = Süd, −90 = Ost, 90 = West)
- **Koordinaten:** Stadtmitte Schwabmünchen, ca. 48.18 N / 10.76 E (in Config)
- Kein API-Schlüssel nötig. Lizenz CC BY 4.0, Quellenangabe im Footer.
- Fallback bzw. Alternative: Bright Sky (DWD-Daten).

### 3.4 Kartenkacheln
- Die OpenStreetMap-Standardkacheln übertragen die IP der Besucher an Dritte. Für die
  Datenschutzerklärung entweder darauf hinweisen oder Kacheln über einen eigenen Proxy bzw. Cache ausliefern.
  Entscheidung in Phase 4.

---

## 4. Domänenmodell (Doctrine)

```
PvUnit
  mastrNumber (unique, SEE…)  grossKwp  netKw  commissionedAt  decommissionedAt?
  status  location (BUILDING|GROUND|OTHER)  orientation (enum)  tilt (enum)
  postalCode  city  district?  municipalityKey  latitude?  longitude?
  importedAt

StorageUnit
  mastrNumber (unique)  usableKwh  powerKw  commissionedAt  decommissionedAt?
  postalCode  city  district?  linkedPvUnitNumber?

ChargingStation
  externalId (aus Register, sonst Hash aus Adresse+Koordinaten)  operator  street  postalCode  city
  latitude  longitude  totalPowerKw  chargePointCount  connectorTypes (json)
  type (NORMAL|FAST)  commissionedAt

OrientationBucket          // Aggregation für die Ertragsschätzung
  orientation  tilt  azimuthDeg  tiltDeg  totalKwp      (wird nach jedem MaStR-Import neu berechnet)

GenerationEstimate
  timestamp (15-min, UTC)  estimatedKw  irradianceWeighted  source  createdAt
  unique(timestamp)

ImportRun
  type (MASTR|CHARGING|IRRADIANCE)  startedAt  finishedAt?  status  rowCount  message?
```

Enum-Mapping MaStR → Winkel (in `src/Estimation/OrientationMapper.php`, mit Tests):
- Hauptausrichtung Süd = 0°, Süd-West = 45°, West = 90°, Ost = −90° usw.; „Ost-West“ als zwei
  Hälften mit je ±90°; „nachgeführt“ als Süd mit 35° Neigung, Faktor 1,2 (Annahme, dokumentieren)
- Neigungsklassen auf Mittelwerte abbilden (z. B. „20–40 Grad“ → 30°); Fassade → 90°
- Fehlende Angaben → Süd, 30° (Annahme dokumentieren und den Anteil im Dashboard ausweisen)

---

## 5. Datenflüsse

### 5.1 MaStR-Import (wöchentlich, GitHub Actions)
1. Der Workflow `import-mastr.yml` läuft per Cron (Sonntag nachts) und manuell (`workflow_dispatch`).
2. Er lädt den Gesamtdatenexport, entpackt nur die nötigen XML-Dateien (Solar, Speicher).
3. Das PHP-CLI-Command `app:mastr:extract` streamt die Daten mit `XMLReader`, filtert auf
   Schwabmünchen und schreibt `mastr-schwabmuenchen.json` (wenige hundert KB).
4. Der Workflow schickt die JSON per `POST /api/internal/import/mastr` an die Produktion
   (Bearer-Token aus GitHub Secret). Alternativ wird die Datei per FTP abgelegt und von dort importiert.
5. Das Backend upsertet nach MaStR-Nummer, berechnet die `OrientationBucket`s neu und schreibt einen `ImportRun`.
6. Plausibilitätscheck: Weicht die Gesamtleistung um mehr als 20 % von der Vorwoche ab, wird der
   Import abgebrochen und der Workflow schlägt fehl.

### 5.2 Ladesäulen-Import (wöchentlich, GitHub Actions)
Wie 5.1, mit `app:charging:extract` → `POST /api/internal/import/charging`.

### 5.3 Einstrahlung und Schätzung (alle 15 Minuten, all-inkl-Cronjob)
- all-inkl-Cronjobs rufen URLs auf. Endpoint: `POST|GET /api/internal/cron/irradiance?token=…`
  (Token aus `.env.local`, Vergleich mit `hash_equals`).
- Ablauf: pro `OrientationBucket` die Einstrahlung von Open-Meteo holen. Requests bündeln, denn
  Open-Meteo erlaubt mehrere Koordinaten- bzw. Parametersätze pro Call.
- Schätzung pro Zeitschritt:
  `P = Σ_bucket ( kWp_bucket × GTI_bucket / 1000 × PR )`, mit `PR = 0,80` aus der Config
- Speichert die letzten Werte und die Prognose für den Rest des Tages, idempotent per `timestamp`.
- Laufzeit deutlich unter dem PHP-Limit halten: kein Import, nur HTTP-Calls und wenige Inserts.
- Lokal bzw. als Alternative: `bin/console app:irradiance:fetch`.

---

## 6. API (öffentlich, nur lesend, gecacht)

| Endpoint                        | Inhalt                                                         |
|---------------------------------|----------------------------------------------------------------|
| `GET /api/summary`              | kWp gesamt, Anlagenzahl, Speicher-kWh, Ladepunkte, aktuelle Schätzung, Stand der Daten |
| `GET /api/generation?date=`     | 15-Minuten-Reihe für einen Tag (Standard heute), plus Vortag   |
| `GET /api/buildout`             | pro Jahr: neue/kumulierte kWp, Anlagen, Speicher, Ladeleistung |
| `GET /api/districts`            | Aggregation je Ortsteil (aus Ortsangaben im MaStR abgeleitet, nicht fest kodiert) |
| `GET /api/charging-stations`    | GeoJSON FeatureCollection                                      |
| `GET /api/meta`                 | Quellen, Lizenzen, Zeitpunkt der letzten Importe, Annahmen (PR, Fallbacks) |
| `GET /api/plants`               | GeoJSON der einzeln gezeigten Anlagen (PV, Wasserkraft, Speicher, Kraft-Wärme-Kopplung erneuerbar und fossil, Wind) und Aggregat für den Rest |
| `GET /api/mix`                  | Strommix der Stadt: installierte Leistung je Gruppe (Kraft-Wärme-Kopplung nach Energieträger: erneuerbar oder Erdgas), Energieträger als Anzahl, Sonne mit aktueller Schätzung |
| `GET /api/grid/frequency`       | Netzfrequenz (Energy-Charts, Freiburg), über den Server mit Cache |
| `GET /api/grid/mix`             | Strommix Deutschland, jüngste vollständige Viertelstunde       |
| `GET /api/grid/prices`          | Day-Ahead-Preise je Viertelstunde, letzte 30 Tage              |
| `GET /api/grid/forecast`        | Solar- und Lastprognose Deutschland für heute (Energy-Charts)  |
| `GET /api/solar-share`          | Solaranteil am Verbrauch: Stadt (Schätzung) neben Deutschland  |
| `GET /api/comparison`           | kWp je Einwohner: Stadt, Nachbarstädte, Landkreis (nur Summen) |
| `GET /api/storage`              | Batteriespeicher im Detail: Größe (Median), Leistung, neue Speicher je 100 neue Solaranlagen |
| `GET /api/months`, `GET /api/months/{JJJJ-MM}` | Monatsberichte: verfügbare Monate und ein Monat (Erzeugung, Zubau, Marktwert, CO₂) |
| `GET /api/now`                  | kompakte Zusammenfassung für Home Assistant und eigene Anwendungen |
| `GET /api/openapi.json`         | OpenAPI-Beschreibung aller öffentlichen Endpoints              |

- HTTP-Cache: `Cache-Control: public, max-age=300` für `summary` und `generation`, eine Stunde für den Rest
- Antworten als typisierte DTOs. Die TypeScript-Typen im Frontend werden händisch gepflegt
  (oder später per OpenAPI generiert).
- Interne Endpoints unter `/api/internal/*` mit eigener Firewall und Token, außerdem `noindex`.
- Öffentliche `GET`-Antworten tragen `Access-Control-Allow-Origin: *` (seit Phase 12), die internen nicht.

---

## 7. Frontend

- **Seiten:** eine Startseite mit dem Dashboard, dazu `/ueber` (Projekt und Autor), `/methodik` (Rechenweg, Annahmen,
  Quellen), `/impressum` und `/datenschutz`
- **Seit Phase 12:** `/netz` (Netzfrequenz, Strommix Deutschland, Preis-Heatmap), `/entwickler` (offene API,
  Home-Assistant-Vorlage), `/einbetten` (Widget- und Kiosk-Baukasten) sowie `/widget` und `/kiosk` ohne Navigation,
  Service Worker und Manifest
- **Komponenten:**
  - `LiveTile`: aktuelle kW, Tagesertrag, Vergleich mit gestern, „grün laden“-Badge
  - `DayChart`: Tageskurve heute bzw. gestern, Prognoseteil gestrichelt
  - `BuildoutChart`: Balken für den Zubau pro Jahr, Linie für den kumulierten Wert
  - `DistrictTable`: Ortsteile, sortierbar
  - `ChargingMap`: Leaflet-Karte mit Ladepunkten, Popup mit Details, Filter Normal-/Schnellladen
  - `SourcesFooter`: Quellenangaben und Datenstand
- **Daten:** Laden mit `fetch` und einem kleinen Hook (`useApi`), oder TanStack Query, falls das
  Polling wächst. Die Live-Kachel pollt alle 5 Minuten.
- **Design:** siehe `docs/DESIGN.md`. Farbwelt der Stadt Schwabmünchen, Hell- und Dunkelmodus (`prefers-color-scheme` plus Umschalter), mobil zuerst
- **Barrierefreiheit:** Charts bekommen eine Tabellen-Alternative, Kontraste nach WCAG AA
- **Keine Cookies, kein Tracking.** Damit braucht es auch keinen Consent-Banner.

---

## 8. Phasen

### Phase 0 – Setup
- [x] Docker-Compose-Infrastruktur: `php` (8.5-FPM mit pcov/Xdebug), `nginx`, `db` (MariaDB 11.8), `db-test`, `node` (Vite), `adminer`, optional `cron` (simuliert den all-inkl-Cronjob); `Makefile` mit allen Befehlen
- [x] Conventional Commits: `.githooks/commit-msg` (`make hooks`)
- [x] Symfony-8-Skeleton in den Container holen. Das Verzeichnis ist nicht leer, deshalb `composer create-project symfony/skeleton /tmp/sk` ausführen und den Inhalt ins Projekt kopieren (bestehende `.gitignore` zusammenführen); danach Doctrine, `.env` mit `DATABASE_URL` aus `compose.yaml`, `.env.test` auf `db-test`
- [x] commitlint in der CI (`@commitlint/config-conventional`, z. B. `wagoid/commitlint-github-action` für PRs und Pushes)
- [x] `frontend/` mit Vite, React 19, TS strict, Tailwind 4; `pentatrion/vite-bundle` eingebunden
- [x] Mago und PHPUnit 13 konfigurieren, Coverage-Gate 80 %; Vitest mit Coverage-Gate 80 %
- [x] Layout nach `docs/DESIGN.md` umsetzen: Design-Tokens als Tailwind-Theme mit CSS-Variablen für Hell und Dunkel, Theme-Umschalter, Fonts selbst gehostet
- [x] GitHub Actions `ci.yml`: Mago, PHPUnit, `tsc --noEmit`, Vitest, Frontend-Build
- [x] Platzhalterseite „SingoldStrom – bald hier“ mit Impressum und Datenschutz, per FTP deployen (live seit 18.12.2026)
- [x] `deploy.yml` (Push auf `main`, nur nach grüner CI):
  - Build in der Action: `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`, `cache:clear --env=prod` bzw. Warmup
  - FTP-Deploy auf all-inkl (z. B. `SamKirkland/FTP-Deploy-Action`, inkrementell per Sync-State-Datei); Zugangsdaten als GitHub Secrets (`FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`)
  - Ausschließen: `.env.local`, `var/`, `tests/`, `frontend/node_modules`, `.git*`
  - `.env.local` mit Secrets (DB, Cron- und Import-Token) einmalig per Hand auf den Server legen
  - Doctrine-Migrationen: kein SSH, deshalb nach dem Deploy ein geschützter Endpoint `POST /api/internal/migrate`, den der Workflow mit Token aufruft
  - Document Root bei all-inkl auf `public/` stellen

### Phase 1 – MaStR
- [x] Entities `PvUnit`, `StorageUnit` und `ImportRun`, dazu Migrationen
- [x] `app:mastr:extract` (Streaming mit `XMLReader`, Filter, JSON-Ausgabe), getestet mit kleinen XML-Fixtures
- [x] Import-Endpoint mit Upsert, Plausibilitätscheck und `ImportRun`
- [x] `import-mastr.yml` in GitHub Actions
- [x] **Meilenstein:** erste echte Zahlen (Anlagen, kWp, Speicher) prüfen und mit eigenen Erwartungen bzw. Presseberichten abgleichen
  (Export 17.12.2026: 2.045 PV-Anlagen in Betrieb, 25,1 MWp; 898 Speicher, 26,0 MWh; Gemeindeschlüssel 09772200 bestätigt)

### Phase 2 – Schätzung
- [x] `OrientationMapper` und `OrientationBucket`, mit Tests für alle Enum-Werte
- [x] Open-Meteo-Client (Symfony HttpClient, gemockt in Tests)
- [x] `GenerationEstimator` als reine Funktion, vollständig getestet
- [x] Cron-Endpoint und Command
- [x] all-inkl-Cronjob einrichten (läuft seit 18.12.2026)
- [x] Plausibilisierung gegen die eigene PV-Anlage (Betreiber, braucht Live-Daten) (Home Assistant bzw. SMA): Verlauf der Kurve vergleichen, Performance Ratio ggf. justieren (erledigt am 21.12.2026: Monatserträge Januar bis November 2026 einer Süd-Anlage mit 38° Neigung gegen die Einstrahlung des Open-Meteo-Archivs ergeben eine Performance Ratio von 0,79, April bis September 0,80, Januar und Februar 0,68 und 0,73; der Tagesverlauf passt an einem klaren Tag, Korrelation 0,98. Die 0,80 bleiben)

### Phase 3 – Dashboard
- [x] API-Endpoints `summary`, `generation`, `buildout` und `segments` (statt `districts`, siehe `docs/DECISIONS.md`), mit Funktionstests
- [x] `LiveTile`, `DayChart`, `BuildoutChart` und `SegmentTable` (Nutzungsbereiche statt Ortsteile)
- [x] Seite `/ueber` mit der Methodik (seit 20.12.2026 getrennt: `/ueber` für Projekt und Autor, `/methodik` für die Methodik)

### Phase 4 – Ladesäulen
- [x] Entity `ChargingStation`, `app:charging:extract`, Import-Endpoint und Workflow
- [x] `GET /api/charging-stations` als GeoJSON
- [x] `ChargingMap`; Entscheidung, wie die Kartenkacheln datenschutzkonform eingebunden werden
- [x] Ladeleistung in der Ausbaukurve
- [x] „Jetzt grün laden“-Badge

### Phase 5 – Feinschliff und Launch
- [x] Open-Graph-Bild und Meta-Tags, Favicon
- [x] Lighthouse ≥ 95 in allen Kategorien (lokal gemessen, siehe `docs/DECISIONS.md`; nach dem Deploy gegen die Domain wiederholen)
- [x] Fehler-Monitoring: Ein fehlgeschlagener Import oder ein Cron, der länger als eine Stunde nicht gelaufen ist, wird im Dashboard als „Daten veraltet“ angezeigt; zusätzlich Mail an den Admin
- [x] Mobil ohne Querscrollen (ab 320 px Breite geprüft) und installierbare PWA: `public/manifest.webmanifest`, Icons 192/512 und maskierbar (Vorlage `frontend/og/icon-maskable.html`), Service Worker `public/sw.js` (Seiten und API erst Netz, offline der letzte Stand; `/build/` erst Cache)
- [x] Launch: Lokalpresse, Stadt, Vereine, LinkedIn (Betreiber) (erledigt am 20.12.2026 über LinkedIn und eine lokale Facebook-Gruppe)

---

### Phase 6 – Erweiterungen (priorisiert)
- [x] **Nachkorrektur mit Satellitendaten:** Bei Hochnebel überschätzt das Wettermodell die Einstrahlung deutlich (17.12.2026: Dashboard 1,55 kWh/kWp, Referenzanlage Süd 38° nur 1,16 kWh/kWp). Der Cron überschreibt die Werte der letzten 24–48 Stunden mit satellitengestützter Einstrahlung (Open-Meteo, EUMETSAT). Die Live-Schätzung bleibt modellbasiert. Vorher prüfen: Verzögerung, Abdeckung, Lizenz. Methodik auf `/ueber` ergänzen. (umgesetzt 18.12.2026 mit `eumetsat_lsa_saf_msg`; offen: prüfen, ob EUMETSAT LSA SAF eine eigene Namensnennung verlangt)
- [x] **Eigenversorgungsquote:** Jahresstromverbrauch der Stadt über die BDEW-Standardlastprofile 2025 auf Viertelstundenwerte verteilen und mit der PV-Schätzung vergleichen. Umsetzung und Entscheidungen: `docs/superpowers/specs/2026-12-18-self-sufficiency-design.md`.
  - Profile: H25 (Haushalte, mit Dynamisierung) und G25 (Gewerbe, Kommune), je Monat und Tagtyp (Werktag, Samstag, Sonn-/Feiertag), als JSON in `config/load-profiles/`. Jedes Profil wird pro Kalenderjahr auf den Jahresverbrauch normiert.
  - Config `app.consumption.*`: drei Sektorwerte Haushalte 17.300 MWh, Gewerbe/Industrie 56.800 MWh, Kommune 2.400 MWh (Summe 76.500 MWh, Datenstand 2022); der Gewerbeanteil folgt zu 50 % einem konstanten Bandprofil (`commercial_band_share`), der Rest G25. Quelle: *Interkommunaler Energienutzungsplan und kommunale Wärmeplanung für 17 Kommunen der LAG Begegnungsland Lech-Wertach und der ILE „Zwischen Lech und Wertach“*, bifa Umweltinstitut, 27.03.2025, Kapitel 15 Schwabmünchen, https://schwabmuenchen.de/wp-content/uploads/2025/06/550629_bifa_iENP_KWP_LechWertach_Gem-einden_Gemeindeteil-Schwabmuenchen.pdf
  - Vergleichswert für `/ueber`: Laut Energienutzungsplan liegt das bilanzielle Verhältnis erneuerbarer Stromerzeugung (alle Quellen, nicht nur PV) zum Verbrauch bei 44 %
  - Quelle, Datenstand und Annahmen auf `/ueber` und in `GET /api/meta` ausgewiesen; Werte aktualisieren, sobald neuere Zahlen veröffentlicht werden
  - Hero-Zeile „Schwabmünchen deckt gerade X % seines Strombedarfs selbst“ und Quote für den Tag; im UI klar als Schätzung gekennzeichnet
- [x] **„Beste Zeit für Strom“ heute und morgen:** PV-Prognose (Open-Meteo, 2 Tage) mit dem Day-Ahead-Börsenpreis und dem CO₂-Anteil im deutschen Netz kombinieren (Energy-Charts-API des Fraunhofer ISE, Lizenz geprüft am 18.12.2026, siehe unten). Ergebnis: empfohlene Zeitfenster („Morgen 11–15 Uhr: E-Auto laden, Waschmaschine“). Neuer Cron-Schritt einmal täglich nach Veröffentlichung der Day-Ahead-Preise, neuer Endpoint `GET /api/best-times`. Umgesetzt am 18.12.2026, Entwurf: `docs/superpowers/specs/2026-12-18-best-times-design.md`.
  - **Preise:** `/v2/price?bzn=DE-LU`. Das `license`-Feld der Antwort lautet für DE-LU „CC BY 4.0 from Bundesnetzagentur | SMARD.de“. Nutzung und Anzeige sind damit erlaubt, mit Namensnennung von Bundesnetzagentur | SMARD.de. Achtung: Andere Gebotszonen sind laut API nur für private und interne Nutzung freigegeben. Deshalb beim Import das `license`-Feld mitspeichern und abbrechen, wenn es nicht mehr CC BY 4.0 lautet.
  - **„Grün“ statt CO₂:** Die API hat keinen CO₂-Endpoint. Stattdessen den Erneuerbaren-Anteil nutzen: `/v2/ren_share_forecast` (Prognose Anteil an der Last) bzw. `/v2/signal` (Stromampel). Lizenz CC BY 4.0, Namensnennung „energy-charts.info“ (bzw. „Energy-Charts / Fraunhofer ISE“).
  - **Nicht verwenden:** die Chart-JSON-Dateien von energy-charts.info (nur nicht-kommerziell und journalistisch freigegeben) und die EPEX-SPOT/EEX-Daten der Website (dürfen nicht weiterverbreitet werden). Nur die API mit CC-BY-Antworten nutzen.
  - **Rate-Limits:** etwa 2 Anfragen pro Minute (`price` 2/min, `signal` 20/min), bei HTTP 429 den `Retry-After`-Header beachten. Ein Abruf pro Tag mit Cache in der DB reicht, niemals aus dem Frontend direkt abfragen.
  - **Footer und `/ueber`:** „Börsenstrompreise: Bundesnetzagentur | SMARD.de (CC BY 4.0) via Energy-Charts. Erneuerbaren-Anteil: Energy-Charts / Fraunhofer ISE (CC BY 4.0)“
  - Fallback für die Preise: direkt von SMARD.de, das als Ursprungsquelle ebenfalls die Lizenz CC BY 4.0 hat
- [x] **Strom und Markt:** lokale PV-Schätzung mit den Energy-Charts-Daten verbinden (Abruf per Cron, Cache in der DB, `license`-Feld jeder Antwort prüfen und mitspeichern)
  - **Marktwert des Sonnenstroms:** geschätzte Erzeugung je Viertelstunde × Day-Ahead-Preis (DE-LU) → „Der Sonnenstrom aus Schwabmünchen war heute rund X € wert“; dazu Monats- und Jahreskurve. Klar als Schätzung kennzeichnen (umgesetzt am 19.12.2026, Entwurf: `docs/superpowers/specs/2026-12-19-market-value-design.md`)
  - **Negative Strompreise:** Stunden mit negativem Preis pro Tag und die in dieser Zeit geschätzt eingespeiste Energie („Heute 4 Stunden negative Preise, Schwabmünchen hat dabei 6,2 MWh eingespeist“). Kurzer Erklärtext zu Mittagsspitze, Speichern und flexiblen Verbrauchern (umgesetzt am 19.12.2026, Wortwahl „erzeugt“ statt „eingespeist“, da der Eigenverbrauch unbekannt ist)
  - **Stromampel:** grün/gelb/rot je Viertelstunde aus `/signal` (Postleitzahl 86830, mit regionalem Netzengpass), in „Beste Zeit für Strom“ für heute. Für morgen liefert die API keine Ampel (geprüft am 18. und 19.12.2026), Entscheidung des Betreibers: nur heute; kein eigener Endpoint (umgesetzt am 19.12.2026, Entwurf: `docs/superpowers/specs/2026-12-19-traffic-light-design.md`)
  - Neue Endpoints z. B. `GET /api/market?date=` und `GET /api/signal`; Quellenangaben im Footer ergänzen

### Phase 7 – Mitmachen, Spielen, Kontext
- [x] **Eigene Seite für Ladesäulen:** `/ladesaeulen` mit Kennzahlen, Karte und Liste; auf der Startseite keine Ladesäulen-Karte mehr, nur Navigation und das Hinweisband „grün laden“ verlinken dorthin (umgesetzt am 19.12.2026). Live-Belegung über die Mobilithek erst nach einer Prüfung mit eigenem Konto, welche Betreiber im Umkreis dynamische Daten liefern
- [x] **„Neu diese Woche“-Ticker:** aus dem Vergleich der wöchentlichen MaStR-Importe, nur aggregiert („12 neue Anlagen mit zusammen 84 kWp, davon 5 Balkonkraftwerke“). Dafür beim Import neue und stillgelegte Einheiten je Lauf festhalten (z. B. `ImportRun` um Zugänge/Abgänge erweitern). Keine Einzelanlagen nennen (umgesetzt am 19.12.2026, Entwurf: `docs/superpowers/specs/2026-12-19-new-this-week-design.md`)
- [x] **„Meine Anlage fehlt?“:** Erklärseite, wie man eine PV-Anlage oder ein Balkonkraftwerk im Marktstammdatenregister registriert, mit Link zum MaStR; Hinweis, dass die Seite wöchentlich aktualisiert wird (umgesetzt am 19.12.2026, Entwurf: `docs/superpowers/specs/2026-12-19-phase-7-design.md`)
- [x] **Szenario-Regler:** „Was wäre, wenn jedes zweite Dach PV hätte?“ bzw. „… wenn jede Anlage einen Speicher hätte?“ Regler für zusätzliche kWp und Speicherkapazität, die Eigenversorgungsquote rechnet live mit. Berechnung im Frontend auf Basis der Tages- bzw. Jahreskurven aus der API; Annahmen (Speicherwirkungsgrad, Lade-/Entladestrategie) offen dokumentieren. Klar als Gedankenspiel kennzeichnen (umgesetzt am 19.12.2026, Entwurf: `docs/superpowers/specs/2026-12-19-phase-7-design.md`)
  - [x] **Windräder im Gedankenspiel:** dritter Regler mit 0 bis 5 gedachten Windrädern (5,5 MW, 160 m Nabenhöhe), Wind als Stundenreihe im Referenzjahr (Open-Meteo-Archiv, `wind_speed_100m`), Hinweis „In Schwabmünchen steht kein Windrad“ (umgesetzt am 20.12.2026, Entwurf: `docs/superpowers/specs/2026-12-20-scenario-wind-design.md`)
  - [x] Referenzjahr 2025 mit Wind neu gebaut (20.12.2026): 1.292 Volllaststunden. Entscheidung des Betreibers: Parameter bleiben, `/methodik` nennt die Zahl und ordnet sie ein (siehe `docs/DECISIONS.md`)
  - [ ] Schritt des Betreibers: die Angabe „rund 2.000 Volllaststunden“ im Energie-Atlas Bayern gegenlesen (Text in `app.scenario.wind.note`); bei Gelegenheit den Standortwert im Bayerischen Windatlas (160 m) nachschlagen
- [x] **Umrechnungen mit trockenem Humor:** rotierender Satz unter der Live-Zahl („Das reicht gerade für 1.240 Haushalte, 86 E-Auto-Ladungen oder 2,3 Millionen Tassen Kaffee“). Umrechnungsfaktoren mit Quelle in der Config, Texte als Templates mit Tests; `prefers-reduced-motion` beachten (dann kein automatisches Wechseln) (umgesetzt am 19.12.2026, Entwurf: `docs/superpowers/specs/2026-12-19-phase-7-design.md`)
- [x] **Was macht die Stadt selbst?:** Anlagen, die im MaStR die Stadt Schwabmünchen (bzw. ihre Eigenbetriebe) als Betreiber haben, etwa auf Schulen, Kläranlage oder Bauhof. Nur Betreiber, die keine natürlichen Personen sind. Leistung, Baujahr, geschätzter Ertrag; rein sachlich, ohne Wertung oder Vergleich mit anderen Kommunen (umgesetzt am 19.12.2026, Entwurf: `docs/superpowers/specs/2026-12-19-phase-7-design.md`)
- [x] **E-Auto-Anteil im Zeitverlauf:** „8,2 % der Pkw in Schwabmünchen fahren elektrisch, Anfang 2023 waren es 3,7 %.“ Kurve neben der Ausbaukurve der Ladesäulen, dazu Vergleich mit Nachbarkommunen (z. B. Bobingen, Königsbrunn, Stadt Augsburg) (umgesetzt am 19.12.2026, Entwurf: `docs/superpowers/specs/2026-12-19-phase-7-design.md`)
  - Quelle: KBA-Statistikportal „Personenkraftwagen mit Elektroantrieb“, Datensatz „FZ Pkw mit Elektroantrieb Gemeinde“ (ArcGIS Feature Service, ohne Schlüssel abfragbar): `https://services-eu1.arcgis.com/U09msXRZoxesNntH/arcgis/rest/services/FZ%20Pkw%20mit%20Elektroantrieb%20Gemeinde/FeatureServer/0/query?where=AGS%3D%2709772200%27&outFields=AGS,Gemeinde,Berichtszeitpunkt,Pkw_Elektro_Anteil,ZS_Pkw_Elektro_Anteil&orderByFields=Berichtszeitpunkt&returnGeometry=false&f=json`
  - Felder: `AGS` (Schwabmünchen `09772200`), `Gemeinde`, `Berichtszeitpunkt` (Format `JJJJ.MM`, vierteljährlich seit `2023.01`), `Pkw_Elektro_Anteil` (Prozent), `ZS_*` = Zeichensetzung des KBA. Werte mit gesetztem `ZS_`-Feld (z. B. „.“) gelten als nicht veröffentlicht und werden nicht angezeigt
  - Einschränkungen (auf `/ueber` erklären): Auf Gemeindeebene gibt es nur den Anteil, keine absoluten Zahlen (`Pkw_insgesamt`, `Pkw_Elektro` sind durchgehend „.“). „Elektro“ umfasst BEV, Plug-in-Hybride und Brennstoffzelle, ein reiner BEV-Anteil fehlt. Gezählt wird nach Zulassungsort, Firmenflotten können kleine Gemeinden verzerren
  - Import: vierteljährlich per Cron (Stand im Portal: 01.10.2026), Ergebnis in der DB cachen; Vergleichsgemeinden per AGS in der Config. AGS der Nachbarn beim Einrichten über das Feld `Gemeinde` nachschlagen
  - Lizenz: Datenlizenz Deutschland – Namensnennung 2.0. Quellenvermerk: „Datenquelle: Kraftfahrt-Bundesamt, Pkw mit Elektroantrieb (Gemeinden), Abrufdatum; Datenlizenz by-2-0; eigene Darstellung“, „Datenlizenz by-2-0“ verlinkt auf https://www.govdata.de/dl-de/by-2-0
  - Kein „E-Autos pro Ladepunkt“, solange keine belastbare absolute Pkw-Zahl für die Gemeinde vorliegt
- [x] Schritte des Betreibers zu Phase 7:
  - Erledigt am 19.12.2026: Betreiber ermittelt (nur Stadt Schwabmünchen, `ABR979556554483`, 4 Anlagen), Referenzjahr 2025 eingecheckt, E-Auto-Anteil abgerufen und alle vier AGS geprüft (Königsbrunn `09772163`)
  - all-inkl-Cronjob für `/api/internal/cron/ev-share` angelegt (19.12.2026, monatlich am 5. um 4:37 Uhr)

### Phase 8 – Rahmen, Alltag, Offenheit
- [x] **Kalender-Abo für grüne Stunden:** iCal-Feed (`GET /api/best-times.ics`) mit den Zeitfenstern aus „Beste Zeit für Strom“ für heute und morgen. Ohne Konto, ohne personenbezogene Daten, `Cache-Control` passend zum täglichen Cron. Anleitung zum Abonnieren (iPhone, Android, Outlook) auf der Seite (umgesetzt am 19.12.2026, Entwurf: `docs/superpowers/specs/2026-12-19-phase-8-design.md`)
- [x] **Rekorde-Seite:** sonnigster Tag, höchste geschätzte Leistung, längste „grüne“ Phase, erster Tag über X MWh, Monats- und Jahresbestwerte. Aus den gespeicherten Schätzungen berechnet; Rekorde nach einer Satelliten-Nachkorrektur neu bewerten (umgesetzt am 19.12.2026, Entwurf: `docs/superpowers/specs/2026-12-19-phase-8-design.md`)
- [x] **Vermiedenes CO₂:** geschätzte PV-Erzeugung × Emissionsfaktor des deutschen Strommixes („Heute rund 7 t CO₂ vermieden“). Faktor mit Quelle und Jahr in der Config (z. B. Umweltbundesamt, CO₂-Emissionsfaktor Strommix; Lizenz/Zitierweise prüfen). Klar als Schätzung kennzeichnen, Methodik auf `/ueber` (umgesetzt am 19.12.2026, Entwurf: `docs/superpowers/specs/2026-12-19-phase-8-design.md`)
- [x] **Datendownloads:** aggregierte Zeitreihen (Tageserträge, Zubau pro Jahr, Ortsteile, E-Auto-Anteil) als CSV unter `/daten`. Pro Datei die Quellen und Lizenzen der Ursprungsdaten (MaStR, Open-Meteo CC BY 4.0, KBA dl-de/by-2-0, Energy-Charts/SMARD CC BY 4.0) und eine Lizenz für die eigenen Schätzungen (z. B. CC BY 4.0) angeben. Keine Einzelanlagen (umgesetzt am 19.12.2026 mit Nutzungsbereichen statt Ortsteilen, weil das MaStR keine Ortsteile kennt; Entwurf: `docs/superpowers/specs/2026-12-19-phase-8-design.md`)
- [x] **Leichte Sprache:** eigene Seite, die das Dashboard in Leichter Sprache erklärt (kurze Sätze, ein Gedanke pro Satz, Bilder bzw. Icons). Nach Möglichkeit von einer Prüfgruppe gegenlesen lassen (umgesetzt am 19.12.2026, Entwurf: `docs/superpowers/specs/2026-12-19-phase-8-design.md`) – am 19.12.2026 auf Wunsch des Betreibers wieder entfernt
- [x] **Öffentliche Statusseite:** `/status` mit letztem Lauf, Ergebnis und Alter der Daten je Import bzw. Cron (MaStR, Ladesäulen, Einstrahlung, Preise, KBA). Ampel pro Quelle; Schwellwerte in der Config. Keine internen Details wie Tokens, Pfade oder Stacktraces (umgesetzt am 19.12.2026, Entwurf: `docs/superpowers/specs/2026-12-19-phase-8-design.md`)
- [x] Schritte des Betreibers zu Phase 8:
  - CO₂-Faktor und Jahr aus der aktuellen UBA-Veröffentlichung in `app.co2.*` eintragen (Lizenz bzw. Zitierweise prüfen); bis dahin bleibt alles CO₂-Bezogene ausgeblendet (erledigt am 19.12.2026: 344 g/kWh, 2025, Hochrechnung aus UBA Climate Change 16/2026)
  - Nach dem Deploy `daily_generation` einmalig füllen: `POST /api/internal/daily/rebuild?from=JJJJ-MM-TT&to=JJJJ-MM-TT` mit dem Import-Token als Bearer, je Aufruf höchstens 62 Tage, ab der ältesten Schätzung (erledigt am 19.12.2026)
  - Leichte Sprache von einer Prüfgruppe gegenlesen lassen (erledigt am 19.12.2026)
  - Desktop-Navigation mit fünf Einträgen und den Seitenkopf mit „Leichte Sprache“ bei 320 px prüfen (erledigt am 19.12.2026)

### Phase 9 – Winter: Wasserkraft und Wärmepumpen
- [x] **Wasserkraft:** installierte Leistung und erwarteter Jahresertrag der Wasserkraftanlagen im Stadtgebiet, ohne aktuellen Wert (Stand 20.12.2026; Entscheidungen und Vorgeschichte in `docs/DECISIONS.md`, Abschnitte „Wasserkraft …“)
  - Anlagen: aus dem MaStR (Energieträger Wasser, AGS `09772200`), gerechnet wird mit der Nettoleistung aller Einheiten in Betrieb: 6 Einheiten, zusammen 2.760 kW. Der Energienutzungsplan (Tabelle 29, Stand 2022) nennt 8 Anlagen, 5.170 kW, 21.361 MWh/a; die Abweichung steht auf `/methodik`
  - Jahresertrag = Leistung × 4.132 Volllaststunden (`app.hydro.full_load_hours`, 21.361 MWh/a ÷ 5.170 kW aus dem Energienutzungsplan), dazu der Anteil am Jahresstromverbrauch der Stadt. Auf `/methodik` erklärt
  - Kein aktueller Wert und keine Abflussdaten: Die Seiten des HND (hnd.bayern.de) sind nur zum privaten Gebrauch frei, der GKD (gkd.bayern.de) gibt Daten nur über ein Formular mit Zustimmung heraus und sperrt die Download-Pfade in der `robots.txt`. Die am 20.12.2026 gebaute Live-Schätzung aus Abflusspegeln (Abruf, Modell, Kalibrierung, Tabelle `river_flow`) ist deshalb am selben Tag wieder entfernt worden; sie steht in der Git-Historie bis Commit `3dc9530`
  - Darstellung: Kachel „Wasserkraft“ auf der Startseite, installierte Leistung im Strommix der Stadt, `GET /api/hydro`. Keine Linie in der Tageskurve, kein Eintrag auf `/status`, keine Quellenangabe für Pegeldaten. Keine Betreibernamen natürlicher Personen
- [x] Schritte des Betreibers zur Wasserkraft:
  - Nach dem Deploy prüfen: Die Kachel heißt „Wasserkraft“ und zeigt Leistung und Jahresertrag, `/status` hat keinen Eintrag „Abfluss“, der Footer nennt keine Pegeldaten, die Tabelle `river_flow` gibt es nicht mehr (Migrationen `Version20261220500000` und `Version20261220600000`) (erledigt am 20.12.2026)
  - Die Dateien in `var/hydro/` und `var/hydro-probe/` (lokal, nicht im Repository) löschen; sie werden nicht mehr gebraucht (erledigt am 20.12.2026)
  - Optional: beim Bayerischen Landesamt für Umwelt eine Einwilligung für den automatischen Abruf der Abflusswerte anfragen. Erst damit käme eine Live-Schätzung wieder in Frage
- [x] Wasserkraft in Rückblick, Gedankenspiel und CO₂ mit dem Jahresertrag aufnehmen (umgesetzt am 20.12.2026 als gleichmäßiges Band, Entwurf: `docs/superpowers/specs/2026-12-20-hydro-solar-share-forecast-comparison-design.md`; Live-Werte, Eigenversorgungsquote, Rekorde, „Beste Zeit“, Widget, Kiosk und `/api/now` bleiben ohne Wasserkraft, solange es keinen aktuellen Wert gibt)
- [x] **Wärmepumpen-Wetter:** „Heute arbeiten Wärmepumpen mit rund 3,4 kWh Wärme pro kWh Strom“ (umgesetzt am 19.12.2026, Entwurf: `docs/superpowers/specs/2026-12-19-review-balcony-heat-pump-design.md`)
  - Außentemperatur aus Open-Meteo (bereits angebunden), stündlich und Prognose für morgen
  - Modell: COP-Schätzung für Luft-Wasser-Wärmepumpen über den Carnot-Ansatz (COP ≈ η × T_Vorlauf / (T_Vorlauf − T_Außen), Temperaturen in Kelvin, Gütegrad η ≈ 0,45) oder über eine typische Herstellerkurve, getrennt für Fußbodenheizung (Vorlauf 35 °C) und Heizkörper (Vorlauf 55 °C). Parameter in der Config, Methodik auf `/ueber`, klar als Richtwert kennzeichnen
  - Zusatz: Heizgradtage des Tages und des Monats, Vergleich zum Vorjahr
  - ~~Saisonale Startseite~~: entfällt (Entscheidung des Betreibers am 19.12.2026), das Wärmepumpen-Wetter steht das ganze Jahr am Ende der Startseite
- [x] **Jahresrückblick:** `/rueckblick` mit Jahressumme, Monaten, Zubau, CO₂ und E-Auto-Anteil, aus den Referenzjahr-Dateien (umgesetzt am 19.12.2026, gleicher Entwurf; der Wochenrückblick aus den Ideen entfällt vorerst)
- [x] **Balkonkraftwerke:** eigene Karte auf der Startseite mit Anzahl, Leistung und Zubau je Jahr (umgesetzt am 19.12.2026, gleicher Entwurf)
- [x] Schritte des Betreibers:
  - Nichts mehr von Hand im Januar: Ab dem 8. Januar baut der Server die Referenzdatei des Vorjahres selbst (`var/review/`, im Cron der Einstrahlung, sichtbar auf `/status`). Wer möchte, kann weiterhin eine Datei mit `app:scenario:build-reference` einchecken; die hat Vorrang
  - Nach dem Deploy auf `/status` prüfen, dass „Temperatur (Open-Meteo)“ grün ist (der erste Lauf holt das Archiv ab 1.1.2025) (erledigt am 20.12.2026)

### Phase 10 – Ladesäulen live (AFIR / Mobilithek)
Grundlage: Art. 20 AFIR (VO (EU) 2023/1804). Betreiber öffentlich zugänglicher Ladepunkte müssen seit 14.04.2025 statische und dynamische Daten kostenfrei und diskriminierungsfrei über den nationalen Zugangspunkt bereitstellen, in Deutschland die Mobilithek; seit 14.04.2026 im Format DATEX II (deutsches AFIR-Recharging-Profil). Dynamische Daten (Status frei/belegt/außer Betrieb, Ad-hoc-Preis) sind innerhalb einer Minute zu aktualisieren, statische innerhalb von 24 Stunden.

- [x] **Schritt 1 – Abgleich der Betreiber (vor jeder Implementierung, macht Thorsten mit seinem Mobilithek-Account):** Für jeden Betreiber in `/api/charging-stations` (Stand 19.12.2026: 12 Betreiber, 35 Stationen, 54 Ladepunkte; u. a. LEW Natur, Georg Jos. Kaes, Präg, EWE Go, KreuterMedeleSchäfer, Autohäuser, EDEKA) in der Mobilithek nach „AFIR recharging“ suchen: Gibt es ein `AFIR-recharging-stat-…` und `AFIR-recharging-dyn-…` Angebot, direkt oder über einen Bündler (z. B. MobiData BW, MOBIDROM, Backend-Anbieter)? Ergebnis als Tabelle in `docs/DECISIONS.md` (Betreiber, Angebot, Bündler, Abo beantragt/freigegeben). Ladepunkte ohne Angebot bleiben ohne Live-Status (erledigt am 20.12.2026: 6 von 12 Betreibern, 38 von 54 Ladepunkten, 8 von 10 Schnellladepunkten über fünf Angebote; Tabelle in `docs/DECISIONS.md`, Abschnitt „Ladesäulen live: Abgleich der Betreiber mit der Mobilithek“)
- [x] **Schritt 2 – Quelle:** statt eigener Mobilithek-Abos die offene Ladesäulen-Datenbank OCPDB von MobiData BW (`https://api.mobidata-bw.de/ocpdb`), ohne Konto, Zertifikat und Abos (entschieden am 20.12.2026, Begründung in `docs/DECISIONS.md`, Abschnitt „Ladesäulen live: MobiData BW statt eigener Mobilithek-Abos“). Live-Status in PLZ 86830: 21 Ladepunkte aus `datex2_ecomovement` (reev, TotalEnergies, eCarUp, BayWa; CC BY 4.0, Eco-Movement) und `datex2_ewe` (EWE Go; CC0). LEW Natur, Kaes, Haas, Bunz und Präg liefert die OCPDB nur statisch
- [x] **Schritt 3 – Import:** Abruf der OCPDB, gefiltert auf Schwabmünchen (`postal_code=86830` bzw. Umkreis um die Stadt), per all-inkl-Cron alle 10 Minuten. Abgerufen wird `/ocpdb/api/public/v1/locations` (seit 21.12.2026; in OCPI 3.0 hängen die Ladepunkte unter `charging_pool`, siehe `docs/DECISIONS.md`). MobiData BW empfiehlt für Anwendungen die OCPI-3.0-Endpunkte (`/ocpdb/api/ocpi/3.0/evses`) und verweist auf eigene „Abfragestrategien“; OCPI 3.0 geht ohne Token und filtert nach Umkreis (`lat`, `lon`, `radius` in Metern) und `postal_code` (geprüft am 21.12.2026: ohne Filter 110.707 Standorte, `postal_code=86830` 25, Umkreis 5 km 33). Gefiltert wird mit Stadtmitte und `app.charging.radius_km` wie beim Ladesäulenregister. Antwort mit `items`, `total_count` und `next_path` im Body, keine Paging-Header. Nur Quellen mit Live-Status übernehmen (nicht `bnetza_api`); Zuordnung zu den Ladepunkten aus dem Ladesäulenregister über Koordinaten bzw. EVSE-ID, Fälle ohne Treffer loggen. Ladepunkte, die im Register fehlen (eCarUp, BayWa), als eigene Standorte zeigen. `last_updated` ist der Zeitpunkt der letzten Statusänderung, nicht des letzten Abrufs. Betreiber, die natürliche Personen sind, ohne Namen zeigen. Externe Abrufe in Tests mocken (umgesetzt am 21.12.2026, Entwurf: `docs/superpowers/specs/2026-12-21-charging-live-status-design.md`)
- [x] **Schritt 4 – Anzeige:** auf `/ladesaeulen` Status je Ladepunkt (frei/belegt/außer Betrieb/unbekannt) mit „Stand vor X Minuten“ (aus unserem Abruf) und „frei seit …“ (aus `last_updated`), Filter „jetzt frei“, Ladepunkte ohne Live-Daten klar als „kein Live-Status“ kennzeichnen (umgesetzt am 21.12.2026, Entwurf: `docs/superpowers/specs/2026-12-21-charging-live-status-design.md`)
- [x] **Schritt 5 – Auswertungen:** aus der Statushistorie Auslastung je Station und Tageszeit („Schnelllader im Schnitt zu X % belegt“) und Verfügbarkeit („an X % der Zeit betriebsbereit“). Nur aggregiert, keine Rückschlüsse auf einzelne Ladevorgänge veröffentlichen. Speicherdauer der Rohdaten begrenzen (z. B. 90 Tage), danach nur Aggregate (umgesetzt am 21.12.2026: Stundenwerte je Standort in `charging_usage_hour`, `GET /api/charging-usage`, Karte „Auslastung“ auf `/ladesaeulen`; veröffentlicht erst ab 14 Tagen Daten, Fenster 90 Tage bis gestern, nie für Standorte, die es nur in den Live-Daten gibt. Entwurf: `docs/superpowers/specs/2026-12-21-charging-usage-design.md`)
- [x] Quellenvermerk im Footer, in `/api/meta` und auf `/methodik`: „Ladesäulen-Status: MobiData BW (OCPDB), Datenlizenz Deutschland – Namensnennung 2.0; Eco-Movement, CC BY 4.0; EWE, CC0“. Genauen Wortlaut des Quellenvermerks auf `https://www.mobidata-bw.de/dataset/e-ladesaulen` nachsehen (umgesetzt am 21.12.2026, Entwurf: `docs/superpowers/specs/2026-12-21-charging-live-status-design.md`)
- [x] **Ad-hoc-Preis je Ladepunkt:** prüfen, ob `/ocpdb/api/ocpi/3.0/tariffs` bzw. `/tariff-associations` für die Ladepunkte in Schwabmünchen Preise liefert; wenn ja, Preisbestandteile wie geliefert mit Quelle und Zeitpunkt in den Details zeigen (aus Schritt 4 ausgelagert am 21.12.2026; geprüft und umgesetzt am 21.12.2026: 22 von 31 Live-Ladepunkten haben einen Ad-hoc-Tarif, 16 davon mit einem Stand aus den letzten zwölf Monaten. Abruf einmal in der Woche in GitHub Actions (`import-ladetarife.yml`), weil die OCPDB bei schnellen Abrufen mit HTTP 429 drosselt; Anzeige brutto mit Netto und Steuersatz, Zeitgebühren nur als Hinweis, Tarife älter als zwölf Monate gar nicht. Entwurf: `docs/superpowers/specs/2026-12-21-charging-usage-design.md`, Abschnitt 8)
- [x] Kleinere Punkte aus dem Review vom 21.12.2026 (nicht kritisch; alle umgesetzt am 21.12.2026, Entwurf: `docs/superpowers/specs/2026-12-21-charging-usage-design.md`, Abschnitt 6):
  - Historie: Taucht ein Ladepunkt nach mehr als 24 Stunden wieder auf, kann die neue Zeile (`changed_at` = letzte Statusänderung) vor der Zeile „unbekannt“ liegen; für Schritt 5 dann `changed_at` = Abrufzeit nehmen (die gemeldete Zeit gilt nur noch, wenn sie nach dem letzten Abruf und nicht in der Zukunft liegt)
  - Kommt dieselbe EVSE-ID in einer Antwort zweimal mit unterschiedlichem Status vor, entstehen zwei Historienzeilen; vorher nach EVSE-ID entdoppeln (der jüngste Status gewinnt)
  - Datenbankfehler in `ChargingLiveUpdater::store()`/`cleanUp()` werden nicht abgefangen (HTTP 500, kein `ImportRun`); `timeout` begrenzt nur die Wartezeit je Antwort, nicht die Gesamtdauer (`max_duration` setzen) (Datenbankfehler enden jetzt in einem fehlgeschlagenen `ImportRun`; `max_duration` 45 Sekunden)
  - „Live-Status für X von Y Ladepunkten“ kann X > Y zeigen, wenn eine Wallbox im 50-m-Umkreis einem Register-Standort zugeordnet wird (gezählt wird je Standort die größere der beiden Zahlen; die Zuordnung selbst bleibt, sonst zerfiele Präg in zwei Standorte)
  - `<ul>`/`<p>` im Listen-Button (Muster bestand schon) und leere Adresszeile, wenn die Adresse aus der OCPDB mit einer Ziffer beginnt (der Button enthält nur noch Leistung und Betreiber und deckt die Zeile per Überlagerung ab; Hausnummern werden vorn und hinten entfernt, ohne Straße steht „ohne Straßenangabe“)
- [x] Schritte des Betreibers zu Phase 10 (erledigt am 21.12.2026):
  - Bei all-inkl einen Cronjob anlegen: `https://singoldstrom.de/api/internal/cron/charging?token=<CRON_TOKEN>`, alle 10 Minuten (siehe `docs/DEPLOYMENT.md`)
  - Nach dem Deploy läuft die Migration `Version20261221100000` (`charge_point_live`, `charge_point_status_change`); sie ließ sich in der Sandbox nicht gegen MariaDB ausführen, nur mit dem von Doctrine erzeugten SQL vergleichen
  - Auf `/status` prüfen, dass „Ladesäulen-Status (MobiData BW)“ grün ist
  - Auf `/ladesaeulen` die Zuordnung prüfen: reev bei KreuterMedeleSchäfer (2 schnelle Punkte am Schnellladestandort, je 2 an den beiden Normalstandorten), TotalEnergies bei Müller & Klöck, EWE bei EWE Go, chargecloud bei Präg; eCarUp, BayWa und Würth als eigene Marker
  - Im Log die Ladepunkte ohne Register-Standort ansehen („Live charge point without register station“)
  - Den Quellenvermerk gegen `https://www.mobidata-bw.de/dataset/e-ladesaulen` lesen
- [ ] Schritte des Betreibers zu Schritt 5 und zum Ad-hoc-Preis:
  - Nach dem Deploy läuft die Migration `Version20261221200000` (`charging_usage_hour`, `charge_point_tariff`); sie ließ sich in der Sandbox nicht gegen MariaDB ausführen, nur mit dem von Doctrine erzeugten SQL vergleichen (erledigt am 21.12.2026: lief auf dem Server durch)
  - Den Workflow `import-ladetarife` einmal von Hand starten (GitHub Actions, „Run workflow“); danach läuft er sonntags um 03:30 UTC (erledigt am 21.12.2026)
  - Auf `/status` prüfen, dass „Ladetarife (MobiData BW)“ grün ist (erledigt am 21.12.2026: Tarife sind da)
  - Auf `/ladesaeulen` die Preise in den Details ansehen (BayWa, Würth, TotalEnergies, Präg; reev fehlt, weil der Tarif vom 13.01.2025 älter als zwölf Monate ist) und die Liste einmal mit der Tastatur bedienen (21.12.2026: TotalEnergies zeigt „Ad-hoc: 0,79 €/kWh (0,66 € netto + 19 % MwSt.)“, die Steuer wird also einmal aufgeschlagen; die Tastaturbedienung funktioniert; der Vergleich mit dem Preis an der Säule steht noch aus)
  - Die Karte „Auslastung“ erscheint erst, wenn 14 volle Tage Statushistorie vorliegen (etwa ab 04.01.2027); bis dahin steht dort ein Hinweis
- [x] **Summen in der API (29.12.2026):** `/api/charging-stations` liefert `totals` (Ladepunkte gesamt, frei, belegt, außer Betrieb, unbekannt, ohne Live-Status), einmal auf dem Server gezählt; die Seite `/ladesaeulen` und SingoldLive lesen die Zahlen von dort. Zählregel in `docs/DECISIONS.md`, Abschnitt „Ladesäulen: Summen der Ladepunkte in der API“
- [ ] Optional, später: LEW Natur (vaylens), Kaes (Virta), Haas und Bunz (Volkswagen Group Charging) über eigene Mobilithek-Abos mit Maschinenzertifikat. Nur wenn MobiData BW diese Angebote bis dahin nicht selbst einbindet; vorher `/ocpdb/api/public/v1/sources` erneut ansehen

### Phase 11 – Anlagenkarte
- [x] **Karte der großen Anlagen und Speicher** (eigene Seite `/karte` oder Ebene auf der bestehenden Karte) – umgesetzt am 19.12.2026 als eigene Seite `/karte` mit `GET /api/plants`; Datenlage und Entscheidungen in `docs/DECISIONS.md` (Aggregat für das ganze Stadtgebiet statt je Ortsteil, weil das MaStR keine Ortsteile kennt; nur Einheiten in Betrieb; nur Personenart „Organisation“ ohne Personenbezug; Ausschlussliste `app.plants.excluded_operator_names` für Firmennamen mit Personennamen)
  - Datengrundlage: MaStR-Export; Koordinaten (`Breitengrad`/`Laengengrad`) beim Import mitnehmen. Laut MaStRV sind Straße, Hausnummer und Geokoordinaten nur bei Einheiten ≤ 30 kW vertraulich (Anlage MaStRV, V*1), Betreiberdaten natürlicher Personen werden nie veröffentlicht (§ 15 MaStRV)
  - **Eigene, strengere Anzeigeregel (verbindlich):** einzeln gezeigt werden nur
    - Anlagen von Betreibern, die keine natürlichen Personen sind (Unternehmen, Stadt und Eigenbetriebe, Genossenschaften, Vereine),
    - alle PV-Freiflächenanlagen, Wasserkraftanlagen und Batteriespeicher mit öffentlichen Koordinaten.
    - Private Anlagen über 30 kW werden trotz öffentlicher Koordinaten **nicht** einzeln gezeigt, sondern nur aggregiert je Ortsteil. Die Regel steht in der Config und wird mit Tests abgesichert (u. a. Testfall: private 35-kW-Anlage erscheint nicht als Punkt)
  - Ebenen zum Ein- und Ausschalten: PV-Dach (Gewerbe/Kommune), PV-Freifläche, Wasserkraft, Batteriespeicher, Ladesäulen, seit Phase 12 auch Biogas und Biomasse, Blockheizkraftwerke und Windkraft (nur Organisationen); Farben nach `docs/DESIGN.md`, Kreisgröße nach Leistung (kW) bzw. Kapazität (kWh)
  - Popup: Typ, Leistung, Inbetriebnahme, bei Speichern nutzbare Kapazität und Leistung, Betreibername nur bei nicht natürlichen Personen, MaStR-Nummer (ohne Link, siehe `docs/DECISIONS.md`)
  - Hinweis unter der Karte: „Kleinere und private Anlagen werden aus Datenschutzgründen nur zusammengefasst je Ortsteil gezeigt.“
  - Verknüpfung: „Was macht die Stadt selbst?“ (Phase 7) und Wasserkraft (Phase 9) nutzen dieselbe Ebene bzw. denselben Datenbestand
  - Kartenkacheln wie bei den Ladesäulen datenschutzkonform einbinden; Quellenvermerk MaStR im Footer der Karte
- [x] Schritte des Betreibers zu Phase 11:
  - Nach dem Deploy einmal den MaStR-Import laufen lassen (GitHub Action), damit Betreibertyp, Koordinaten der Speicher und die Wasserkraft-Einheiten in der Datenbank stehen (erledigt am 20.12.2026)
  - ~~Den Link „Im Marktstammdatenregister ansehen“ im Browser prüfen~~: entfällt, der Link führte nicht zur Einheit und wurde entfernt (20.12.2026)
  - Nach jedem neuen MaStR-Export lokal `app:plants:list` gegen die importierten Daten ansehen. Taucht ein neuer Firmenname mit Personennamen auf: die MaStR-Nummer des Betreibers (`ABR…`, aus `app:mastr:operators`) in `app.mastr.excluded_operators` eintragen, ohne den Namen. Wirkt ab dem nächsten Import (seit 01.01.2027, vorher eine Namensliste; siehe `docs/DECISIONS.md`)
  - Die vier städtischen Einheiten haben keine Koordinaten (≤ 30 kW) und erscheinen deshalb nicht auf der Karte

### Phase 12 – Stromnetz, offene API, Widget und Kiosk
Umgesetzt am 20.12.2026. Entwurf: `docs/superpowers/specs/2026-12-20-grid-mix-widget-kiosk-api-design.md`,
Entscheidungen und Datenlage in `docs/DECISIONS.md`.
- [x] **Preis-Heatmap:** Viertelstundenpreise der letzten 30 Tage als Kalender auf `/netz` (`GET /api/grid/prices`)
  - [x] Überarbeitung: feste Farbstufen auf zweiseitiger Skala (`app.grid.price_steps`), Hilfslinien, Wochenenden, „Heute“ mit „jetzt“, „Morgen“ als oberste Zeile, Kennzahlen, Tagesbalken, typischer Tag, PV-Markierung (`app.grid.price_sun_threshold`), schmal nach Stunden, Tooltip per Antippen und Tastatur
- [x] **Strommix Deutschland jetzt:** gestapelter Balken auf `/netz` (`GET /api/grid/mix`), jüngste vollständige Viertelstunde, Abruf über den Cronjob
- [x] **Netzfrequenz live:** Tacho um 50,00 Hz auf `/netz` (`GET /api/grid/frequency`), Abruf über den Server mit Cache
- [x] **Strommix der Stadt:** Biomasse-, Verbrennungs-, Wind- und Geothermie-Einheiten aus dem MaStR (`generation_unit`), Karte auf der Startseite (`GET /api/mix`), Sonne mit Live-Schätzung; Leistung je Gruppe erst ab drei Anlagen
- [x] **Anlagenkarte erweitert:** Ebenen „Biogas und Biomasse“, „Blockheizkraftwerke“, „Windkraft“, einzeln nur für Organisationen
- [x] **Offene API:** `GET /api/now`, `GET /api/openapi.json`, CORS für öffentliche `GET`-Antworten, Seite `/entwickler`
- [x] **Home-Assistant-Sensor:** YAML-Vorlage auf `/entwickler` und in `docs/home-assistant.md`
- [x] **Widget zum Einbetten:** `/widget` als iframe, Baukasten auf `/einbetten`, hell und dunkel per Parameter
- [x] **Kiosk-Modus:** `/kiosk` mit automatischem Wechsel der Ansichten (Jetzt, Tageskurve, Ausbau, Strommix, beste Zeit, Stromnetz), Dauer und Auswahl per Parameter
- [x] Link „Gedankenspiel: Was wäre mit mehr Sonne und Speicher?“ vom Dashboard entfernt
- [x] Quellen im Footer und in `/api/meta` ergänzt, `/methodik` um „Stromnetz“ und „Strommix der Stadt“ erweitert
- [x] Schritte des Betreibers zu Phase 12:
  - Nach dem Deploy den MaStR-Import einmal laufen lassen (GitHub Action), damit `generation_unit` gefüllt ist; vorher zeigt die Startseite keinen Strommix der Stadt (erledigt am 20.12.2026)
  - `/netz` öffnen und prüfen, wie alt der Frequenzwert ist („Stand“ gegen die Uhr) (erledigt am 20.12.2026: Stand 11:40:53 Uhr, höchstens rund 90 Sekunden alt)
  - `/status` prüfen: „Strommix Deutschland (Energy-Charts)“ ist grün (erledigt am 20.12.2026, damit ist auch das Zeitfenster `start`/`end` bestätigt). Der Abruf nutzt `start`/`end` (letzte sechs Stunden); das ließ sich in der Sandbox nicht gegen die echte API prüfen. Wird der Eintrag rot: `curl -s 'https://api.energy-charts.info/public_power?country=de&start=2026-12-20T02:00Z&end=2026-12-20T08:00Z'` ansehen
  - Lizenzangaben von Energy-Charts für `/public_power` und `/frequency` prüfen (erwartet: CC BY 4.0) (erledigt am 20.12.2026: geprüft, passt)
  - Widget auf einer fremden Testseite einbetten und den Kiosk auf dem Zielbildschirm ansehen (erledigt am 20.12.2026)
  - `app:plants:list` nach dem Import ansehen: neue Firmennamen mit Personennamen von der Karte ausschließen (erledigt am 20.12.2026; seit 01.01.2027 über `app.mastr.excluded_operators`)
  - Zur Einordnung: Im MaStR steht für Schwabmünchen keine Windkraftanlage; „Biogas“ ist eine Klärgas-Einheit (50 kW)
- [x] **BHKW und KWK: Energieträger entscheidet** (umgesetzt am 20.12.2026, Bestandsaufnahme und Regel in `docs/DECISIONS.md`)
  - Erneuerbar oder fossil richtet sich nach dem Energieträger aus dem MaStR, nicht nach dem Anlagentyp; Zuordnung in `app.energy.renewable_carriers` und `app.energy.fossil_carriers`, unbekannte Träger zählen nie als erneuerbar und werden bei Extraktion und Import geloggt
  - Live-Werte, Eigenversorgungsquote, vermiedenes CO₂ und Rekorde zählen nur erneuerbare Erzeugung (derzeit PV); fossile KWK geht dort nicht ein
  - Strommix und Anlagenkarte: eigene Kategorie „Kraft-Wärme-Kopplung (Erdgas)“ mit installierter Leistung und Hinweis, daneben „Kraft-Wärme-Kopplung (Biomasse, Biogas, Klärgas)“ als erneuerbar; beide ohne Live-Wert
  - „Was macht die Stadt selbst?“ zeigt die BHKW der Stadt (Freibad, Hallenbad, Kläranlage) mit Energieträger; Regel auf `/methodik#erneuerbar` und `/ueber`
- [ ] Schritte des Betreibers zu BHKW und KWK:
  - Nach dem Deploy (Migration `Version20261220400000`: `fuel`, `municipal`, `municipal_name` in `generation_unit`) den MaStR-Import einmal laufen lassen (GitHub Action); vorher fehlen Hauptbrennstoff („Klärgas“ erscheint als „Biomasse“) und die BHKW der Stadt im Abschnitt „Was macht die Stadt selbst?“ (erledigt am 21.12.2026)
  - Log des Imports ansehen: Einheiten mit unbekanntem Energieträger stehen dort als Warnung (derzeit zwei Einheiten „andere Gase“, eine davon stillgelegt)
  - Prüfen, ob die private Einheit „andere Gase“ (5,3 kW, Inbetriebnahme 2000) fossil ist; sie steht bis dahin als unbekannt in der Gruppe „Kraft-Wärme-Kopplung (Erdgas)“

### Phase 13 – Wasserkraft im Rückblick, Solaranteil, Prognose Deutschland, Vergleich pro Kopf
Umgesetzt am 20.12.2026. Entwurf: `docs/superpowers/specs/2026-12-20-hydro-solar-share-forecast-comparison-design.md`,
Entscheidungen und echte Zahlen in `docs/DECISIONS.md`, Abschnitt „Wasserkraft im Rückblick, Solaranteil, Prognose, Vergleich pro Kopf“.
- [x] **Wasserkraft** mit dem Jahresertrag in Jahresrückblick (eigene Zeile, CO₂), Gedankenspiel (gleichmäßiges Band: Jahresertrag ÷ 8.760 h, kein Regler) und CO₂ der Kachel. Live-Werte, Eigenversorgungsquote, Rekorde, „Beste Zeit“, Widget, Kiosk und `/api/now` bleiben ohne Wasserkraft
- [x] **Solaranteil im Vergleich:** Zeile in der Live-Kachel „Sonne deckt 13 % des Verbrauchs in Schwabmünchen, in Deutschland 7,3 %“, beide Werte für dieselbe Viertelstunde des gespeicherten Strommix (`grid_mix`: Solar ÷ Last), kein neuer Abruf. `GET /api/solar-share`
- [x] **Prognose Deutschland in der Tageskurve:** zwei dünne Linien (Solar, Last) von Energy-Charts `/public_power_forecast`, jede im Verhältnis zur eigenen Tagesspitze auf einer zweiten Achse in Prozent, über die Legende abschaltbar. Abruf höchstens einmal je Stunde im Cron, Tabelle `grid_forecast`, Eintrag „Prognose Deutschland“ auf `/status`, `GET /api/grid/forecast`
- [x] **Sonnenstrom pro Kopf:** Karte unter dem Ausbau mit kWp je Einwohner für Schwabmünchen, Bobingen, Königsbrunn und den Landkreis Augsburg. Der MaStR-Abzug zählt für die anderen Gebiete nur Summen (`comparison` im Export, Tabelle `comparison_capacity`), Einwohnerzahlen in `app.comparison.areas`. `GET /api/comparison`
- [ ] Schritte des Betreibers zu Phase 13:
  - Einwohnerzahlen prüfen: Die vier Werte in `config/packages/singoldstrom.yaml` (`app.comparison.areas`, Stand 31.12.2025) sind vorläufig. Gegen den Bericht A1210C 202500 des Bayerischen Landesamts für Statistik lesen (Schlüssel 772200, 772125, 772163 und die Kreissumme 772) und korrigieren
  - Nach dem Deploy laufen zwei Migrationen (`Version20261220700000` für `grid_forecast`, `Version20261220800000` für `comparison_capacity`). Danach einmal den MaStR-Import starten (GitHub Action), damit `comparison_capacity` gefüllt ist; vorher fehlt die Karte (erledigt am 21.12.2026: Import lief, `/status` und die Karte „Sonnenstrom pro Kopf“ stimmen)
  - Format der Prognose prüfen (erledigt am 21.12.2026: Format stimmt; Solar mit `current` lieferte nur `null`, jetzt `intraday`). Nach dem Deploy und dem nächsten stündlichen Abruf zeigt `/status` „Prognose Deutschland (Energy-Charts)“ grün
  - Lizenz von Energy-Charts für `/public_power_forecast` gegenlesen (für `/public_power` und `/frequency` geprüft am 20.12.2026)
  - Ansehen: Rückblick (Zeile Wasserkraft, CO₂), Gedankenspiel (Hinweis zum Band), Live-Kachel (Solaranteil, nur tagsüber), Tageskurve (zwei Linien, Legende), Karte „Sonnenstrom pro Kopf“, `/methodik#vergleich` (erledigt am 21.12.2026: passt alles)

### Phase 14 – Nachbargemeinden im Vergleich
Umgesetzt am 21.12.2026. Auswahl, Quellen und echte Zahlen in `docs/DECISIONS.md`, Abschnitt „Nachbargemeinden im Vergleich pro Kopf“.
- [x] **Lechfeld und direkte Nachbarn in „Sonnenstrom pro Kopf“:** neun weitere Gemeinden in `app.comparison.areas` (Graben, Untermeitingen, Klosterlechfeld, Kleinaitingen, Oberottmarshausen, Großaitingen, Langerringen, Hiltenfingen, Scherstetten). Kein neues Modell und keine Migration: Der MaStR-Abzug zählt schon je Schlüssel
- [x] **Karte als Rangliste:** Rang je Gemeinde, zugeklappt sechs Zeilen mit der eigenen Stadt, Schalter „Alle 12 Gemeinden zeigen“; der Landkreis steht als Bezugswert ohne Rang darunter. `GET /api/comparison` nennt dafür je Gebiet `district`
- [ ] Schritte des Betreibers zu Phase 14:
  - Die neun Zeilen erscheinen nach dem nächsten MaStR-Import (läuft wöchentlich von selbst; wer nicht warten will, startet die GitHub Action von Hand)
  - Einwohnerzahlen prüfen: Die neun neuen Werte (Stand 31.12.2025, aus citypopulation.de und gemeindeverzeichnis.de) sind vorläufig wie die vier aus Phase 13. Gegen den Bericht A1210C 202500 lesen (Schlüssel 772149, 772209, 772162, 772160, 772186, 772151, 772170, 772157, 772197) und korrigieren
  - Karte auf der Startseite ansehen: Rangliste, Aufklappen, Landkreis unter der Trennlinie, hell und dunkel, bei 320 px

### Phase 15 – Auswertungen, Auffindbarkeit und Prüfungen im Browser
Umgesetzt am 21.12.2026. Rechenwege, Grenzen und Messwerte in `docs/DECISIONS.md`, Abschnitt „Phase 15“.
- [x] **Sitemap und Vorschaubilder:** `/sitemap.xml` listet alle Seiten der Hülle außer `/widget` und `/kiosk`; `public/robots.txt` nennt sie. Jede Seite hat ein eigenes Open-Graph-Bild unter `public/og/` (Texte in `frontend/og/pages.json`, Rendern mit `node frontend/og/render.mjs`)
- [x] **Prognosegüte:** Die Satellitenkorrektur überschrieb bisher den Modellwert. Jetzt bleibt er erhalten (`generation_estimate.model_kw`, je Tag `daily_generation.model_energy_kwh`, Migration `Version20261221300000`). `GET /api/accuracy` vergleicht je Tag Wettermodell und Satellit; `/methodik` zeigt Zusammenfassung und Tabelle. Die Auswertung beginnt mit dem Deploy, ältere Tage haben keinen Modellwert
- [x] **Ende der EEG-Förderung:** `GET /api/eeg-expiry` und Karte auf der Startseite: Leistung je Jahr, in dem die Förderung endet (Inbetriebnahmejahr + 20), ohne Balkonkraftwerke. Annahmen in `app.eeg.*`
- [x] **Ausrichtung der Anlagen:** `GET /api/orientation` und Karte auf der Startseite: Anteile nach Hauptausrichtung und die Tageskurve der tatsächlichen Mischung gegen reine Südausrichtung an einem wolkenlosen 21. Juni (Klarhimmel-Modell, `app.orientation.reference_day`)
- [x] **E2E-Tests mit Playwright:** `make e2e`, in `make check` und in der CI. 25 Tests je für Desktop und Mobil gegen den Vite-Build mit festen API-Daten (`frontend/e2e/server.mjs`); jeder Test scheitert an Skriptfehlern, `console.error` und Antworten ab 400
- [x] **Lighthouse-Budget:** `make lighthouse`, in `make check` und in der CI (`frontend/lighthouserc.json`): Barrierefreiheit und Best Practices mindestens 95, LCP höchstens 2,5 s, Seitengewicht höchstens 1,4 MB, Layout-Verschiebung (CLS) je Seite auf dem heutigen Stand gedeckelt
- [x] **Dependabot:** war schon eingerichtet (`.github/dependabot.yml`: Composer, npm, GitHub Actions, Docker); Playwright und Lighthouse CI fallen in die Gruppe `dev-tools`
- [x] **Dependabot-Auto-Merge** (28.12.2026): Minor- und Patch-Updates merged der Job `dependabot-automerge` in `.github/workflows/ci.yml`, sobald Commitlint, Backend und Frontend grün sind; Hauptversionen bleiben offen. Sperrfrist von 7 Tagen je Version (`cooldown` in `.github/dependabot.yml`) gegen kompromittierte Releases; Sicherheits-Updates nimmt Dependabot davon aus
- [x] **Layout-Verschiebungen gesenkt** (21.12.2026): Lighthouse misst mobil einen CLS von 0,01 (Startseite), 0,002 (`/ladesaeulen`) und 0,001 (`/netz`), vorher 0,28 / 0,73 / 0,45. Platzhalter in Endgröße für Kennzahlen, Textzeilen der Live-Kachel, Karte und Liste, Tacho, Strommix und Preiskalender; dazu Ersatzschriften in der Laufweite der Webfonts. Die CLS-Grenze in `frontend/lighthouserc.json` liegt für alle Seiten bei 0,1. Rechenweg und Grenzen in `docs/DECISIONS.md`, Abschnitt „Layout-Verschiebungen“
- [x] **LCP der Startseite** (21.12.2026): Die HTML-Hülle der Startseite trägt die Antworten von `/api/summary`, `/api/solar-share` und `/api/meta` als JSON (`App\Api\InitialData`, `<script type="application/json" id="initial-data">`); `useApi` beginnt damit und lädt trotzdem sofort frisch. Die Live-Kachel ist beim ersten Bild vollständig. Lighthouse misst mobil 1,05 s statt 4,8 s; die Grenze steht wieder für alle Seiten bei 2,5 s. Schlägt ein Provider fehl, kommt die Hülle ohne Daten
- [ ] Schritte des Betreibers zu Phase 15:
  - Einmal `make build` und `make up` (Chromium im node-Image), dann `make npm-install`; danach laufen `make e2e` und `make lighthouse` lokal. In der Sandbox liefen beide ohne Docker mit dem Chromium des Systems; das Alpine-Image selbst ist ungeprüft
  - Nach dem Deploy: Migration `Version20261221300000` läuft mit; sie wurde nicht gegen MariaDB ausgeführt. `/status` ansehen
  - Zwei bis drei Tage nach dem Deploy `/methodik` ansehen: Der Abschnitt „Wie gut trifft das Wettermodell?“ füllt sich erst, wenn Tage korrigiert sind, deren Modellwert schon aufbewahrt wurde
  - Startseite ansehen: Karten „Ausrichtung der Anlagen“ und „Ende der EEG-Förderung“, hell und dunkel, bei 320 px
  - `https://singoldstrom.de/sitemap.xml` aufrufen und bei Bedarf in der Google Search Console einreichen; ein geteilter Link (z. B. `/netz`) sollte das neue Vorschaubild zeigen
  - Erste CI-Läufe beobachten: Schwankt das Lighthouse-Budget auf den GitHub-Runnern, die Grenze `categories:performance` anpassen
  - Nach dem Deploy der eingebetteten Daten: Quelltext der Startseite ansehen (`id="initial-data"` vorhanden) und die Antwortzeit der Startseite prüfen; die Hülle fragt jetzt die Datenbank ab

### Phase 16 – Speicher im Detail und Monatsbericht
Rechenwege und Befunde in `docs/DECISIONS.md`, Abschnitt „Phase 16“.
- [x] **Batteriespeicher im Detail** (21.12.2026): `GET /api/storage` und Karte auf der Startseite unter dem Ausbau. Neue Speicher je 100 neue Solaranlagen je Inbetriebnahmejahr (ohne Balkonkraftwerke), typische Größe als Median (erst ab `app.mastr.ticker_min_group` Speichern), kWh Speicher je kWp, Leistung aller Speicher. Kein „Anteil der Anlagen mit Speicher“: das MaStR verknüpft nur 487 von 908 Speichern mit ihrer Anlage. Abschnitt auf `/methodik`, Eintrag in der OpenAPI-Beschreibung
- [x] **Monatsbericht** (21.12.2026): `GET /api/months` und `GET /api/months/{JJJJ-MM}`, Seite `/rueckblick/{jahr}/{monat}`, Liste „Monatsberichte“ auf `/rueckblick`. Summe der Tageswerte aus `daily_generation` (mit Satellitenkorrektur), sonnigster Tag, höchste Leistung, Zubau im Monat (Leistung und Kapazität erst ab `app.mastr.ticker_min_group` Anlagen), Marktwert und negative Preise aus `market_day`, CO₂. Vorjahresmonat aus dem Referenzjahr des Jahresrückblicks, als grober Vergleich gekennzeichnet. Der laufende Monat zählt bis gestern und ist als unvollständig markiert. Abschnitt auf `/methodik`, Einträge in der OpenAPI-Beschreibung
- [x] **Speicherkapazität je Jahr nur für Gruppen** (21.12.2026): `GET /api/buildout`, `zubau.csv` und der Jahresrückblick nennen Zubau und Summe der Speicherkapazität nur noch, wo kein einzelner Speicher ablesbar ist (`App\Api\StorageBuildout`, Grenze `app.mastr.ticker_min_group`); sonst `null`, in der Oberfläche „–“
- [x] **Solarleistung je Jahr nur für Gruppen** (21.12.2026): dieselbe Regel für `addedKwp` und `cumulativeKwp` in `/api/buildout`, `zubau.csv` und im Jahresrückblick (`App\Api\GroupedYears`). Im echten Export nur vor 2001 sichtbar; Anfang Januar fehlen Zubau und Summe des laufenden Jahres, bis drei Anlagen gemeldet sind
- [ ] Schritte des Betreibers zu Phase 16:
  - Startseite ansehen: Karte „Batteriespeicher im Detail“, hell und dunkel, bei 320 px; die Werte für 2025 und 2026 liegen im echten Export über 100 (132 und 112)
  - `/rueckblick` ansehen: Liste „Monatsberichte“; den Bericht für Dezember 2026 öffnen. Er beginnt mit dem ersten gespeicherten Tag, der erste vollständige Monat ist Januar 2027
  - Anfang Februar 2027 den Bericht für Januar ansehen: Vorjahresvergleich erscheint erst, wenn das Referenzjahr 2026 gebaut ist (ab dem 8. Januar, `app.review.build_from_day`)

## 9. Ideen für später

- Umgesetzt in Phase 12 (20.12.2026) und hier gestrichen: Widget zum Einbetten, Strommix der Stadt, offene API und Home-Assistant-Sensor, Kiosk-Modus, Strommix Deutschland jetzt, Preis-Heatmap, Netzfrequenz live
- Umgesetzt am 20.12.2026 (Phase 13) und hier gestrichen: Vergleich kWp pro Einwohner mit Bobingen, Königsbrunn und dem Landkreis Augsburg, Solaranteil der Stadt neben dem deutschen, Solar- und Lastprognose Deutschland hinter der Tageskurve
- Umgesetzt am 21.12.2026 (Phase 14) und hier gestrichen: Nachbargemeinden (Lechfeld-Region) im Vergleich
- Umgesetzt am 21.12.2026 (Phase 15) und hier gestrichen: Sitemap und Vorschaubilder je Seite, Prognosegüte, Ende der EEG-Förderung, Ausrichtungs-Verteilung, E2E-Tests mit Playwright, Lighthouse-Budget
- Verworfen am 21.12.2026 (Entscheidung des Betreibers) und hier gestrichen: Großanlagen-Porträts, Dach-Rechner, Ausschöpfung des Dachpotenzials, Ziele-Fortschrittsbalken, eigene Messwerte von Freiwilligen, Stromimporte/-exporte und Ländervergleich
- Umgesetzt am 21.12.2026 (Phase 16) und hier gestrichen: Speicher-Ausbau im Detail, Monatsbericht
- Verworfen am 21.12.2026 (Entscheidung des Betreibers): Atom-Feed für „Neu diese Woche“

---

## 10. Offene Entscheidungen

- [x] Recharts oder ECharts → Recharts (siehe `docs/DECISIONS.md`)
- [x] Import-Übertragung: HTTP-POST oder FTP-Ablage → HTTP-POST (siehe `docs/DECISIONS.md`)
- [x] Kartenkacheln: OSM direkt mit Hinweis oder eigener Kachel-Proxy → eigener Proxy (siehe `docs/DECISIONS.md`)
- [x] Einwohnerzahlen je Ortsteil für „kWp pro Kopf“: Quelle? → entfällt, das MaStR kennt keine Ortsteile; Nutzungsbereiche statt Ortsteilen (siehe `docs/DECISIONS.md`)
- [x] Lizenzen MaStR und Ladesäulenregister final prüfen und den Footer-Text festlegen → dl-de/by-2-0 bzw. CC BY 4.0, mit Link auf den Lizenztext und „Daten verändert“ (geprüft am 19.12.2026)
