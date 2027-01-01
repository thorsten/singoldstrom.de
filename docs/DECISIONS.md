# Entscheidungen

Getroffene Entscheidungen aus „Offene Entscheidungen“ in `docs/PLAN.md` und weitere Weichenstellungen, jeweils mit Begründung.

## Import-Übertragung: HTTP-POST statt FTP-Ablage (Phase 1)

Die Import-Workflows schicken die gefilterte JSON per `POST /api/internal/import/{mastr,charging}` mit Bearer-Token.

- Die Antwort kommt synchron zurück: Schlägt der Plausibilitätscheck fehl, liefert der Endpoint `422`,
  `curl -f` bricht ab und der Workflow wird rot. Bei einer FTP-Ablage bräuchte es einen zweiten Schritt
  (Cron, der die Datei abholt), und Fehler würden erst später und an anderer Stelle sichtbar.
- Die Datei ist klein (wenige hundert KB), das passt in jedes PHP-Upload-Limit.
- Für bewusste Sprünge (z. B. großer Solarpark) gibt es `?force=1`, im Workflow als Eingabe `force`.

## Koordinaten nur für Anlagen ab 30 kWp (Phase 1)

`app:mastr:extract` übernimmt Breiten- und Längengrad nur für Anlagen ab 30 kWp
(`app.mastr.min_kwp_for_coordinates`). Kleine Anlagen gehören fast immer Privatpersonen; ihre Lage wird nie
einzeln gezeigt und deshalb auch nicht gespeichert. Namen, Straßen und Betreiber-Nummern liest der Extraktor
gar nicht erst in das Ergebnis.

## Katalogwerte über `Katalogwerte.xml` auflösen (Phase 1)

Der Export enthält Ausrichtung, Neigung, Lage und Status als Katalog-IDs. Der Extraktor löst sie über
`Katalogwerte.xml` in Klartext auf und bildet erst den Klartext auf unsere Enums ab. So hängt nichts an
IDs, die sich zwischen Export-Versionen ändern könnten. Nur für den Betriebsstatus gibt es zusätzlich einen
Fallback auf die bekannten IDs (31, 35, 37, 38).

## Charts: Recharts (Phase 3)

Recharts statt ECharts:

- SVG statt Canvas: Farben kommen direkt aus den CSS-Variablen (`var(--sg-sun)`), Hell/Dunkel wechselt ohne
  Neuzeichnen, und die Charts lassen sich in Vitest/jsdom testen.
- Deutlich kleineres Bundle als ECharts (wichtig für Lighthouse ≥ 95).
- Die benötigten Formen (Fläche, Linie, Balken plus Linie) deckt Recharts vollständig ab.

## Nutzungsbereiche statt Ortsteile (Phase 1, Meilenstein)

Im echten MaStR-Export (17.12.2026) steht bei allen 2.071 Solareinheiten im Feld `Ort` nur „Schwabmünchen“.
Ortsteile lassen sich daraus nicht ableiten, Koordinaten gibt es nur für 84 größere Anlagen. Deshalb zeigt
das Dashboard statt der Ortsteile die installierte Leistung nach **Nutzungsbereich** (Haushalt, Gewerbe,
Landwirtschaft, Industrie, öffentliche Gebäude, Sonstige) und den Anteil der Balkonkraftwerke.
Endpoint `GET /api/segments` statt `/api/districts`. Die Frage nach Einwohnerzahlen je Ortsteil entfällt damit.
Kommt später eine andere Quelle für Ortsteile (z. B. Daten der Stadt), lässt sich die Sektion ergänzen.

## Neigungsklassen aus dem echten Katalog (Phase 1, Meilenstein)

Der Katalog `HauptausrichtungNeigungswinkel` hat andere Klassen als im Plan angenommen:
unter 5° (horizontal), 5–20°, 21–40°, 41–60°, 61–89°, 90° (vertikal) und „Nachgeführt“. Fassadenanlagen
stecken in „90° (vertikal)“. Die Lage steht im Feld `ArtDerSolaranlage` (Gebäude, Freifläche, Balkonkraftwerk),
nicht in `Lage`.

## Ausbaukurve ohne Doppelachse (Phase 3)

Der Plan sah für `BuildoutChart` Balken (Zubau) plus Linie (kumuliert) vor. Zwei Größen mit sehr
verschiedenem Maßstab in einem Chart brauchen zwei y-Achsen, und Doppelachsen führen zu Fehlablesungen.
Deshalb zeigt das Chart Balken und schaltet per Umschalter zwischen „Zubau pro Jahr“ und „Gesamt“ um;
das laufende Jahr ist hellgrün. Die Tabellen-Alternative enthält beide Werte.

## Dev-Daten: synthetische Klarhimmel-Einstrahlung (Phase 3)

`make fixtures` lädt die MaStR-Daten aus `var/mastr/mastr-schwabmuenchen.json` (falls vorhanden, sonst die
Test-Fixture) und berechnet die Schätzung für gestern, heute und morgen aus einem einfachen Sonnenstands-
und Klarhimmelmodell (`src/DataFixtures/ClearSkyIrradiance.php`). So zeigt die lokale App eine realistische
Tageskurve, ohne Open-Meteo aufzurufen. In Produktion kommt die Einstrahlung immer von Open-Meteo.

## Kartenkacheln über einen eigenen Proxy (Phase 4)

Die Karte lädt ihre OpenStreetMap-Kacheln von `/tiles/{z}/{x}/{y}.png` auf unserem Server. Der holt sie mit
eigenem User-Agent von `tile.openstreetmap.org`, speichert sie 30 Tage in `var/tiles` und liefert sie mit
7 Tagen Browser-Cache aus. Die Browser der Besucher sprechen damit nie mit Dritten, die IP bleibt bei uns,
und die Datenschutzerklärung braucht keinen OSM-Hinweis. Damit der Proxy nicht offen für alle Welt ist,
bedient er nur Zoomstufen 11–18 im Umkreis von 8 km um die Stadtmitte. Das hält auch die Last im Rahmen der
OSM-Tile-Usage-Policy. Im Dunkelmodus werden die Rasterkacheln per CSS-Filter abgedunkelt; die exakten
`map-*`-Farben aus DESIGN.md wären nur mit Vektorkacheln möglich (Idee für später).

## Ladesäulen-Download (Phase 4)

`app:charging:extract --download` liest den Link auf die aktuelle CSV von der in `app.charging.download_page`
konfigurierten BNetzA-Seite. Die Seite war aus der Entwicklungsumgebung nicht erreichbar; der Link-Pfad
ist deshalb noch nicht gegen die echte Seite geprüft. Schlägt der Workflow fehl, reicht es, die URL in der
Config anzupassen. Unterstützt wird nur die CSV, nicht die XLSX.

## Lighthouse (Phase 5)

Gemessen lokal mit Lighthouse 12 (Mobil-Simulation) gegen `APP_ENV=prod`, mit gzip und Cache-Headern wie in
`public/.htaccess`:

| Seite        | Performance | Barrierefreiheit | Best Practices | SEO |
|--------------|-------------|------------------|----------------|-----|
| `/`          | 98          | 100              | 96*            | 100 |
| `/ueber`     | 99          | 100              | 100            | 100 |
| `/impressum` | 99          | 100              | 100            | 100 |
| `/datenschutz` | 99        | 100              | 100            | 100 |

\* Nur Konsolenfehler der Kartenkacheln, weil die Entwicklungsumgebung OpenStreetMap nicht erreicht; mit
erreichbarem Kachel-Server entfällt das.

Maßnahmen: Charts (Recharts) und Karte (Leaflet) werden per `React.lazy` nachgeladen, Überschrift und
Erklärsatz der Live-Kachel stehen sofort (LCP), die Navigation bricht mobil immer in eine eigene Zeile um
(kein schriftabhängiger Layout-Shift), `public/.htaccess` aktiviert gzip und ein Jahr Cache für `/build/`.
Auf all-inkl nach dem ersten Deploy noch einmal gegen die echte Domain messen.

## Anlagenkarte: Datenlage im MaStR (Phase 11)

Geprüft am 19.12.2026 am Gesamtdatenexport vom 17.12.2026 (Gemeindeschlüssel `09772200`):

| Typ | Einheiten | mit `Breitengrad`/`Laengengrad` |
|---|---|---|
| Solar (`EinheitenSolar_*.xml`) | 2.071 | 86 (alle > 30 kW; 84 in Betrieb, 2 in Planung) |
| Stromspeicher (`EinheitenStromSpeicher_*.xml`) | 908 | 5 (alle > 30 kW, alle Organisationen) |
| Wasser (`EinheitenWasser.xml`) | 6 | 3 (alle > 30 kW, alle Organisationen) |

- **Koordinaten:** Die Felder `Breitengrad` und `Laengengrad` stehen direkt in den Einheiten-Dateien. Der Export
  enthält sie nur für Einheiten über 30 kW, kleinere sind nach MaStRV vertraulich. Bei Speichern ohne eigene
  Koordinaten wird nichts aus der verknüpften PV-Einheit übernommen.
- **Betreibertyp:** `AnlagenbetreiberMastrNummer` der Einheit führt zum Marktakteur (`Marktakteure_*.xml`), dessen
  Feld `Personenart` ein Katalogwert ist. Im Export: 517 „Organisation (Unternehmen, Personengesellschaft,
  juristische Person, Behörde, Verband)“, 518 „Natürliche Person oder Organisation mit Personenbezug (z. B.
  Eheleute, Erbengemeinschaft, GbR mit Personenbezug)“, 3251 „Natürliche Person“ und 2984 „Andere Organisation mit
  Personenbezug“. **Entscheidung des Betreibers:** Nur „Organisation (…)“ ohne Personenbezug gilt als
  nicht natürliche Person. Personenbezug, unbekannte Werte und nicht auffindbare Betreiber (12 Einheiten) zählen als
  natürliche Person. Erkannt wird am Klartext, nicht an der ID. Den Namen (`Firmenname`) übernimmt der Extraktor
  nur bei Organisationen.
- **PV-Freifläche:** Das Feld `ArtDerSolaranlage` hat den Wert „Freiflächensolaranlage“ (ältere Exporte: `Lage`). Im
  Export gibt es genau eine: 1.882 kWp, Organisation, Status „In Planung“.
- **Ortsteile:** `Ort` ist bei allen 2.985 Einheiten „Schwabmünchen“, die Postleitzahl immer 86830. Ein Aggregat je
  Ortsteil ist damit nicht möglich. **Entscheidung des Betreibers:** Was nicht einzeln gezeigt wird, erscheint als
  ein Aggregat für das ganze Stadtgebiet (Anzahl und Leistung je Typ).
- **Status:** **Entscheidung des Betreibers:** Auf die Karte kommen nur Einheiten „In Betrieb“. Die geplante
  Freifläche erscheint erst nach ihrer Inbetriebnahme.
- **Wasserkraft:** Im MaStR stehen 6 Einheiten. Der Energienutzungsplan nennt 8 (Stand 2022). 2 der 6 gehören
  natürlichen Personen und haben keine Koordinaten.
- **Kein Link zur Einheit:** Die Detailseite im MaStR (`/MaStR/Einheit/Detail/IndexOeffentlich/{id}`) braucht eine
  interne ID, die der Export nicht enthält. Ein Filter der öffentlichen Einheitenübersicht nach der MaStR-Nummer
  liefert eine leere Liste, auch von Hand im Browser (geprüft am 20.12.2026). Das Popup zeigt deshalb nur die
  MaStR-Nummer als Text, ohne Link (Entscheidung des Betreibers).

## Stromnetz, Strommix der Stadt, offene API, Widget und Kiosk (Phase 12)

Entwurf: `docs/superpowers/specs/2026-12-20-grid-mix-widget-kiosk-api-design.md`.

- **Entscheidungen des Betreibers (20.12.2026):** Die Netzfrequenz ruft der Server ab und hält sie im Cache; der
  Browser spricht nur mit singoldstrom.de. Für Home Assistant gibt es eine YAML-Vorlage, keine eigene Integration.
  Frequenz, Strommix Deutschland und Preis-Heatmap stehen auf der neuen Seite `/netz`, der Strommix der Stadt auf
  der Startseite.
- **Widget als iframe:** `/widget` ist eine eigene, schlanke Seite ohne Navigation, Service Worker und Manifest. Ein
  iframe braucht auf der einbettenden Seite kein Skript von uns und setzt keine Cookies. Der Kiosk (`/kiosk`) ist
  genauso gebaut.
- **Energy-Charts, gemessen am 20.12.2026:** `/frequency` liefert einen Wert je Sekunde und liegt rund 155 Sekunden
  hinter der Echtzeit. `start` und `end` (Unix-Sekunden) funktionieren, geprüft mit einer echten Antwort (301 Werte
  für fünf Minuten). `/public_power` liegt rund 100 Minuten zurück; gezeigt wird die jüngste Viertelstunde, in der
  alle Energieträger einen Wert haben. Negative Erzeugung zählt als 0.
- **Frequenz ohne HTTP-Cache:** Der Server fragt höchstens alle 30 Sekunden nach und nur, wenn jemand die Seite offen
  hat. Nach einem Fehler oder `429` wartet er die Cache-Dauer bzw. `Retry-After` ab.
- **Datenlage im MaStR (Export vom 17.12.2026, Gemeindeschlüssel 09772200):** 23 Verbrennungseinheiten, davon 19 in
  Betrieb, überwiegend Erdgas; 1 Biomasse-Einheit (50 kW, Klärgas, Organisation, mit Koordinaten); keine
  Windkraftanlage, keine Geothermie. Der Import liest `EinheitenBiomasse`, `EinheitenVerbrennung`, `EinheitenWind`
  und `EinheitenGeothermieGrubengasDruckentspannung`.
- **Schutzregel im Strommix der Stadt:** Gruppen sind Sonne, Wasserkraft, Wind und Blockheizkraftwerke. Hat eine
  Gruppe weniger Anlagen als `app.mastr.ticker_min_group` (3), nennt `/api/mix` nur die Anzahl, Leistung und Anteil
  sind `null`. Brennstoffe werden nur gezählt. Gezeigt wird installierte Leistung, nicht Erzeugung; nur für die
  Sonne steht die aktuelle Schätzung daneben.
- **Anlagenkarte:** Die neuen Arten Biogas/Biomasse, Blockheizkraftwerke und Windkraft erscheinen nur als Punkt, wenn
  der Betreiber eine Organisation ohne Personenbezug ist und Koordinaten veröffentlicht sind (über 30 kW). Alles
  andere steht im Aggregat `generation` von `/api/plants`, die Leistung dort erst ab der Mindestgruppe.
- **Zwei Migrationen:** `Version20261220100000` (Strommix Deutschland) und `Version20261220200000`
  (`generation_unit`). Beide sind in der Sandbox nur gegen SQLite gelaufen, nicht gegen MariaDB.
- **Offene API:** `/api/now` fasst die wichtigsten Werte zusammen, `/api/openapi.json` beschreibt alle öffentlichen
  Endpoints. Öffentliche `GET`-Antworten unter `/api` tragen `Access-Control-Allow-Origin: *`, die internen nicht.
  Die Beispiele im OpenAPI-Dokument stammen aus den Testdaten, nicht aus dem Livebetrieb.
- **Nach dem Abschluss-Review (20.12.2026):**
  - Die Token-Prüfung für `/api/internal/*` verglich den rohen Pfad, der Router aber den dekodierten. Mit
    `/api/%69nternal/…` ließen sich Cron, Import und Migration ohne Token aufrufen (bestand schon vor Phase 12).
    Token-Prüfung und CORS sehen jetzt den dekodierten Pfad.
  - `/api/mix` nennt die Leistung einer Gruppe auch dann nicht, wenn die Anlagen, die nicht als Punkt auf der
    Anlagenkarte stehen, nur eine oder zwei sind: Summe minus Punkte ergäbe sonst die Leistung einer privaten Anlage.
  - Vor dem Frequenz-Abruf wird der nächste Abruf reserviert; wer währenddessen kommt, bekommt den letzten Wert.
    Zeitlimit 5 Sekunden (höchstens 10 je Abruf). `Retry-After` unter der Cache-Dauer zählt als Cache-Dauer.
  - `/public_power` wird mit `start`/`end` für die letzten sechs Stunden abgefragt. Ohne Fenster liefert die API nur
    den laufenden Tag, und der hat nach Mitternacht rund 100 Minuten lang keinen vollständigen Wert. Live bestätigt
    am 20.12.2026: `/status` meldet „Aktuell“, Daten rund 100 Minuten alt.
  - Der Kiosk lädt um 04:00 Uhr nur neu, wenn der Server antwortet, sonst versucht er es alle fünf Minuten wieder.
- **Kartenfarben:** Mit acht Ebenen lassen sich nicht mehr alle Farbpaare für alle Farbsehschwächen sauber trennen.
  Die Ebenen sind deshalb zusätzlich einzeln schaltbar und im Popup benannt.

## Gedankenspiel mit Windkraft (20.12.2026)

Entwurf: `docs/superpowers/specs/2026-12-20-scenario-wind-design.md`.

- **Entscheidungen des Betreibers:** Regler in Windrädern (0 bis 5), feste Annahme einer Schwachwindanlage mit
  5,5 MW und 160 m Nabenhöhe, Hinweis am Regler, dass in Schwabmünchen kein Windrad steht und das Gedankenspiel nichts
  über Standorte oder Genehmigungen sagt.
- **Annahmen des Modells, keine Herstellerdaten:** Windgeschwindigkeit in 100 m Höhe aus dem Open-Meteo-Archiv
  (`wind_speed_100m`, mit einer echten Antwort geprüft), Umrechnung auf Nabenhöhe mit dem Potenzgesetz (Exponent 0,2),
  Kennlinie mit 3 / 11 / 25 m/s und kubischem Anstieg, pauschaler Abschlag 15 %. Alles in der Config
  (`app.scenario.wind.*`) und auf `/methodik`.
- **Keine stille Kalibrierung:** Der Befehl `app:scenario:build-reference` gibt die Volllaststunden aus. Für die
  Region wären grob 1.800 bis 2.600 zu erwarten (Größenordnung, keine geprüfte Quelle). Liegt der Wert daneben,
  entscheidet der Betreiber über Exponent oder Abschlag.
- **Ergebnis für 2025 und Einordnung (20.12.2026):** Das Modell ergibt 1.292 Volllaststunden, je Windrad rund
  7,1 GWh im Jahr. **Entscheidung des Betreibers:** Parameter bleiben, kein Nachkalibrieren; `/methodik` nennt die Zahl
  und ordnet sie ein (`app.scenario.wind.note`). Einordnung aus einer Websuche, die Seiten selbst waren aus der
  Sandbox nicht abrufbar, vom Betreiber noch gegenzulesen:
  - Energie-Atlas Bayern: rund 2.000 Volllaststunden als Planungswert für moderne Anlagen in Bayern (dort auf den
    Bundesverband Windenergie gestützt), Bestand im Schnitt rund 1.500
    (<https://www.energieatlas.bayern.de/thema_wind/windenergie_wissen/betrieb-technik-bau>).
  - Landtags-Drucksache 18/25679: Regierungsbezirk Schwaben 2020 im Schnitt 1.680 Volllaststunden, alte und kleine
    Anlagen eingeschlossen.
  - 2025 war ein schwaches Windjahr: anemos-Ertragsindex 88,1 % für Deutschland (<https://www.anemos.de/Windreport.pdf>);
    der DWD nennt das windärmste Frühjahr seit 1950.
  - Folgerung: Auch für ein schwaches Jahr wären eher 1.700 bis 1.800 Stunden zu erwarten. Das Modell liegt rund ein
    Viertel darunter, rechnet also vorsichtig. Die zuerst genannte Spanne von 1.800 bis 2.600 war am oberen Ende zu hoch.
- **Wind bleibt optional:** Eine Referenzdatei ohne `windPerKw` ist gültig, dann fehlt der Regler. Schlägt der
  Wind-Abruf beim Bau fehl, entsteht die Datei ohne Wind; der Jahresrückblick hängt nicht am Wind.
- **Nur im Gedankenspiel:** kein Wind in Live-Kachel, Tageskurve, Strommix der Stadt oder Jahresrückblick.

## Wasserkraft live (20.12.2026)

Vier Entscheidungen des Betreibers vom 20.12.2026 (Entwurf: `docs/superpowers/specs/2026-12-20-hydro-live-design.md`):

- **Kalibrierung über 4.132 Volllaststunden statt über die volle Jahressumme.** Der Energienutzungsplan nennt
  21.361 MWh/a bei 5.170 kW, das sind 4.132 Volllaststunden. Diese gelten für die 2.760 kW netto, die das MaStR
  kennt. Die volle Jahressumme würde auf weniger Leistung verteilt und den Ertrag der verbliebenen Anlagen
  überschätzen, denn das MaStR kennt zwei Anlagen und rund 2.400 kW weniger als der Plan.
- **Zuordnung der Anlagen zu Pegeln von Hand.** `app.hydro.units` nennt je Einheit den Pegel. Eine neue Einheit
  im MaStR zählt erst, wenn sie zugeordnet ist; `/status` weist darauf hin. Automatisch zu raten wäre bei nur zwei
  Pegeln fehleranfälliger als eine Zeile Config.
- **HND-Tabelle, stündlich.** Der Abruf läuft im bestehenden Cron der Einstrahlung. Die GKD-Tageswerte taugen nur für
  die einmalige Kalibrierung, nicht für einen Cron.
- **Wasserkraft als eigene Größe neben der Sonne.** Eigenversorgungsquote, Rekorde, Rückblick, Gedankenspiel und
  die übrigen PV-Zahlen ändern sich in dieser Runde nicht.

Dazu:

- **Kein eigener Abschlag für Restwasser.** Die Kalibrierung auf die Volllaststunden deckt ihn mit ab. Das steht so
  auf `/methodik`.
- **Fehlt ein Pegel, gibt es keine Zahl.** Die Summe wäre sonst zu klein und sähe wie ein echter Messwert aus. Gleiches
  gilt, solange `design_flow` fehlt (API: `calibrated: false`) oder die Werte älter als 180 Minuten sind.
- **`DataHealth` ignoriert Ausfälle des HND.** Die Datenlage der Seite hängt an Einstrahlung und Netzdaten. Ein
  Pegelausfall würde sonst die PV-Anzeige als gestört markieren; er zeigt sich auf `/status` („Abfluss (HND Bayern)“,
  gelb nach 180, rot nach 720 Minuten) und an der Kachel.

## Wasserkraft: Abruf vom HND entfernt (20.12.2026)

Die Lizenzprüfung vom 20.12.2026 hat ergeben:

- **HND (hnd.bayern.de):** Die Webseiten dürfen nur zum privaten Gebrauch nach § 53 UrhG genutzt werden. Eine
  Verwendung in anderen Publikationen braucht eine Einwilligung. Das automatische Auslesen der HND-Tabellen ist für
  SingoldStrom deshalb nicht erlaubt.
- **GKD (gkd.bayern.de):** Die Download-Daten stehen unter CC BY 4.0, auch für kommerzielle Nutzung.
  Pflicht-Quellenvermerk: „Datenquelle: Bayerisches Landesamt für Umwelt, www.lfu.bayern.de“.
- Eine Public-API gibt es nicht. Die LHP-PublicAPI liefert keine Abflusswerte.

Folgen:

- **Der Abruf von hnd.bayern.de ist vollständig entfernt:** Cron-Schritt, `HndClient`, `RiverFlowUpdater`, die URLs in
  `app.hydro.gauges`, Tests und Fixtures. Die Entscheidung „HND-Tabelle, stündlich“ oben gilt nicht mehr.
- **Gespeicherte HND-Werte werden gelöscht.** Die Migration `Version20261220500000` leert `river_flow` und entfernt
  die Abrufprotokolle (`import_run` mit Typ `hydro`). Sonst stünde auf `/status` unter „Abfluss (GKD Bayern)“ ein
  Abruf, der vom HND kam.
- **Bis zur Umstellung auf den GKD zeigt die Seite keine Wasserkraft-Leistung.** Kachel und Strommix sagen
  „keine aktuellen Daten“ bzw. nennen keinen Live-Wert; die Tageskurve hat keine Wasserkraft-Linie.
- **Quellenangaben** in Footer, `/methodik`, `/ueber`, `/status` und `GET /api/meta` (Schlüssel `gkd` statt `hnd`)
  nennen den GKD und den Pflicht-Quellenvermerk.

## Wasserkraft: Zugang zu den GKD-Daten geprüft (20.12.2026)

Geprüft wurde, wie sich der Abfluss der Pegel Türkheim (12406008, Wertach) und Langerringen (12483009, Singold) aus
dem Gewässerkundlichen Dienst Bayern beziehen lässt.

**Grundlage der Prüfung.** Die Sandbox, in der die Prüfung lief, erreicht `gkd.bayern.de` nicht (der Proxy lehnt die
Verbindung ab). Geprüft wurde deshalb an dem, was der Betreiber am 20.12.2026 selbst im Browser geholt hat: an der
gespeicherten Download-Seite des Pegels Türkheim (`var/hydro-probe/gkd-tuerkheim-download.html`, 11:20 Uhr) und an
den beiden heruntergeladenen ZIP-Dateien in `var/hydro/` (Abfrage 13:30 Uhr). Die `robots.txt` hat der Betreiber
am selben Tag nachgereicht. Nicht live geprüft sind die Download-Seite des Pegels Langerringen und der Download der
Einzelwerte.

### Download-Varianten

| | Befund |
|---|---|
| Zeitraum | „Aktueller Monat“, „Aktuelles Jahr“, „Gesamtzeitraum“ oder „Individueller Zeitraum“ (höchstens 5 Jahre) |
| Werteart | „Tageswerte“ (Tagesmittel mit Maximum und Minimum) oder „Einzelwerte“ („in der Regel“ 15-Minuten-Werte) |
| Datenbestand | Türkheim ab 01.11.1950, Langerringen ab 01.11.1955 |
| Prüfstatus | „Geprueft“ bis Anfang 2021, danach „Rohdaten“ (können Ausreißer und Fehler enthalten) |
| Lizenz | CC BY 4.0, auf der Download-Seite genannt; Quelle in der Datei: „Bayerisches Landesamt für Umwelt, www.gkd.bayern.de“ |
| Format | ZIP mit CSV je Zeitabschnitt, UTF-8 mit BOM (die Seite nennt ISO 8859-1), Semikolon, Dezimalkomma, Datum `JJJJ-MM-TT`, Zeitbezug MEZ |

Der Download „Gesamtzeitraum, Tageswerte“ liefert je Pegel vier Dateien: Beginn bis 31.12.2025, 01.01. bis
30.11.2026, 01.12. bis 19.12.2026 und den 20.12.2026.

### Aktualität

- Der Tageswert des Vortags (19.12.2026) lag am 20.12.2026 vollständig vor.
- Der laufende Tag ist ebenfalls enthalten, aber nur als Zwischenstand: Der Wert für den 20.12.2026 stammt aus der
  Abfrage um 13:30 Uhr und ist das Mittel bis dahin.
- Belastbar ist also **der Vortag**. Wie aktuell die Einzelwerte sind, ist nicht geprüft.

### Technischer Ablauf

Eine direkte Download-URL gibt es nicht:

1. Formular auf der Seite `…/abfluss/iller_lech/<pegel>/download` (Zeitraum, Werteart), Knopf „Download“.
2. Dialog mit der Wahl „In den Download-Korb“ oder „Direkter Download“. Der direkte Download verlangt zwei Haken:
   „Ich habe die Nutzungsbedingungen gelesen und bin mit diesen einverstanden“ und „Ich habe die
   Datenschutzerklärung zur Kenntnis genommen“.
3. Das Skript der Seite schickt die Auswahl per `POST` an `/de/downloadcenter/enqueue_download`. Die Antwort enthält
   eine Meldung und einen Link (`deeplink`) auf die fertige ZIP-Datei.
4. Für die vorgegebenen Zeiträume kommt der Download laut Seite „unmittelbar und ohne Angabe einer Email-Adresse“.
   Für einen individuellen Zeitraum ist eine E-Mail-Adresse Pflicht; die Bereitstellung dauert dann.

Der Download-Korb (`/de/downloadcenter`) sammelt mehrere Pegel und führt zum selben Ablauf.

### robots.txt

Die `robots.txt` von `gkd.bayern.de` (Stand April 2026, vom Betreiber am 20.12.2026 abgerufen) sperrt für alle
Bots (`User-agent: *`) genau die Pfade, über die der Download läuft:

```
Disallow: /webservices/
Disallow: /de/downloadcenter/enqueue_download
Disallow: /en/downloadcenter/enqueue_download
Disallow: /de/downloadcenter/download
Disallow: /en/downloadcenter/download
```

Die übrigen Seiten sind für Suchmaschinen und KI-Bots erlaubt; einige Crawler sind ganz ausgeschlossen. Ein
automatischer Abruf müsste `enqueue_download` und `download` aufrufen und ist damit ausdrücklich untersagt.

### Ergebnis

- **Kein automatischer Abruf.** Beide Bedingungen dafür sind nicht erfüllt. Es gibt keine direkte Download-URL:
  Der GKD verlangt ein Formular mit ausdrücklicher Zustimmung zu den Nutzungsbedingungen; ein Skript, das diese
  Haken selbst setzt und den Link aus der Antwort abholt, würde genau das umgehen. Und die `robots.txt` sperrt die
  Download-Pfade für alle Bots.
- **Die Aktualisierung wird ein Schritt des Betreibers:** ZIP je Pegel im Browser laden („Aktueller Monat“ oder
  „Aktuelles Jahr“, Tageswerte, direkter Download) und einspielen. Da all-inkl kein SSH hat, braucht es dafür einen
  Weg ohne Konsole auf dem Server, zum Beispiel einen Import-Command lokal, der an einen internen Endpoint mit Token
  schickt, wie beim MaStR.
- **Auflösung: Tageswerte.** Sie sind für die Kalibrierung ohnehin die Grundlage, die Dateien sind klein, und der
  Vortag liegt vollständig vor. 15-Minuten-Werte brächten bei einem Upload von Hand keinen Gewinn.
- **Die Seite zeigt deshalb keinen Live-Wert mehr,** sondern das Tagesmittel mit Datum („Wasserkraft am
  19.12.2026“) und den Verlauf der letzten Tage. Wie alt die Werte werden, hängt davon ab, wie oft der Betreiber
  lädt. Vorschlag: einmal je Woche; `/status` gelb, wenn der letzte Tageswert älter als 10 Tage ist, rot nach
  21 Tagen. Der Rhythmus ist offen und entscheidet der Betreiber.

## Wasserkraft: nur Leistung und Jahresertrag, keine Abflussdaten (20.12.2026)

Der Betreiber will keinen Schritt von Hand. Damit entfällt der Upload der GKD-Dateien aus dem Abschnitt oben, und
weil ein automatischer Abruf weder beim HND noch beim GKD erlaubt ist, gibt es keine Abflussdaten mehr. Zur Wahl
standen drei Wege; der Betreiber hat sich für den dritten entschieden:

1. Modellierter Abfluss aus der Flood-API von Open-Meteo (GloFAS). Nicht geprüft; verworfen.
2. Einwilligung des Bayerischen Landesamts für Umwelt für den Abruf der HND-Werte anfragen. Bleibt möglich, ist aber
   keine Voraussetzung mehr.
3. **Wasserkraft ohne aktuellen Wert zeigen.**

Umgesetzt:

- **Anzeige:** Kachel „Wasserkraft“ mit installierter Leistung (MaStR, alle Einheiten in Betrieb), erwartetem
  Jahresertrag und dessen Anteil am Jahresstromverbrauch der Stadt. Jahresertrag = Leistung × 4.132 Volllaststunden
  (`app.hydro.full_load_hours`). Bei 2.760 kW sind das rund 11.404 MWh, etwa 15 % von 76.500 MWh.
- **Kein Live-Wert:** keine Linie in der Tageskurve, kein Satz im Strommix (`hydroNowKw` entfällt aus `/api/mix`),
  die Kachel sagt ausdrücklich, dass die aktuelle Leistung unbekannt ist.
- **`GET /api/hydro`** liefert `units`, `capacityKw`, `annualMwh`, `consumptionShare` und `assumptions`
  (`fullLoadHours`, `source`). Die Felder zu Pegeln, Tagesverlauf und Kalibrierung entfallen.
- **Entfernt:** Schätzmodell, Tageskurve, Pegelzuordnung (`app.hydro.gauges`, `app.hydro.units`), die Kalibrierung
  (`app:hydro:calibrate`, `GkdDailyParser`, `DesignFlowCalibrator`), die Tabelle `river_flow` (Migration
  `Version20261220600000`), der Importtyp `hydro` und der Eintrag „Abfluss“ auf `/status`. Der Code steht in der
  Git-Historie bis Commit `3dc9530`. Die Entscheidungen im Abschnitt „Wasserkraft live“ gelten nicht mehr, außer der
  Kalibrierung über 4.132 Volllaststunden, die jetzt direkt den Jahresertrag ergibt.
- **Keine Quellenangabe für Pegeldaten mehr.** Die Seite verwendet keine Daten des Landesamts; Footer, `/ueber` und
  `/api/meta` nennen deshalb weder HND noch GKD. `/methodik` erklärt, warum es keinen aktuellen Wert gibt.
- **Alle Einheiten in Betrieb zählen.** Die Zuordnung zu einem Pegel war nur für das Abflussmodell nötig.

## BHKW und KWK: Bestandsaufnahme (20.12.2026)

Stand vor der Regel „Energieträger entscheidet“. Quelle: MaStR-Gesamtdatenexport vom 17.12.2026, AGS `09772200`,
Dateien `EinheitenVerbrennung`, `EinheitenBiomasse`, `EinheitenWind`, `EinheitenGeothermieGrubengasDruckentspannung`,
`EinheitenKernkraft`, dazu `AnlagenKwk`, `Katalogwerte` und `Marktakteure`. Noch keine Codeänderung.

**Bestand:** 24 Einheiten, davon 20 in Betrieb (5.007,2 kW netto) und 4 endgültig stillgelegt. Kein Wind, keine
Geothermie. Alle 24 haben eine KWK-Anlage in `AnlagenKwk`, keine ist ein Notstromaggregat. Technologie ist überall
Verbrennungsmotor, außer bei einer stillgelegten Brennstoffzelle.

| Energieträger (MaStR) | Hauptbrennstoff | Einheiten in Betrieb | kW netto |
|---|---|---:|---:|
| Erdgas | Erdgas, Erdölgas | 18 | 4.951,9 |
| Biomasse | Klärgas | 1 | 50,0 |
| andere Gase | Andere Gase | 1 | 5,3 |

Einheiten von Organisationen mit öffentlichen Koordinaten (ab 30 kW), alle in Betrieb, alle KWK, Verbrennungsmotor:

| MaStR-Nr. | Energieträger | kW netto | kW thermisch (KWK-Anlage) | Inbetriebnahme | Betreiber |
|---|---|---:|---:|---|---|
| SEE920736998726 | Erdgas | 1.999,0 | 2.213 | 01.01.2012 | OSRAM GmbH |
| SEE904435853302 | Erdgas | 1.060,0 | 3.672 (gemeinsam mit der nächsten) | 23.12.2015 | Ritter GmbH |
| SEE904449947691 | Erdgas | 939,0 | siehe oben | 23.12.2015 | Ritter GmbH |
| SEE957629462132 | Erdgas | 600,0 | 658 | 06.10.2016 | OSRAM GmbH |
| SEE912602230689 | Erdgas | 140,0 | 212 | 19.08.2020 | Wertachkliniken Bobingen und Schwabmünchen gKU |
| SEE957375200446 | Erdgas | 100,0 | 167 | 16.05.2019 | Stadt Schwabmünchen (Freibad) |
| SEE969827791273 | Biomasse (Klärgas), EEG | 50,0 | 100,2 | 18.06.2020 | Stadt Schwabmünchen (Kläranlage) |
| SEE937213160859 | Erdgas | 49,2 | 83 | 14.01.2026 | Stadt Schwabmünchen (Hallenbad) |

Die übrigen 12 Einheiten in Betrieb liegen unter 30 kW und haben keine öffentlichen Koordinaten:

| Energieträger | kW netto | Inbetriebnahme | Betreiber |
|---|---:|---|---|
| Erdgas | 20,0 | 2014 | natürliche Person oder Personenbezug |
| Erdgas | 7,5 | 2012 | natürliche Person oder Personenbezug |
| Erdgas | 7,0 | 2023 | Erbengemeinschaft (im Register Organisation, Name enthält einen Familiennamen) |
| andere Gase | 5,3 | 2000 | natürliche Person oder Personenbezug |
| Erdgas | 4 × 4,7 | 2010, 2012, 2015, 2017 | vier Wohnungseigentümergemeinschaften (im Register Organisation) |
| Erdgas | 2 × 4,7 | 2009, 2017 | natürliche Person oder Personenbezug |
| Erdgas | 2 × 1,0 | 2012, 2017 | natürliche Person oder Personenbezug |

Endgültig stillgelegt: andere Gase 40 kW (2009 bis 2020, Vorgänger des Klärgas-BHKW der Kläranlage), Erdgas 5,5 kW
(2012 bis 2023), Erdgas 3 kW (2012 bis 2025), Erdgas-Brennstoffzelle 0,75 kW (2017 bis 2026).

**Wo die Einheiten heute eingehen:**

| Stelle | Heute | Anmerkung |
|---|---|---|
| Live-Schätzung (`/api/summary`, `/api/now`, Tageskurve) | nein | nur PV; Wasserkraft als eigene Größe |
| Eigenversorgungsquote | nein | `ConsumptionProvider` rechnet nur mit der PV-Schätzung |
| Vermiedenes CO₂ | nein | PV-Tageswerte × `app.co2.factor_g_per_kwh` |
| Rekorde, Jahresrückblick | nein | `daily_generation` enthält nur PV |
| Downloads (`DataExport`) | nein | Tageswerte, Ausbau, Segmente, E-Auto-Anteil |
| „Was macht die Stadt selbst?“ | nein | `MunicipalProvider` kennt nur PV; Freibad, Hallenbad und Kläranlage fehlen |
| Strommix der Stadt (`/api/mix`, Startseite, Kiosk) | **ja** | eine Gruppe `thermal` „Blockheizkraftwerke“, 20 Einheiten, 5.007,2 kW, zählt in `totalKw` und in die Anteile. Das Klärgas-BHKW steckt in derselben Gruppe wie Erdgas; Brennstoffe nur als Anzahl (18 Erdgas, 1 Biomasse, 1 andere Gase) |
| Anlagenkarte (`/api/plants`) | **ja** | 7 Punkte in der Ebene „Blockheizkraftwerke“, 1 Punkt in „Biogas und Biomasse“ (Kläranlage); die 12 übrigen im Aggregat `generation` (70,2 kW brutto) |

Der Strommix heute: Sonne 25.137,5 kW (76,4 %), Wasserkraft 2.760 kW (8,4 %), Blockheizkraftwerke 5.007,2 kW (15,2 %).
Fossile KWK geht also in keine Erzeugungs-, Quoten- oder CO₂-Zahl ein, drückt aber den Anteil von Sonne und Wasser am
Strommix und ist dort nicht als fossil erkennbar.

**Lücken für die Regel:**

- `EnergyCarrier` kennt nur Biomasse, Erdgas, andere Gase, Wind und Sonstige; ob ein Träger erneuerbar ist, steht
  nirgends, auch nicht in der Config. `thermal()` fasst alles außer Wind zusammen.
- Der Hauptbrennstoff (Klärgas) wird nicht importiert. Für „erneuerbar“ reicht der Energieträger „Biomasse“, für die
  Anzeige „Klärgas“ nicht.
- „andere Gase“ steht weder auf der Liste der erneuerbaren noch der fossilen Träger. Betroffen ist eine private
  Einheit mit 5,3 kW.
- Ein unbekannter Energieträger wird beim Import nicht geloggt; `EinheitenVerbrennung` fällt still auf „Sonstige“.
- Für WEG und Erbengemeinschaft speichert der Import den Betreibernamen (`operator_name`), weil das Register sie als
  Organisation führt. Angezeigt wird er nirgends, da die Einheiten unter 30 kW liegen.

## BHKW und KWK: Der Energieträger entscheidet (20.12.2026)

Regel des Betreibers vom 20.12.2026, umgesetzt nach der Bestandsaufnahme oben:

- **Energieträger statt Anlagentyp.** Ob eine Einheit erneuerbar ist, entscheidet ihr Energieträger im MaStR. Die
  Zuordnung steht in `app.energy.renewable_carriers` (Sonne, Wasser, Wind, Biomasse) und `app.energy.fossil_carriers`
  (Erdgas, Mineralölprodukte, Steinkohle, Braunkohle, nicht biogener Abfall); `App\Energy\CarrierClassifier` liest sie,
  `/api/meta` und `/methodik#erneuerbar` zeigen sie. Biogas, Klärgas und Deponiegas sind im MaStR Hauptbrennstoffe des
  Energieträgers „Biomasse“ und damit erneuerbar.
- **Unbekannt ist nie erneuerbar.** Ein Träger in keiner Liste, ein fehlender oder ein nicht erkannter Träger gilt als
  unbekannt. Die Einheit wird gespeichert, zählt nicht als erneuerbar und wird geloggt: `app:mastr:extract` nennt sie
  (`generationCarrierUnclassified`), der Import schreibt eine Warnung. „andere Gase“ steht bewusst in keiner Liste;
  betroffen ist eine private Einheit mit 5,3 kW. Sie zählt in der Gruppe „Kraft-Wärme-Kopplung (Erdgas)“ mit.
- **Nur erneuerbare Erzeugung in den Kennzahlen.** Live-Werte, Eigenversorgungsquote, vermiedenes CO₂ und Rekorde
  rechnen weiter nur mit der PV-Schätzung. `RenewableRuleApiTest` hält fest, dass ein Erdgas-BHKW `/api/summary`,
  `/api/now`, `/api/records` und `/api/generation` nicht verändert.
- **Strommix und Anlagenkarte.** `/api/mix` teilt die bisherige Gruppe `thermal` in `chp-renewable`
  („Kraft-Wärme-Kopplung (Biomasse, Biogas, Klärgas)“) und `chp-fossil` („Kraft-Wärme-Kopplung (Erdgas)“), jeweils mit
  `renewable`, dazu `renewableKw` und `renewableShare`. Beide Gruppen tragen nur die installierte Leistung. Für
  erneuerbare KWK gibt es keine belastbare Quelle für die laufende Erzeugung, also auch keinen Live-Wert. Auf der Karte
  bleibt `kind` bei `biomass` und `thermal`, richtet sich aber nach der Einordnung; `fuel` und `renewable` kommen dazu.
  Die Anzeigeregel für Einzelpunkte (Phase 11) ist unverändert.
- **Hauptbrennstoff nur zur Anzeige.** Der Import nimmt `Hauptbrennstoff` als Text mit (`generation_unit.fuel`). Er
  entscheidet nichts; gezeigt wird er nur bei Biomasse („Klärgas“), sonst der Energieträger („Erdgas“ statt „Erdgas,
  Erdölgas“).
- **Leistung kleiner Gruppen.** Eine Gruppe mit weniger als drei Anlagen zeigt ihre Leistung, wenn alle ihre Anlagen
  ohnehin einzeln mit Leistung auf der Anlagenkarte stehen. Sonst bliebe die erneuerbare KWK (eine Einheit, 50 kW,
  Stadt) ohne Zahl, obwohl die Karte sie nennt.
- **Anlagen der Stadt.** `/api/municipal` listet die KWK-Einheiten der Stadt unter `generationUnits` mit Energieträger
  und Leistung, ohne Ertragsschätzung. Die Stadt ist im Register unter zwei Betreibernummern geführt; die zweite
  (`ABR931153426761`, nur das Klärgas-BHKW der Kläranlage) steht seitdem in `app.mastr.municipal_operators`.
- **Energienutzungsplan.** Dessen Erzeugungs- und Quotenwerte (44 % bilanziell) zählen ebenfalls nur regenerative
  Erzeugung; das steht auf `/methodik` und `/ueber`.

**Vorher und nachher** (MaStR-Export vom 17.12.2026, alter und neuer Code auf demselben Datenbestand):

| Größe | Vorher | Nachher |
|---|---|---|
| Live-Wert, Eigenversorgungsquote (jetzt, heute), vermiedenes CO₂, Rekorde | nur PV | unverändert, Antworten identisch |
| Strommix gesamt | 32.904,7 kW | 32.904,7 kW |
| Sonne | 25.137,5 kW (76,4 %) | unverändert |
| Wasserkraft | 2.760 kW (8,4 %) | unverändert |
| Blockheizkraftwerke | 20 Anlagen, 5.007,2 kW (15,2 %) | entfällt |
| Kraft-Wärme-Kopplung (Biomasse, Biogas, Klärgas) | in „Blockheizkraftwerke“ | 1 Anlage, 50 kW (0,2 %), erneuerbar |
| Kraft-Wärme-Kopplung (Erdgas) | in „Blockheizkraftwerke“ | 19 Anlagen, 4.957,2 kW (15,1 %), nicht erneuerbar |
| Erneuerbarer Anteil der installierten Leistung | nicht ausgewiesen | 27.947,5 kW (84,9 %) |
| Anlagenkarte | 7 Punkte „Blockheizkraftwerke“, 1 „Biogas und Biomasse“ | dieselben 8 Punkte, mit Energieträger |
| „Was macht die Stadt selbst?“ | 4 Solaranlagen | dazu 3 BHKW: Freibad und Hallenbad (Erdgas), Kläranlage (Klärgas) |

Der Vergleich lief ohne Docker auf SQLite mit synthetischer Einstrahlung; die Quote selbst ist deshalb kein echter
Wert, wohl aber der Befund, dass sie sich nicht ändert.

## Wasserkraft im Rückblick, Solaranteil, Prognose, Vergleich pro Kopf (20.12.2026)

Vier Erweiterungen in einer Runde. Entwurf:
`docs/superpowers/specs/2026-12-20-hydro-solar-share-forecast-comparison-design.md`.

### Entscheidungen des Betreibers

| Frage | Entscheidung | Grund |
|---|---|---|
| Wie geht die Wasserkraft ins Gedankenspiel ein? | Als gleichmäßiges Band: Jahresertrag ÷ 8.760 Stunden, kein Regler | Es gibt keinen Verlauf über das Jahr (keine Abflussdaten); ein Band ist die einfachste ehrliche Annahme und steht so bei den Annahmen |
| Woher kommt der Solaranteil für Deutschland? | Aus dem gespeicherten Strommix (`grid_mix`: Solar ÷ Last) | Kein weiterer Abruf bei Energy-Charts; Zähler und Nenner sind dieselben Größen wie bei der Stadt |
| Was zeigt die Tageskurve für Deutschland? | Solar und Last, jede Linie im Verhältnis zur eigenen Tagesspitze | Gigawatt und Kilowatt passen auf keine gemeinsame Achse; die Form der Kurven (wann Mittagsspitze, wann Abendlast) ist das, was man sehen soll |
| Wer besorgt die Einwohnerzahlen? | Der Agent sucht, der Betreiber prüft | Die Zahlen ändern sich einmal im Jahr und stehen in der Config |

### Was offen ist

- **Prognose-Endpoint geprüft am 21.12.2026:** Felder `unix_seconds` und `forecast_values` stimmen (96
  Viertelstunden ab 0 Uhr Ortszeit, dazu `deprecated: false`). Solar mit `forecast_type=current` lieferte nur
  `null`, `/status` stand deshalb auf gelb. Solar nutzt jetzt `intraday` (aktueller als `day-ahead`, beide mit
  96 Werten), Last bleibt bei `day-ahead`.
- **Einwohnerzahlen vorläufig** (Stand 31.12.2025): Schwabmünchen 15.512 aus einem Suchtreffer auf den Bericht
  A1210C 202500 des Bayerischen Landesamts für Statistik; Bobingen 18.108, Königsbrunn 27.847 und Landkreis Augsburg
  263.381 aus dem Wikipedia-Artikel „Landkreis Augsburg“. Eine zweite Wikipedia-Liste nennt andere Werte, das PDF des
  Landesamts ließ sich nicht öffnen.
- **Zweite Achse in der Tageskurve:** Zwei Skalen in einem Diagramm verleiten dazu, Höhen zu vergleichen. Die
  rechte Achse hat deshalb nur die Marken 0 % und 100 %, und unter dem Diagramm wie auf `/methodik` steht, dass die
  Höhen nicht mit der Kurve der Stadt vergleichbar sind.

### Echte Zahlen aus dem MaStR-Gesamtdatenexport vom 17.12.2026

PV-Einheiten in Betrieb, zugeordnet nur über den Gemeindeschlüssel:

| Gebiet | Schlüssel | Leistung | Einheiten | Einwohner (vorläufig) | kWp je Einwohner |
|---|---|---|---|---|---|
| Landkreis Augsburg | 09772 | 632.920,0 kWp | 36.077 | 263.381 | 2,40 |
| Bobingen | 09772125 | 42.023,5 kWp | 2.299 | 18.108 | 2,32 |
| Schwabmünchen | 09772200 | 25.137,5 kWp | 2.045 | 15.512 | 1,62 |
| Königsbrunn | 09772163 | 28.400,0 kWp | 2.529 | 27.847 | 1,02 |

Plausibilität: Die Summe für Schwabmünchen stimmt genau mit dem normalen Abzug überein (2.045 Einheiten in Betrieb,
25.137,5 kWp; keine Einheit kam nur über die Postleitzahl dazu). Der Landkreis liegt weit über der Summe der drei
Städte (95.561 kWp). Die Wasserkraft geht mit 6 Einheiten, 2.760 kW und 11.404 MWh im Jahr in Rückblick und
Gedankenspiel ein; das entspricht rund 3.923 t vermiedenem CO₂ im Jahr.

Der Lauf war ohne Docker auf SQLite mit synthetischer Einstrahlung und synthetischen Deutschland-Werten; Solaranteil
und Prognoselinien in den Bildschirmfotos sind deshalb keine echten Werte.

## Ladesäulen live: Abgleich der Betreiber mit der Mobilithek (20.12.2026)

Phase 10, Schritt 1. Für jeden Betreiber aus dem Ladesäulenregister (Auszug vom 17.12.2026: 12 Betreiber, 35 Stationen,
54 Ladepunkte, davon 10 Schnellladepunkte) hat der Betreiber der Seite in der Mobilithek nach AFIR-Angeboten gesucht.
Die meisten Betreiber liefern nicht unter eigenem Namen, sondern über ihren Backend-Anbieter.

| Betreiber | Ladepunkte (schnell) | stat-Angebot | dyn-Angebot | Bündler | Lizenz | Abo |
|---|---|---|---|---|---|---|
| LEW Natur GmbH | 18 (4) | `AFIR-recharging-stat-vaylens GmbH` | `AFIR-recharging-dyn-vaylens GmbH` | vaylens GmbH | CC0 | offen |
| Georg Jos. Kaes GmbH | 10 | `Virta-AFIR-recharging-static` | `Virta-AFIR-recharging-dynamic` | Virta International GmbH | CC0 | offen |
| KreuterMedeleSchäfer GmbH & Co. KG | 6 (2) | nicht gefunden | nicht gefunden | reev | – | – |
| Torro GbR | 4 | unbekannt | unbekannt | unbekannt | – | – |
| Georg Haas GmbH & Co KG Automobile | 3 | `AFIR-recharging-stat-VolkswagenGroupCharging` | `AFIR-recharging-dyn-VolkswagenGroupCharging` | Volkswagen Group Charging | CC0 | offen |
| Autohaus Bunz e.K. | 3 | `AFIR-recharging-stat-VolkswagenGroupCharging` | `AFIR-recharging-dyn-VolkswagenGroupCharging` | Volkswagen Group Charging | CC0 | offen |
| HomE of Mobility GmbH | 2 | unbekannt | unbekannt | unbekannt | – | – |
| EWE Go GmbH | 2 (2) | `AFIR-recharging- stat-CPO EWE` | `AFIR-recharging- dyn-CPO EWE` | keiner (Anbieter: EWE) | CC0 | offen |
| Müller & Klöck GmbH | 2 | nicht gefunden | nicht gefunden | TotalEnergies | – | – |
| Präg Energiedienstleistungen GmbH & Co. KG | 2 (2) | `AFIR-recharging-stat-chargecloud-json` | `AFIR-recharging-dyn-chargecloud-json` | chargecloud GmbH | CC0 | offen |
| EDEKA Südbayern Handels Stiftung & Co KG | 1 | unbekannt | unbekannt | unbekannt | – | – |
| MOTOKULT – Einzelfirma | 1 | unbekannt | unbekannt | unbekannt | – | – |

Ergebnis:

- Mit Angebot: 6 Betreiber, 38 von 54 Ladepunkten (70 %), 8 von 10 Schnellladepunkten. Ohne Angebot bleiben
  KreuterMedeleSchäfer (2 Schnellladepunkte), Torro, HomE of Mobility, Müller & Klöck, EDEKA und MOTOKULT, zusammen
  16 Ladepunkte; sie bekommen „kein Live-Status“
- Fünf Angebote mit je einer statischen und einer dynamischen Publikation, also zehn Abos. Alle gefundenen Angebote
  stehen unter CC0; die Nutzungsbedingungen der Mobilithek selbst sind noch zu prüfen
- Die Angebote der Bündler decken ganz Deutschland ab. Der Import muss die Ladepunkte in Schwabmünchen herausfiltern
  (EVSE-ID bzw. Koordinaten) und mit Datenmengen rechnen, die weit über die 54 Ladepunkte hinausgehen; das ist bei der
  Wahl zwischen all-inkl-Cron und externem Worker (Schritt 3) zu berücksichtigen
- Ob Haas und Bunz wirklich im Angebot von Volkswagen Group Charging stecken und LEW Natur im Angebot von vaylens, zeigt
  sich erst an den Daten, über die EVSE-IDs
- Das Angebot von chargecloud heißt `…-json`; ob es DATEX II liefert oder ein eigenes JSON-Format, ist vor dem Bau des
  Parsers zu klären

## Ladesäulen live: MobiData BW statt eigener Mobilithek-Abos (20.12.2026)

Eigene Mobilithek-Abos hätten zehn Abos, Freigaben durch die Bündler, ein Maschinenzertifikat und bis zu fünf Parser
bedeutet, dazu bundesweite Datenmengen für 38 Ladepunkte. Die offene Ladesäulen-Datenbank OCPDB von MobiData BW
(`https://api.mobidata-bw.de/ocpdb`) bindet AFIR-Angebote aus der Mobilithek bereits ein und gibt sie ohne Konto,
Zertifikat und Abo heraus, für ganz Deutschland (110.684 Standorte am 20.12.2026).

Abfrage vom 20.12.2026 für `postal_code=86830` (25 Standorte):

| Quelle | Betreiber laut OCPDB | Ladepunkte | EVSE-IDs | im Register als |
|---|---|---|---|---|
| `datex2_ewe` | DE*EWE | 2 (schnell) | `DE*EWE*E012853S01*01/02` | EWE Go GmbH |
| `datex2_ecomovement` | reev GmbH | 6 | `DE*ONE*…` | vermutlich KreuterMedeleSchäfer (Bündler reev) |
| `datex2_ecomovement` | TotalEnergies | 2 | `DE*DES*E1004602*1/2` | vermutlich Müller & Klöck (Bündler TotalEnergies) |
| `datex2_ecomovement` | eCarUp AG | 7 (3 Standorte) | `CH*ECU…` | nicht im Auszug vom 17.12.2026 |
| `datex2_ecomovement` | BayWa Mobility Solutions GmbH | 4 | `DE*122*…` | nicht im Auszug vom 17.12.2026 |

Alle übrigen Standorte kommen aus `bnetza_api` (Ladesäulenregister, Status `STATIC`), darunter LEW Natur, Kaes, Haas,
Bunz, Präg, EDEKA, Torro, HomE of Mobility und MOTOKULT.

Quellen laut `/ocpdb/api/public/v1/sources`:

| Quelle | Lizenz | Namensnennung | Echtzeit zuletzt aktualisiert |
|---|---|---|---|
| `datex2_ecomovement` | CC BY 4.0 | Eco-Movement | 20.12.2026, 19:59 UTC |
| `datex2_ewe` | CC0 | EWE | 20.12.2026, 19:58 UTC |
| `bnetza_api` | CC BY 4.0 | Bundesnetzagentur | keine Echtzeit |

Entscheidung:

- MobiData BW ist die Quelle für den Live-Status. Ein offener Abruf, gefiltert auf Schwabmünchen, alle 5–15 Minuten;
  das schafft ein all-inkl-Cron ohne Client-Zertifikat
- Live-Status damit für 21 Ladepunkte, darunter die Schnellladepunkte von EWE und reev. LEW Natur (18 Ladepunkte, davon
  4 schnell) und Kaes (10) bleiben vorerst ohne Live-Status, ebenso Haas, Bunz und Präg
- `last_updated` je Ladepunkt ist der Zeitpunkt der letzten Statusänderung: Die Quellen meldeten am 20.12.2026 kurz
  vor 20 Uhr UTC einen Echtzeit-Abgleich, während viele Ladepunkte seit dem 18.12.2026 unverändert `AVAILABLE` waren
- Eigene Mobilithek-Abos für vaylens, Virta, Volkswagen Group Charging und chargecloud bleiben eine Option für später
- Die von MobiData BW empfohlenen OCPI-3.0-Endpunkte gehen ohne Token (`/ocpdb/api/ocpi/3.0/evses`: HTTP 200 am
  21.12.2026)
- Die OCPI-3.0-Endpunkte filtern nach Umkreis (`lat`, `lon`, `radius` in Metern) und `postal_code`: ohne Filter
  110.707 Standorte, mit `postal_code=86830` 25, im Umkreis von 5 km 33 (21.12.2026)
- Nutzungsbedingungen (geprüft vom Betreiber am 21.12.2026): MobiData BW regelt sie je Datensatz. Der Datensatz
  „Gebündelte Daten E-Ladesäulen Baden-Württemberg“ steht laut Katalogeintrag in der Mobilithek (übernommen von
  `https://www.mobidata-bw.de/dataset/e-ladesaulen`) unter der Datenlizenz Deutschland – Namensnennung 2.0
  (dl-by-de/2.0): frei nutzbar, auch kommerziell, mit Quellenangabe. Zusätzlich gelten die Lizenzen der Quellen
  (Eco-Movement CC BY 4.0, EWE CC0). Quellenvermerk: „Ladesäulen-Status: MobiData BW (OCPDB), Datenlizenz Deutschland –
  Namensnennung 2.0; Eco-Movement, CC BY 4.0; EWE, CC0“; den genauen Wortlaut auf der Seite von MobiData BW nachsehen
- Eine ältere Nutzungsvereinbarung für Schnittstellen von MobiData BW verbietet Serienabfragen, also den systematischen
  Abruf der Daten oder wesentlicher Teile davon; ob sie für die OCPDB noch gilt, ist nicht geprüft. Unser Abruf holt nur
  die rund 33 Standorte im Umkreis von 5 km, nicht den Datenbestand
- Abrufintervall: 10 Minuten (Entscheidung des Betreibers am 21.12.2026)
- Endpunkt (21.12.2026, nach dem ersten Lauf auf dem Server): Der Import nutzt `/ocpdb/api/public/v1/locations` statt
  `/ocpdb/api/ocpi/3.0/locations`. In der OCPI-3.0-Antwort hängen die Ladepunkte nicht am Standort (`evses`), sondern
  verschachtelt unter `charging_pool`; der erste Lauf meldete deshalb „0 live charge points“. `public/v1` liefert
  dieselben Felder mit `evses` am Standort und filtert ebenso nach Umkreis. Standorte einer Live-Quelle ohne `evses`
  zählen seitdem als „skipped“, damit ein geändertes Format nicht als Erfolg mit 0 Ladepunkten durchgeht
- Zuordnung (21.12.2026): Ein Live-Punkt gehört zum nächsten Register-Standort im Umkreis von 50 m, sonst zum nächsten
  mit gleicher Adresse im Umkreis von 150 m (`app.charging.live_address_match_m`). Anlass: TotalEnergies bei Müller &
  Klöck, Siemensstr. 25, liegt in den Live-Daten 54 m neben dem Register-Standort. Einen größeren Umkreis ohne
  Adressvergleich haben wir verworfen, weil dann Live-Standorte ohne Register-Eintrag (eCarUp, BayWa) an benachbarte
  Register-Standorte geraten könnten
- Quelle `datex2_chargecloud` dazu (21.12.2026): Der Abgleich vom 20.12.2026 lief über `postal_code=86830` und hat
  Präg in Langerringen (86853) deshalb nur aus dem Register gesehen. Im Umkreis von 5 km liefert die OCPDB den Standort
  „Präg Strom & Gas“, Am Römergut 2, aus `datex2_chargecloud` mit neun Ladepunkten (`DE*PSG*E00134…E00138`), auf
  denselben Koordinaten wie der Register-Standort von Präg Energiedienstleistungen. Lizenz der Quelle laut
  `/ocpdb/api/public/v1/sources`: CC0, keine Namensnennung verlangt. Das Register führt dort nur die zwei
  Schnellladepunkte; die sieben 22-kW-Punkte hängen am selben Standort. Ihr `last_updated` steht auf dem 18.08.2026,
  also seit vier Monaten keine Statusänderung: beobachten, ob die Quelle diese Punkte wirklich aktualisiert
- Mehrere Register-Standorte an einer Adresse (21.12.2026): KreuterMedeleSchäfer steht im Register mit einem
  Schnelllade- und zwei Normalstandorten (je zwei Ladepunkte), in den Live-Daten als ein reev-Standort mit sechs
  Punkten. Bisher hingen alle sechs am nächsten Standort, die beiden anderen zeigten „kein Live-Status“. Jetzt geht
  ein Live-Punkt an einen Standort gleicher Adresse und gleicher Art (schnell über `app.charging.live_fast_kw`), der
  noch einen Ladepunkt frei hat; die Punkte werden dafür nach EVSE-ID sortiert, damit die Verteilung von Lauf zu Lauf
  gleich bleibt. Welcher 22-kW-Punkt an welcher der beiden Normalsäulen hängt, geben die Daten nicht her; die
  Aufteilung ist insoweit willkürlich
- Die OCPDB bindet vaylens, Virta und Volkswagen Group Charging weiterhin nicht ein (Quellenliste vom 21.12.2026);
  LEW Natur, Kaes, Haas und Bunz bleiben ohne Live-Status

## Ladesäulen: Auslastung (21.12.2026)

Schritt 5 der Phase 10. Entwurf: `docs/superpowers/specs/2026-12-21-charging-usage-design.md`.

- **Formeln:** Auslastung = belegt ÷ (frei + belegt). Verfügbarkeit = (frei + belegt) ÷ (frei + belegt + außer
  Betrieb). Zeiten mit Status „unbekannt“ zählen in keiner der beiden Formeln mit
- **Raster:** Der Status kommt alle 10 Minuten. Ein Ladevorgang, der zwischen zwei Abrufen beginnt und endet, fehlt;
  die Zahlen sind deshalb Näherungen und stehen so auf `/methodik`
- **Aggregate statt Rohdaten:** Nach jedem Abruf rechnet der Import die abgeschlossenen Tage in Stundenwerte je
  Standort um (`charging_usage_hour`: Sekunden frei, belegt, außer Betrieb je Tag und Stunde, Ortszeit, mit den
  Tagen der Zeitumstellung). Höchstens 14 Tage mit Daten je Lauf; Tage ohne Daten zählen nicht mit, sonst bliebe die
  Auswertung nach 14 leeren Tagen in Folge stehen. Scheitert das Aggregieren, bleibt der Live-Status davon
  unberührt; der Lauf vermerkt es
- **Rohdaten:** Die Statushistorie wird nach 90 Tagen gelöscht. Die jüngste Zeile je Ladepunkt bleibt auch dann,
  sonst wäre der Status eines Ladepunkts, der sich lange nicht ändert, für die Auswertung unbekannt
- **Fenster:** 90 Tage bis gestern (`app.charging.usage_window_days`). Der laufende Tag fehlt
- **Schwelle:** veröffentlicht wird erst ab 14 Tagen Daten (`app.charging.usage_min_days`); vorher nennt die Karte
  das Datum, ab dem die Auswertung erscheint. Dieselbe Schwelle gilt je Standort und je Gruppe (Schnell, Normal):
  Ein einzelner Standort mit wenigen Tagen erschiene sonst als Wert seiner Gruppe
- **Nur aggregiert:** Die API liefert Mittelwerte je Tageszeit für Schnell- und Normalladepunkte und je Standort
  zwei Prozentwerte. Einzelne Tage, Ladepunkte oder Ladevorgänge gibt sie nicht heraus
- **Keine Standorte nur aus den Live-Daten:** eCarUp, BayWa und Würth stehen nicht im Ladesäulenregister, darunter
  Wallboxen an Wohnadressen. Für sie gibt es keine Auswertung je Standort
- **Zuordnung:** Ein Register-Standort kann mehr Live-Ladepunkte haben, als das Register nennt (Präg: 9 statt 2). Die
  Zuordnung bleibt, wie sie ist; nur die Zählung „Live-Status für X von Y Ladepunkten“ nimmt je Standort die größere
  Zahl
- **Farbe:** Die Linie der Schnellladepunkte nutzt den neuen Token `usage-fast` (hell `#5e8a1a`, dunkel `#8aab35`).
  Das Sonnengrün `#abc950` hat als Linie auf Weiß nur einen Kontrast von 1,87:1. Die Normalladepunkte sind zusätzlich
  gestrichelt, damit die Linien nicht allein an der Farbe hängen

## Ladesäulen: Ad-hoc-Preis (21.12.2026)

Geprüft vom Betreiber am 21.12.2026, weil die Sandbox `api.mobidata-bw.de` nicht erreicht.

- `/ocpdb/api/ocpi/3.0/tariff-associations` ordnet Tarife den Ladepunkten zu (`tariff_id`, `audience`,
  `evses[].evse_uid`). Es gibt keinen Filter nach Ort; die Antwort hat 17 Seiten. `/ocpdb/api/ocpi/3.0/tariffs/<id>`
  liefert den Tarif
- Schnelle Abrufe hintereinander beantwortet die OCPDB mit HTTP 429
- Ergebnis: 31 Live-Ladepunkte im Umkreis, 22 mit Ad-hoc-Tarif

| Betreiber | Ladepunkte | Energiepreis je kWh | Steuer | Anmerkung |
|---|---|---|---|---|
| BayWa Mobility Solutions | 4 | 1,01 € netto | 19 % | |
| Würth | 1 | 0,44 € netto | 19 % | |
| TotalEnergies | 2 | 0,66 € netto | 19 % | |
| reev | 6 | 0,8403 € netto | 19 % | Stand des Tarifs: 13.01.2025 |
| Präg (chargecloud) | 7 und 2 | 0,56 € und 0,57 € | nicht angegeben | mit Zeitbestandteilen |

Entscheidung:

- **Abruf in GitHub Actions**, einmal in der Woche (`import-ladetarife.yml`, sonntags 03:30 UTC): 17 Seiten mit
  Pausen von 3 Sekunden und Wartezeiten nach HTTP 429 passen nicht in einen Cron-Aufruf bei all-inkl. Die Action
  schickt nur die Tarife der Live-Ladepunkte an `POST /api/internal/import/charging-tariffs` (Token)
- **Nur `AD_HOC_PAYMENT`**, nur der Energiepreis. Preise ≤ 0 oder über 5 €/kWh verwirft der Import
- **Netto und brutto:** Eco-Movement liefert netto mit Steuersatz (`"19"` oder `"0.19"`). Angezeigt wird der
  Bruttopreis, dahinter Netto und Steuersatz: „Ad-hoc: 0,79 €/kWh (0,66 € netto + 19 % MwSt.)“. Fehlt die
  Steuerangabe (chargecloud), steht der Preis wie geliefert da, mit „Steuer nicht angegeben“
- **Zeitgebühren nur als Hinweis:** Die Zeitbestandteile bei chargecloud lassen sich nicht eindeutig lesen (Preis je
  Stunde oder je Minute, ab wann). Es steht nur „zuzüglich Zeitgebühr laut Betreiber“ da, kein Betrag
- **Altersgrenze:** Tarife, deren Stand älter als zwölf Monate ist (`app.charging.tariff_max_age_months`), liefert
  die API nicht aus. Der Tarif von reev (Stand 13.01.2025) ist damit zu alt und wird nicht gezeigt; Preise stehen also an 16 der 22 Ladepunkte
- **Unvollständige Liste:** Fehlt eine Seite der Zuordnungen oder hat sie keine Einträge, bricht die Extraktion ab.
  Der Import ersetzt den ganzen Bestand; eine halbe Liste würde die übrigen Preise löschen
- **Leere Lieferung:** Findet die Extraktion keinen Tarif, bricht sie ab und der Bestand bleibt. Eine leere
  Lieferung nimmt der Import nie an
- Jede Preiszeile nennt Stand, Quelle und „ohne Gewähr“; verbindlich ist der Preis an der Ladesäule
- Der Preis hängt nicht am 10-Minuten-Abruf und steht auch da, wenn der Live-Status veraltet ist

## Nachbargemeinden im Vergleich pro Kopf (21.12.2026)

Die Karte „Sonnenstrom pro Kopf“ zeigt neben Schwabmünchen, Bobingen, Königsbrunn und dem Landkreis Augsburg neun
weitere Gemeinden. Kein eigener Entwurf: Der Vergleich war seit Phase 13 über `app.comparison.areas` einstellbar, es
kamen Config-Einträge, das Feld `district` in `GET /api/comparison` und die Rangliste in der Karte dazu.

### Entscheidungen des Betreibers

| Frage | Entscheidung | Grund |
|---|---|---|
| Welche Gemeinden? | Lechfeld (Graben, Untermeitingen, Klosterlechfeld, Kleinaitingen, Oberottmarshausen) und die direkten Nachbarn (Großaitingen, Graben, Untermeitingen, Langerringen, Hiltenfingen, Scherstetten) | Beide Gruppen zusammen statt nur einer; der ganze Landkreis mit 46 Gemeinden wäre eine eigene Seite |
| Wie passen 13 Zeilen auf die Startseite? | Rangliste, zugeklappt sechs Zeilen mit der eigenen Stadt, der Rest zum Aufklappen | Die Karte bleibt kurz; die Tabelle unter der Karte nennt immer alle Gebiete |
| Wo steht der Landkreis? | Ohne Rang unter einer Trennlinie | Er ist die Summe über seine Gemeinden und kein Nachbar |

Nicht aufgenommen: Obermeitingen gehört zum Lechfeld, liegt aber im Landkreis Landsberg am Lech; der Vergleich bleibt
im Landkreis Augsburg, damit der Landkreis alle Zeilen enthält.

### Quellen

- **Nachbargemeinden:** Wikipedia-Artikel „Schwabmünchen“ (über einen Suchtreffer auf eine ältere Fassung gelesen,
  die Seite selbst war aus der Sandbox nicht erreichbar): Großaitingen, Graben, Untermeitingen, Langerringen,
  Hiltenfingen, Scherstetten.
- **Gemeindeschlüssel:** aus Verzeichnissen und dem Regionalschlüssel des Zensus 2022, danach gegen den
  MaStR-Gesamtdatenexport vom 17.12.2026 geprüft: Unter jedem der neun Schlüssel stehen dort Einheiten mit genau
  diesem Gemeindenamen.
- **Einwohnerzahlen vorläufig** (Stand 31.12.2025): citypopulation.de und gemeindeverzeichnis.de nennen dieselben neun
  Werte; citypopulation.de bezeichnet die Spalte 2025 als Schätzung. Der Betreiber liest sie gegen den Bericht
  A1210C 202500 des Bayerischen Landesamts für Statistik (Schritt in `docs/PLAN.md`, Phase 14).

### Echte Zahlen aus dem MaStR-Gesamtdatenexport vom 17.12.2026

PV-Einheiten in Betrieb, zugeordnet nur über den Gemeindeschlüssel:

| Rang | Gebiet | Schlüssel | Leistung | Einheiten | Einwohner (vorläufig) | kWp je Einwohner |
|---|---|---|---|---|---|---|
| 1 | Kleinaitingen | 09772160 | 20.918,9 kWp | 254 | 1.267 | 16,51 |
| 2 | Langerringen | 09772170 | 48.321,9 kWp | 1.050 | 4.185 | 11,55 |
| 3 | Graben | 09772149 | 17.127,4 kWp | 745 | 4.040 | 4,24 |
| 4 | Hiltenfingen | 09772157 | 4.996,4 kWp | 351 | 1.666 | 3,00 |
| 5 | Oberottmarshausen | 09772186 | 5.183,7 kWp | 377 | 1.775 | 2,92 |
| 6 | Scherstetten | 09772197 | 2.919,3 kWp | 283 | 1.103 | 2,65 |
| 7 | Bobingen | 09772125 | 42.023,5 kWp | 2.299 | 18.108 | 2,32 |
| 8 | Großaitingen | 09772151 | 11.944,9 kWp | 1.078 | 5.314 | 2,25 |
| 9 | Schwabmünchen | 09772200 | 25.137,5 kWp | 2.045 | 15.512 | 1,62 |
| 10 | Untermeitingen | 09772209 | 11.913,7 kWp | 1.149 | 7.785 | 1,53 |
| 11 | Klosterlechfeld | 09772162 | 3.608,7 kWp | 445 | 3.045 | 1,19 |
| 12 | Königsbrunn | 09772163 | 28.400,0 kWp | 2.529 | 27.847 | 1,02 |
| – | Landkreis Augsburg | 09772 | 632.920,0 kWp | 36.077 | 263.381 | 2,40 |

### Was auffällt

- **Schwabmünchen steht auf Platz 9 von 12** und unter dem Landkreis. Zugeklappt zeigt die Karte deshalb die Plätze 1
  bis 5 und Schwabmünchen mit der Rangnummer 9.
- **Kleinaitingen und Langerringen liegen weit vorn.** In Kleinaitingen kommen auf 254 Einheiten 20,9 MW, im Schnitt
  rund 82 kWp je Einheit; das spricht für wenige sehr große Anlagen in einer kleinen Gemeinde. Die Balken beziehen
  sich auf den größten Wert, alle anderen Zeilen sind dadurch kurz (Schwabmünchen rund 10 % der Breite). Die Skala
  bleibt linear und ungekappt; `/methodik#vergleich` nennt den Effekt.

## Phase 15: Auswertungen, Auffindbarkeit und Prüfungen im Browser (21.12.2026)

### Prognosegüte: Was verglichen wird

- Verglichen wird je Tag die Erzeugung, die sich allein aus dem Wettermodell ergeben hätte, mit dem Wert nach der
  Satellitenkorrektur. „Wettermodell“ ist der letzte Wert vor der Korrektur, also die Prognose desselben Tages
  (Nowcast), keine Vortagesprognose. Eine Vortagesprognose müsste eigens gespeichert werden; das war nicht gefragt.
- Bisher überschrieb die Korrektur den Modellwert. `GenerationEstimate::keepModel()` hebt ihn jetzt beim ersten
  Überschreiben auf (`model_kw`); spätere Korrekturen derselben Viertelstunde lassen ihn stehen.
- Je Tag: Modellenergie = Modellwert der korrigierten Viertelstunden plus Wert der unkorrigierten. Sie ist leer, wenn
  der Tag gar nicht korrigiert wurde oder eine korrigierte Viertelstunde keinen Modellwert hat (alle Tage vor dem
  Deploy). Solche Tage fehlen in der Auswertung, statt sie mit Abweichung 0 zu zeigen.
- Die Zusammenfassung ist nach Ertrag gewichtet (Σ Abweichung ÷ Σ Satellit). Ein ungewichtetes Mittel der
  Tagesprozente würde von trüben Wintertagen mit wenigen kWh beherrscht.
- Grenze: Der Satellit ist der Maßstab, keine Messung an den Anlagen. Beide Seiten teilen Anlagendaten und
  Performance Ratio; der Vergleich bewertet nur die Einstrahlung. So steht es auch auf `/methodik`.
- Fenster: 30 Tage (`app.accuracy.window_days`), die letzten zwei Tage fehlen (`app.accuracy.settle_days`), weil die
  Satellitendaten zwei Tage zurück nachgeliefert werden.

### Ende der EEG-Förderung

- Förderende = 31.12. des Jahres Inbetriebnahme + 20 (`app.eeg.funding_years`); Anlagen von vor dem EEG zählen ab
  2000 (`app.eeg.start_year`).
- Gerechnet wird mit dem Inbetriebnahmedatum der Einheit, das schon in der Datenbank steht. Das EEG-Inbetriebnahmedatum
  und die Art der Vergütung stehen im MaStR in eigenen Tabellen (`AnlagenEegSolar`), die der Extraktor nicht liest.
  Ob eine Anlage wirklich gefördert wird, bleibt deshalb offen; die Karte und `/methodik` sagen das.
- Balkonkraftwerke fehlen (meist Einspeisung ohne Vergütung). Nur Anlagen in Betrieb, nur Summen je Jahr, wie beim
  Ausbau-Diagramm.
- Mit dem Export vom 17.12.2026 (lokal gerechnet): bis Ende 2025 ausgelaufen rund 870 kWp, 2026 bis 2030 zusammen rund
  5,3 MWp, stärkste Jahre 2043 und 2044 (Zubau 2023 und 2024).

### Ausrichtung und Tageskurve

- Gruppen aus der Hauptausrichtung des Registers: Süd; Südost und Südwest; Ost, West und Ost-West; Nord und
  nachgeführt; ohne Angabe. Mit dem Export vom 17.12.2026: Süd 58,8 %, Südost/Südwest 12,4 %, Ost/West/Ost-West
  24,5 %, Nord 2,0 %, ohne Angabe 2,4 % der Leistung.
- Die Tageskurve kommt aus einem einfachen Klarhimmel-Modell (`App\Estimation\ClearSkyIrradiance`, bisher nur für die
  Dev-Fixtures genutzt und deshalb aus `DataFixtures` verschoben). Echte Einstrahlung je Modulfläche wird nicht
  gespeichert, nur die Summe; für einen Vergleich der Form reicht das Modell. Beide Kurven sind auf die Spitze der
  Südausrichtung bezogen, absolute Werte zeigt die Karte nicht.
- Vergleichstag 21. Juni (`app.orientation.reference_day`), Bezug Süd mit der Fallback-Neigung der Schätzung (30°).
- „Breite“ = Zeit mit mindestens der Hälfte der eigenen Spitze, in Viertelstunden gezählt.

### Sitemap und Vorschaubilder

- Die Sitemap entsteht aus den Routen von `FrontendController::page`, ohne `/widget`, `/kiosk` und ohne Routen mit
  Platzhalter (`/rueckblick/{year}`). Neue Seiten erscheinen damit von selbst.
- `public/robots.txt` ist statisch und nennt die Sitemap mit fester Domain `https://singoldstrom.de`.
- Vorschaubilder sind eingecheckte PNG (je rund 35 kB), gerendert aus `frontend/og/og-image.html` mit Texten aus
  `frontend/og/pages.json`. Kein Rendern zur Laufzeit: Der Hoster hat kein Chromium, und die Texte ändern sich selten.
  Ein Test prüft, dass jede Seite auf ein vorhandenes Bild zeigt und zu jedem Eintrag genau ein Bild existiert.

### Playwright und Lighthouse: Testserver statt PHP

- Beide laufen gegen `frontend/e2e/server.mjs`: Vite-Build aus `frontend/e2e/.build`, HTML-Hülle wie
  `templates/app.html.twig`, API-Antworten aus den Fixtures der Vitest-Tests, leere Kartenkacheln.
- Warum nicht gegen Symfony: Dafür bräuchte der Node-Container PHP und eine Datenbank mit festem Datenstand, und Seiten
  wie `/netz` riefen über das Backend fremde Dienste auf. So sind die Läufe schnell (12 s für 50 Tests) und
  wiederholbar. Preis: Die Tests prüfen das Frontend, nicht das Zusammenspiel mit dem Backend, und die Hülle ist
  nachgebaut. Die Verträge der API decken weiter PHPUnit und die Typen in `frontend/src/api/types.ts` ab.
- Im Docker-Image (Alpine) nutzt Playwright das Chromium des Systems (`CHROME_PATH`), weil Playwright für musl keinen
  Browser liefert. In der CI lädt `npx playwright install --with-deps chromium` den eigenen.
- Lighthouse CI lädt nichts hoch (`upload.target: filesystem`), die Berichte liegen in `frontend/.lighthouseci/report`.
- Messung am 21.12.2026 in der Sandbox (mobil, drei Läufe je Seite): Barrierefreiheit und Best Practices 100 auf allen
  vier Seiten; Performance 82 (Start), 76 (`/ladesaeulen`), 56 bis 80 (`/netz`), 100 (`/methodik`); LCP 0,9 s;
  Skripte 388 kB, mit nachgeladenen Charts bis 1,1 MB Seitengewicht.
- Die Performance-Grenze steht bewusst niedrig (50, `/methodik` 90): Der Wert hängt an der Rechenzeit des Runners, und
  eine rote CI blockiert den Deploy. Scharf sind dafür die Werte, die kaum schwanken: LCP, Seitengewicht und CLS.
- CLS ist der schwache Punkt (0,28 / 0,73 / 0,45 / 0,05). Die Grenzen je Seite halten den heutigen Stand fest, damit
  es nicht schlechter wird; das Senken steht als offener Punkt in `docs/PLAN.md`, Phase 15.
  Erledigt am 21.12.2026, siehe „Layout-Verschiebungen“ unten.

### Layout-Verschiebungen (21.12.2026)

Gemessen mit Lighthouse (Mobil) gegen den Testserver, Median aus drei Läufen:

| Seite          | CLS vorher | CLS nachher |
|----------------|-----------:|------------:|
| `/`            |       0,28 |        0,01 |
| `/ladesaeulen` |       0,73 |       0,002 |
| `/netz`        |       0,45 |       0,001 |
| `/methodik`    |       0,05 |        0,00 |

Zwei Ursachen, zwei Mittel:

- **Daten kommen nach dem ersten Bild.** Was mit den Daten erscheint, bekommt vorher einen Platzhalter in Endgröße:
  die Kennzahlenreihe (Kacheln mit Strich, auch auf `/ladesaeulen`), die Textzeilen der Live-Kachel (unsichtbare
  Beispielsätze, die umbrechen wie die echten), die Werte der kleinen Kacheln, „Karte und Liste“ (Mindesthöhe), der
  Tacho der Netzfrequenz (ohne Nadel), Balken und Legende des Strommix, der Preiskalender (Mindesthöhe).
- **Schriftwechsel.** Bis Prompt und Nunito Sans geladen sind, zeigt der Browser eine Ersatzschrift; war sie breiter,
  brach der Text beim Wechsel neu um (0,07 bis 0,2 je Seite). `app.css` definiert dafür „Prompt Fallback“ und „Nunito
  Sans Fallback“: Arial (unter Linux Liberation Sans) mit `size-adjust` je Schnitt, gemessen als Breite des Webfonts
  durch Breite von Arial bei gleichem Text.

Grenzen:

- Die Textzeilen der Live-Kachel (Eigenversorgung, Solaranteil, Umrechnung, CO₂) und ihre Platzhalter sind am
  01.01.2027 entfallen (siehe „Oberfläche entschlackt“); es bleiben die Platzhalter in den vier Kacheln.
- Der Knopf „Jetzt grün laden“ in der Live-Kachel ist am 01.01.2027 entfallen (siehe „Oberfläche entschlackt“); damit
  entfällt auch seine Verschiebung um 60 px auf Tablet und Desktop.
- Android kennt kein Arial; dort bleibt die Systemschrift ohne Anpassung, der Schriftwechsel verschiebt weiter leicht.
- Der Platzhalter des Strommix rechnet mit sieben Gruppen (`app.grid.mix_groups`); wer dort Gruppen ändert, zieht
  `SKELETON_GROUPS` in `PowerMixCard.tsx` nach.

**LCP der Startseite:** Vorher war der feste Erklärsatz der Live-Kachel das größte Element; er steht mit dem ersten
Bild. Jetzt ist es der Satz zum Solaranteil, der erst mit den API-Daten kommt (Textfläche 26.390 gegen 22.044 px²).
Lighthouse rechnet dafür im simulierten langsamen Mobilnetz 4,7 bis 4,9 s statt bisher unter 2,5 s. Kein Inhalt
erscheint später als vorher, Lighthouse misst ein anderes Element. Die LCP-Grenze steht deshalb für die Startseite bei
5,5 s (Entscheidung des Betreibers am 21.12.2026), für die übrigen Seiten weiter bei 2,5 s. Die Abhilfe (Kerndaten in
die HTML-Hülle einbetten) steht in `docs/PLAN.md`, Phase 15.

**Erledigt am 21.12.2026:** `FrontendController` bettet für die Startseite die Antworten von `/api/summary`,
`/api/solar-share` und `/api/meta` in die Hülle ein (`App\Api\InitialData`, Schlüssel ist die Adresse). `useApi` beginnt
mit diesen Daten und lädt sofort nach, weil die Hülle bis zu 5 Minuten aus dem Cache kommen kann. Eine eingebettete
Antwort gilt nur für den ersten Aufruf: Nach dem ersten frischen Abruf oder dem Verlassen der Ansicht ist sie verworfen,
damit die Rückkehr zur Startseite nicht kurz alte Zahlen zeigt. Wirft ein Provider, wird das protokolliert und die Hülle
kommt ohne Daten. `<` und `&` sind im JSON als `\u003C` und `\u0026` kodiert, damit kein `</script>` das Element beendet.
Messung (Lighthouse mobil, Testserver mit festen Daten): LCP 1,05 s statt 4,8 s, CLS unverändert 0,01. Die Grenze
steht wieder für alle Seiten bei 2,5 s. Preis: Die Hülle der Startseite fragt jetzt die Datenbank ab; die Antwortzeit
auf all-inkl ist nicht gemessen.

## Phase 16: Speicher im Detail und Monatsbericht

### Batteriespeicher im Detail (21.12.2026)

Geprüft am gefilterten Export vom 17.12.2026 (908 Speicher, 2.071 Solaranlagen):

- **Kein Anteil „Anlagen mit Speicher“.** Nur 487 von 908 Speichern tragen im MaStR die Nummer ihrer Solaranlage. Ein
  Anteil aus dieser Verknüpfung läge deutlich zu niedrig. Die Karte zeigt stattdessen **neue Speicher je 100 neue
  Solaranlagen** desselben Inbetriebnahmejahrs und nennt den Anteil der verknüpften Speicher im Erklärtext.
- **Der Wert liegt über 100**, wenn Speicher nachgerüstet werden: 2023 80, 2024 88, 2025 132, 2026 112. Das ist richtig
  gerechnet und steht so im Erklärtext.
- **Balkonkraftwerke** zählen bei den Solaranlagen nicht mit; sie kommen selten mit Speicher und würden das Verhältnis
  seit 2023 stark drücken.
- **Median statt Mittelwert** für die typische Größe. 2022 ergibt der Mittelwert 263,9 kWh, weil ein Großspeicher den
  Schnitt zieht; der Median bleibt beim Hausspeicher.
- **Gruppengröße:** Der Median erscheint erst ab `app.mastr.ticker_min_group` (3) Speichern mit Kapazitätsangabe, wie
  die Leistung der Balkonkraftwerke. Speicher ohne Kapazität zählen als Speicher, aber nicht in den Median.
- **Gruppengrenze auch im Ausbau je Jahr** (21.12.2026, Entscheidung des Betreibers): `GET /api/buildout` nannte
  `addedStorageKwh` je Jahr ohne Grenze; in Jahren mit einem einzigen Speicher (2004, 2013) war das dessen Kapazität.
  Jetzt gilt (`App\Api\StorageBuildout`): Der Zubau erscheint erst ab drei neuen Speichern im Jahr. Die Summe
  (`cumulativeStorageKwh`) erscheint erst, wenn seit dem letzten genannten Wert mindestens drei Speicher dazu- oder
  weggekommen sind, sonst ließe sich der einzelne Speicher aus der Differenz zweier Jahre ablesen. Aus demselben Grund
  fehlt der Zubau in dem Jahr, in dem die Summe wieder erscheint, und in Jahren, in denen ein oder zwei Speicher
  stillgelegt wurden. Im echten Export: Summe leer von 2004 bis 2013, Zubau 2014 leer, ab 2015 alles da. Betroffen
  sind auch die Zeile „Neue Speicher“ im Jahresrückblick und die Spalten in `zubau.csv`; dort steht dann „–“ bzw. ein
  leeres Feld.
- **Grenze dieser Regel:** Sie gilt innerhalb einer Antwort. Wer die Gesamtsumme von Woche zu Woche vergleicht, sieht
  weiterhin, was ein Import dazugebracht hat.
- **Dieselbe Grenze für die Solarleistung je Jahr** (21.12.2026, Entscheidung des Betreibers): `addedKwp` und
  `cumulativeKwp` folgen derselben Regel, jetzt gemeinsam in `App\Api\GroupedYears`. Anzahlen (`addedUnits`,
  `cumulativeUnits`) stehen immer da. Im echten Export sind nur die Jahre vor 2001 betroffen: je eine Anlage mit
  Inbetriebnahme 1947 und 1988, vier im Jahr 2000. Die Summe fehlt bis 1999, der Zubau 1947, 1988 und 2000. Das
  Ausbau-Diagramm beginnt 2005 und ändert sich nicht.
- **Folge für den Jahresanfang:** Solange im laufenden Jahr erst ein oder zwei Anlagen gemeldet sind, fehlen Zubau
  und Summe dieses Jahres; im Diagramm fehlt dann der letzte Balken, die Beschreibung nennt die letzte bekannte Summe.
  Die Kennzahl „Installierte PV-Leistung“ aus `/api/summary` bleibt davon unberührt.

### Monatsbericht (21.12.2026)

- **Quelle sind die Tageswerte des Dashboards** (`daily_generation`, mit Satellitenkorrektur), nicht das Referenzjahr.
  Nur so gibt es einen Bericht für den laufenden und den gerade beendeten Monat; das Referenzjahr entsteht erst im
  Januar des Folgejahres. Folge: Die Berichte beginnen mit dem ersten gespeicherten Tag (Dezember 2026).
- **Der heutige Tag zählt nicht mit.** `daily_generation` enthält ihn schon mit dem Stand bis jetzt; ein Monat gilt als
  vollständig, wenn jeder seiner Tage abgeschlossen vorliegt.
- **Vorjahresmonat aus dem Referenzjahr** (`ReviewProvider::monthKwh`). Das ist ein anderer Rechenweg
  (Wetterarchiv, ohne Satellitenkorrektur). Die Seite nennt das beim Wert. Eine Prozentzahl gibt es nur für
  vollständige Monate; beim laufenden Monat steht der Vorjahreswert ohne Vergleich daneben.
- **Zubau nach Inbetriebnahmedatum, Leistung und Kapazität erst ab drei Anlagen.** Ein Monat hat oft nur ein oder zwei
  neue Anlagen; ohne die Grenze wäre die Größe einer einzelnen Anlage samt Monat ablesbar. Die Anzahl bleibt sichtbar.
- **Marktwert:** Summe der `market_day`-Zeilen des Monats bis gestern. Fehlen Preise für einzelne Tage, sagt die Seite,
  für wie viele Tage sie vorliegen.
- **Adresse:** `/rueckblick/{jahr}/{monat}`, mit dem Vorschaubild des Jahresrückblicks. Die Monatsseiten stehen nicht
  in der Sitemap (Routen mit Platzhaltern bleiben draußen); sie sind über `/rueckblick` verlinkt.
- **Nicht geprüft:** echte Tageswerte. In der Sandbox liefen die Tests mit eingesetzten Zeilen gegen SQLite.

## Ladesäulen live: mögliche doppelte Standorte geprüft (29.12.2026)

Anlass: SingoldLive zählt die freien Ladepunkte aus `/api/live` zusammen. In der Antwort vom 26.12.2026 standen fünf
Standorte nur aus den Live-Daten (`live-…`), von denen vier nach Name, Lage und Leistung wie Doppelungen aussahen.
Geprüft an der Rohantwort der OCPDB vom 29.12.2026 (`/ocpdb/api/public/v1/locations`, Umkreis 5 km, 31 Standorte,
davon 9 aus Live-Quellen mit 31 Ladepunkten); die Standort-IDs sind dieselben wie am 26.12.2026.

- **Kein Fall ist doppelt, die Summe freier Ladepunkte stimmt.** Zusammengeführt wird nichts; Antwortform und
  Kennungen bleiben, wie sie sind
- `live-323310` und `live-343051` (beide Augsburger Straße, je drei Ladepunkte mit 11 kW): zwei Standorte desselben
  Betreibers mit verschiedener `original_id`, 17 m auseinander, sechs verschiedene EVSE-IDs. Am 29.12.2026 luden an
  einem zwei von drei Punkten, am anderen waren alle drei frei: getrennte Hardware
- `live-318621` (Augsburger Straße, 22 kW) und Register-Standort `1036124`: anderer Betreiber, andere Hausnummer, 73 m
  auseinander; der Live-Standort liegt 25 m neben `live-323310` und gehört zum selben Betreiber. Das Register führt für
  `1036123` und `1036124` keine EVSE-ID (in der OCPDB nur die Platzhalter `BNETZA*<Kennung>*<n>`), ein Beweis über
  die ID ist deshalb nicht möglich
- `live-329552` (Am Römergut, 22 kW Steckdose) und Register-Standort `1074997` (11 kW, festes Kabel): gleiche Adresse,
  aber anderer Betreiber, andere Leistung und Steckerart, 153 m auseinander und damit knapp über
  `app.charging.live_address_match_m`. Ob es dieselbe Säule ist, geben die Daten nicht her. Die Grenze bleibt bei
  150 m: Sie anzuheben hieße, bei abweichendem Betreiber nach Nähe und Adresse zuzuordnen
- `live-392407` (Landsberger Straße, vier Ladepunkte mit 22 kW): kein Register-Standort an der Adresse, der nächste
  liegt 906 m entfernt
- **Warum die Summe ohnehin nur an einem Fall hing:** Register-Standorte ohne Live-Status liefern `live: null` und
  zählen keine freien Punkte. Eine Doppelung zwischen Live- und Register-Standort verdoppelt Marker und Ladepunktzahl,
  nicht die freien Punkte. Zwei Live-Standorte können dieselbe EVSE-ID nicht tragen: Der Import behält je EVSE-ID
  einen Punkt, und `charge_point_live.evse_id` ist eindeutig
- **EVSE-ID als Merkmal reicht heute nicht weit:** Live-Quellen und Register teilen in der OCPDB nur zwei EVSE-IDs
  (`DE*PSG*E00138*001/002`, Präg), und die sind schon über die Koordinaten zugeordnet. Bei Müller & Klöck weichen die
  IDs um ein Zeichen ab (`DE*DES*1004602*1` im Register, `DE*DES*E1004602*1` live)
- **Beobachten:** Vergibt die Quelle für einen Standort neue Standort- und EVSE-IDs, stehen alter und neuer Eintrag
  bis zu `app.charging.live_stale_hours` beide mit Status nebeneinander. Erkennbar an abweichendem `live.fetchedAt`
- Die Rohantwort liegt nicht im Repository: Sie enthält die genauen Adressen der Standorte, hinter denen private
  Wallboxen stehen können

## Ladesäulen: Summen der Ladepunkte in der API (29.12.2026)

Anlass: SingoldLive hat die freien Ladepunkte selbst aus den Features von `/api/charging-stations` addiert, die Seite
`/ladesaeulen` hat für „Live-Status für X von Y Ladepunkten“ eine eigene Zählung gehabt. Zwei Stellen, zwei Regeln.

- **Ein Feld `totals` neben `liveSource`:** `chargePoints`, `available`, `occupied`, `outOfService`, `unknown`,
  `withoutLive`. Gezählt wird in `App\Api\ChargingTotals` aus denselben Zählern, die schon an jedem Feature stehen;
  keine zusätzliche Abfrage
- **Die Antwort wächst nur um dieses Feld.** Features, Kennungen und Cache (300 s) bleiben
- **`chargePoints`:** je Standort die größere Zahl aus Register und Live-Daten, wie bisher auf der Seite (Präg: neun
  Live-Punkte, zwei im Register). Für Standorte nur aus den Live-Daten die Zahl ihrer Live-Punkte
- **`withoutLive`:** `chargePoints` minus Punkte mit Live-Eintrag. Die fünf Statusfelder ergeben damit immer
  `chargePoints`
- **`unknown` ist nicht `withoutLive`:** `unknown` hat einen Live-Eintrag, aber seit `app.charging.live_stale_hours`
  keinen Abruf oder keinen gemeldeten Status. `withoutLive` hat keine Quelle mit Status (LEW Natur, Kaes, Haas, Bunz)
- **`available` heißt: frei laut letztem Abruf, höchstens 24 Stunden alt.** Ob der Abruf selbst läuft, sagt
  `liveSource.fetchedAt`. Die Seite blendet den Live-Status nach 30 Minuten ohne Abruf aus; wer `totals` nutzt, muss
  das selbst prüfen
- **Nicht enthalten:** Aufteilung nach Schnell- und Normalladepunkten, Summen in `/api/now`
- Die Zählung im Frontend (`livePointCount`) entfällt

## Oberfläche entschlackt (01.01.2027)

Durchgang über alle Seiten nach festen Regeln: weniger Text, jede Angabe einmal je Seite, keine Trennzeichen zwischen
Wörtern, keine Rahmen in Rahmen, Filter in der Adresse, Diagramme ohne Glättung.

- **Kein „·“ zwischen Angaben:** Komma, Doppelpunkt oder „und“ (`600 kW, Schnell`, `1 Ladepunkt: AC Typ 2`,
  „Anlagen … und Einstrahlung …“ im Footer). Im Kiosk trennt der Abstand, im Widget stehen zwei Sätze. Die Angabe
  „Bundesnetzagentur | SMARD.de“ bleibt, so verlangt SMARD die Quellenangabe
- **Kacheln in Karten ohne Rahmen:** `rounded-tile bg-track` statt `border border-line` (Wärmepumpen-Wetter, Kennzahlen
  in Rückblick und Monatsbericht, Liste der Anlagenkarte, Kalender-Abo). Die Liste der Ladestandorte behält den Rahmen:
  Er zeigt die Auswahl
- **„Jetzt grün laden“ nur noch im Hinweisband:** Der Knopf in der Live-Kachel stand direkt über dem Band mit demselben
  Ziel (Entscheidung des Betreibers)
- **`/szenario`:** Überschrift „Gedankenspiel“ wie in Navigation und Seitentitel; „Das ist keine Prognose.“ steht im
  Einleitungssatz statt in einer Pille. Ab `lg` stehen Regler und Ergebnis nebeneinander, die Annahmen darunter über die
  volle Breite
- **`/ladesaeulen`:** „im Umkreis von 5 km“ steht nur noch in der Kopfzone; der Schalter heißt „Jetzt frei“. Die
  Kennzahlen „Standorte“ und „Ladepunkte“ haben keine zweite Zeile mehr („an allen Standorten“ sagte nichts); ihre
  Platzhalter haben sie ebenfalls nicht (`placeholderKpis(labels, withoutDelta)`), damit beim Eintreffen der Daten nichts
  schrumpft
- **„Beste Zeit für Strom“:** „E-Auto, Waschmaschine und Spülmaschine“ einmal im Einleitungssatz statt unter jedem Tag
- **`/rekorde`:** „Bester Tag je Monat“ und „Jahre“ ab `lg` nebeneinander, damit die Spalten nicht über die ganze Breite
  auseinanderlaufen
- **Filter und Umschalter in der Adresse** (`useQueryParam`, `history.replaceState`): `/ladesaeulen?art=normal|schnell&frei=1`,
  `/karte?ebenen=dach,freiflaeche,wasserkraft,biomasse,erdgas,wind,speicher,ladesaeulen` (ohne Parameter alle) und auf der
  Startseite `?ausbau=gesamt|ladeleistung` und `?markt=jahr`. Der Standard steht immer ohne Parameter
- **Diagramme:** Linien gerade statt geglättet (Tageskurve, typischer Tag, Auslastung, E-Autos), Balken ohne gerundete
  Ecken. Ein Wert ohne Nachbarn bekommt ein Quadrat (`isolatedDot`), sonst wäre er unsichtbar, etwa die erste
  Viertelstunde von „Heute“
- **Live-Kachel mit einem Erklärsatz** (Entscheidung des Betreibers, wie in `DESIGN.md` vorgesehen): Die Sätze zu
  Eigenversorgung jetzt, Solaranteil gegenüber Deutschland, Umrechnung in Alltagsgrößen und vermiedenem CO₂ heute sind
  entfallen, mit ihnen `EquivalentLine`, `lib/co2.ts`, die unsichtbaren Platzhaltersätze und der Abschnitt „Solaranteil im
  Vergleich“ auf `/methodik`. Die Eigenversorgung steht weiter in der Kachel „Eigenversorgung heute“, Umrechnungen im
  Jahresrückblick, CO₂ auf `/rekorde`. Die Startseite ruft `/api/solar-share` nicht mehr ab und bettet es nicht mehr ein
  (`InitialData`); der Endpunkt bleibt für Dritte bestehen
- **Kalender-Abo:** ein Satz, Link „Kalender abonnieren“ als Outline-Button (kein zweiter gefüllter Button in der Karte) und
  die Adresse für Google Kalender und Outlook; die Anleitungen je Gerät sind entfallen
- **Preis-Heatmap:** Der Erklärtext steht zugeklappt unter „So liest man die Heatmap“, wie „Was bedeuten negative
  Strompreise?“ in der Marktkarte
- **Hinweise unter Diagrammen gekürzt:** „Batteriespeicher im Detail“ und „Ende der EEG-Förderung“ nennen nur noch den
  Vorbehalt, der ein Fehllesen verhindert; die Herleitung steht auf `/methodik#speicher` und `#eeg`. Beide Karten und
  „Ausrichtung der Anlagen“ haben den Link „So rechnen wir“ im Kopf, wie Wasserkraft und „Sonnenstrom pro Kopf“. Der
  Anteil verknüpfter Speicher und die Mindestzahl für den Median stehen nicht mehr in der Karte
- **`/einbetten`:** Vorschau des Widgets als Fläche in `track` statt im Rahmen
- **Nach Sichtprüfung mit Bildschirmfotos (1440 × 900, 390 × 844):**
  - Kacheln der Live-Kachel ab `lg` zwei mal zwei statt vier nebeneinander: In der schmalen Spalte brachen „48,0 MWh“ und
    „Eigenversorgung heute“ um. Werte mit `whitespace-nowrap`; der Zusatz „geschätzt“ ist entfallen (steht in der Zeile
    „Live-Schätzung“)
  - `/ladesaeulen`: „Jetzt frei“ steht direkt neben den Filter-Pills
  - `/karte`: Ebenenschalter als Flächen in `track` ohne Rahmen
  - Aufklapper („Stundenwerte anzeigen“, „Was bedeuten negative Strompreise?“, „So liest man die Heatmap“) unterstrichen,
    damit sie als bedienbar erkennbar sind
  - „Der typische Tag“: Satz unter dem Diagramm entfallen, die Legende sagt dasselbe
  - „Strommix der Stadt“: Link „So rechnen wir“ im Kopf, zwei Wiederholungen gestrichen
- **Nicht geändert:** „Bundesnetzagentur | SMARD.de“ (siehe oben); `/methodik` bleibt eine Textseite ohne Kürzung

## Ausgeschlossene Betreiber: MaStR-Nummer statt Name (01.01.2027)

Vier Betreiber stehen im MaStR als Organisation, ihr Firmenname enthält aber Namen von Personen. Bisher standen
Teile dieser Namen in `app.plants.excluded_operator_names`, also offen im öffentlichen Repository.

- **Entscheidung des Betreibers:** In der Config stehen nur noch die MaStR-Nummern der Betreiber (`ABR…`) in
  `app.mastr.excluded_operators`, ohne Namen. Die Git-Historie wird umgeschrieben, damit die Namen auch dort fehlen
- **Wirkung beim Export statt bei der Anzeige:** `OperatorAssigner` behandelt diese Betreiber wie natürliche Personen.
  Der Name kommt damit nicht mehr in die gefilterte JSON und nicht mehr in die Datenbank; vorher war er gespeichert
  und wurde nur nicht gezeigt. Die Zahl steht im Protokoll des Exports (`operatorsExcluded`)
- **Folge für die Karte:** Für diese Einheiten gelten die Regeln für private Anlagen. Dachanlagen und BHKW erscheinen
  nur im Aggregat. Freifläche, Wasserkraft und Speicher mit öffentlichen Koordinaten erscheinen als Punkt ohne Namen
  (vorher: nie als Punkt)
- **Übergang:** Die Migration `Version20270101100000` löscht Betreibertyp und Namen der betroffenen Zeilen sofort beim
  Deploy. Sie erkennt die Zeilen am SHA-256 des gespeicherten Namens, damit auch in der Migration kein Name steht.
  Ab dem nächsten Import greift die Liste der Nummern
- **Grenze:** Die Nummer ist kein Geheimnis. Wer sie im öffentlichen Register sucht, findet den Namen. Gewonnen ist,
  dass die Namen nicht mehr über die Suche im Repository oder eine Suchmaschine hier auftauchen
- **Datenstand:** Nummern aus dem Gesamtdatenexport vom 17.12.2026. Ein neuerer Export ließ sich in der Sandbox nicht
  laden (der Proxy sperrt marktstammdatenregister.de)
