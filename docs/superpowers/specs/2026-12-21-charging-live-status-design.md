# Ladesäulen live: Status aus MobiData BW – Entwurf

Stand: 21.12.2026. Phase 10, Schritte 3 und 4 aus `docs/PLAN.md`. Hintergrund, Abgleich der Betreiber und Lizenzen
stehen in `docs/DECISIONS.md`, Abschnitte „Ladesäulen live: Abgleich der Betreiber mit der Mobilithek“ und
„Ladesäulen live: MobiData BW statt eigener Mobilithek-Abos“. Der Betreiber hat den Entwurf am 21.12.2026 im Chat
abschnittsweise freigegeben.

Umfang:
1. Abruf des Live-Status aus der OCPDB von MobiData BW alle 10 Minuten, Speicherung mit Statushistorie
2. Anzeige auf `/ladesaeulen`: Status je Ladepunkt, „Stand vor X Minuten“, Filter „jetzt frei“
3. Eintrag auf `/status`, Quellenvermerk im Footer und in `/api/meta`, Abschnitt auf `/methodik`

Nicht im Umfang: Ad-hoc-Preise (eigener Schritt, sobald geprüft ist, ob `/ocpdb/api/ocpi/3.0/tariffs` für unsere
Ladepunkte Preise liefert); Auswertungen aus der Historie (Schritt 5); eigene Mobilithek-Abos für LEW Natur, Kaes,
Haas, Bunz und Präg; Live-Status in Widget, Kiosk oder `/api/now`; Änderungen am Import des Ladesäulenregisters.

## Entscheidungen des Betreibers (21.12.2026)

- **Umfang:** Schritte 3 und 4 zusammen; Schritt 5 später, wenn einige Wochen Historie vorliegen.
- **Cron:** eigener all-inkl-Cronjob alle 10 Minuten, nicht im 15-Minuten-Cron der Einstrahlung.
- **Historie:** ab dem ersten Lauf jede Statusänderung speichern, Rohdaten 90 Tage. Veröffentlicht wird daraus vorerst
  nichts.
- **Datenmodell:** eigene Tabellen für den Live-Status, Zuordnung zu den Standorten des Registers über die Entfernung.
  Das Register bleibt unverändert die Grundlage der Karte und aller Zahlen.
- **Ladepunkte ohne Register-Standort:** eigene Marker, Straße ohne Hausnummer, Position auf rund 100 m gerundet.
- **Ad-hoc-Preis:** später.

## Rahmen

- Keine Cookies, kein Tracking, keine Drittanbieter-Skripte. Der Browser ruft nur singoldstrom.de auf; MobiData BW
  wird nur vom Server abgerufen.
- Kein Konto, kein Token, kein Zertifikat bei MobiData BW. Der Abruf holt nur die Standorte im Umkreis der Stadt
  (am 21.12.2026: 33 Standorte), nicht den Datenbestand.
- Keine personenbezogenen Daten: kein Betreibername einer natürlichen Person, bei Standorten nur aus den Live-Daten
  keine Hausnummer und keine genaue Position. Veröffentlicht wird der aktuelle Status, keine Historie einzelner
  Ladepunkte.
- Externe HTTP-Aufrufe in Tests immer gemockt.

## 1. Abruf

`App\Charging\Live\ChargingLiveClient`

- `GET https://api.mobidata-bw.de/ocpdb/api/ocpi/3.0/locations?lat=<lat>&lon=<lon>&radius=<m>&limit=100`
  - `lat`, `lon` aus `app.city.latitude` und `app.city.longitude`, `radius` aus `app.charging.radius_km` × 1.000
  - Basis-URL in `app.charging.live_url`
  - Antwort: `items`, `total_count`, `next_path` im Body. Gibt es einen `next_path`, folgt der Client ihm, höchstens
    5 Seiten
  - Timeout 20 Sekunden je Anfrage
- Übernommen werden nur Standorte, deren `source` in `app.charging.live_sources` steht (`datex2_ecomovement`,
  `datex2_ewe`), und darin nur EVSEs, deren `status` nicht `STATIC` ist. `bnetza_api` fällt damit immer heraus.
- Ergebnis: Liste von `LiveChargePoint` (Werteobjekt) mit `evseId`, `source`, `locationId`, `operator`, `street`,
  `latitude`, `longitude`, `maxPowerKw` (größte `max_electric_power` der Anschlüsse ÷ 1.000), `status`, `statusSince`
  (`last_updated` des EVSE).
- EVSEs ohne `evse_id` oder Standorte ohne Koordinaten werden übersprungen und gezählt.
- Fehler (Transport, HTTP ≠ 200, kein JSON, `items` fehlt) werfen eine Ausnahme; der Updater fängt sie.

Statusabbildung (`App\Enum\ChargePointStatus`):

| OCPI | Wert | Anzeige |
|---|---|---|
| `AVAILABLE` | `available` | frei |
| `CHARGING`, `RESERVED`, `BLOCKED` | `occupied` | belegt |
| `INOPERATIVE`, `OUTOFORDER` | `out_of_service` | außer Betrieb |
| alles andere, auch `UNKNOWN` | `unknown` | unbekannt |

`last_updated` ist der Zeitpunkt der letzten Statusänderung, nicht des letzten Abrufs (siehe `docs/DECISIONS.md`).

## 2. Speicherung

Migration mit zwei Tabellen.

`charge_point_live` (Entity `ChargePointLive`), eine Zeile je Ladepunkt:

| Spalte | Typ | Bedeutung |
|---|---|---|
| `id` | int | |
| `evse_id` | varchar(64), eindeutig | EVSE-ID aus der OCPDB |
| `source` | varchar(64) | z. B. `datex2_ewe` |
| `location_id` | varchar(64) | Standort in der OCPDB, gruppiert Ladepunkte ohne Register-Standort |
| `operator` | varchar(255) | Betreiber laut OCPDB |
| `street` | varchar(255) | Straße laut OCPDB |
| `latitude`, `longitude` | float | Position laut OCPDB, ungerundet (gerundet wird erst in der API) |
| `max_power_kw` | float, nullable | |
| `status` | varchar(16), Enum | |
| `status_since` | datetime, nullable | |
| `fetched_at` | datetime | letzter Abruf, in dem der Ladepunkt enthalten war |
| `station_external_id` | varchar(64), nullable | zugeordneter Standort des Registers |

`charge_point_status_change` (Entity `ChargePointStatusChange`): `id`, `evse_id`, `status`, `changed_at`; Index auf
(`evse_id`, `changed_at`).

`App\Charging\Live\ChargingLiveUpdater::update(): ImportRun`

1. `ImportRun` mit Quelle `charging_live` anlegen.
2. Abruf über den Client. Schlägt er fehl: Lauf `failed` mit Meldung, gespeicherte Daten bleiben unverändert.
3. Liefert der Abruf 0 Ladepunkte, obwohl `charge_point_live` Zeilen mit `fetched_at` jünger als 24 Stunden hat: Lauf
   `failed` mit „0 live charge points, keeping the stored state“, nichts wird geändert.
4. Je Ladepunkt: Zeile anlegen oder aktualisieren, `fetched_at` = jetzt. Weicht der Status von der gespeicherten Zeile
   ab oder ist die Zeile neu, eine Zeile in `charge_point_status_change` mit `changed_at` = `statusSince`, ersatzweise
   jetzt.
5. Zuordnung: der nächste Standort aus `charging_station` im Abstand von höchstens `app.charging.live_match_m`
   (50 m, `GeoDistance`). Ohne Treffer bleibt `station_external_id` leer; der Ladepunkt wird mit EVSE-ID, Betreiber und
   Straße als Info geloggt.
6. Aufräumen: Ladepunkte mit `fetched_at` älter als 24 Stunden bekommen den Status `unknown` (mit Eintrag in der
   Historie), älter als 30 Tage werden gelöscht; Historie älter als 90 Tage wird gelöscht.
7. Lauf `success`, `rowCount` = Zahl der Ladepunkte, Meldung z. B. „21 live charge points, 4 without a register
   station, 2 skipped“.

Alle Fristen (`24 h`, `30 Tage`, `90 Tage`, `50 m`) stehen in `config/packages/singoldstrom.yaml` unter
`app.charging.live_*`.

## 3. Cron und Status

- `GET|POST /api/internal/cron/charging` in einem neuen `ChargingCronController` (oder als weitere Methode im
  `CronController`), geschützt durch den `InternalTokenSubscriber`: Cron-Routen nehmen `CRON_TOKEN` als Query-Parameter, Vergleich mit
  `hash_equals`.
  Antwort wie bei den anderen Crons: `status`, `rowCount`, `message`; HTTP 502 bei `failed`.
- `ignore_user_abort(true)` wie beim Einstrahlungs-Cron.
- `SourceStatus`: neuer Eintrag „Ladesäulen-Status (MobiData BW)“. Grün, wenn der letzte erfolgreiche Lauf höchstens
  30 Minuten alt ist; gelb bis 2 Stunden; rot darüber oder wenn noch nie ein Lauf gelungen ist. Die Meldung des letzten
  Laufs wird angezeigt.

## 4. API

`GET /api/charging-stations` bleibt eine GeoJSON-FeatureCollection; `ChargingProvider::featureCollection()` wird
erweitert.

- Jedes Feature aus dem Register bekommt `"origin": "register"` und `live`:
  ```json
  "live": {
    "available": 1, "occupied": 1, "outOfService": 0, "unknown": 0,
    "points": [{ "status": "available", "since": "2026-12-20T18:41:17Z", "powerKw": 150.0 }],
    "fetchedAt": "2026-12-21T09:10:00Z"
  }
  ```
  `fetchedAt` ist das älteste `fetched_at` der Ladepunkte des Standorts. Ohne zugeordnete Ladepunkte ist `live`
  gleich `null`. Ladepunkte mit `fetched_at` älter als 24 Stunden zählen als `unknown`.
- Ladepunkte ohne Register-Standort werden nach `location_id` zu eigenen Features mit `"origin": "live"` gruppiert:
  - `id`: `live-<location_id>`
  - Position: Mittel der Ladepunkte, auf 3 Nachkommastellen gerundet (rund 100 m)
  - `operator` laut OCPDB, `street` ohne Hausnummer (alles ab der ersten Ziffer abgeschnitten), `postalCode` und
    `city` leer, `powerKw` = größte Leistung, `chargePoints` = Zahl der Ladepunkte, `connectors` leer,
    `type` = `fast` über 22 kW (`app.charging.live_fast_kw`, dieselbe Grenze wie `ChargingRegisterParser`), sonst `normal`, `commissionedAt` = `null`
  - dazu derselbe Block `live`
- `summary()`, `byYear()` und alles, was daraus folgt (Kacheln, Ausbau je Jahr), zählen weiter nur das Register.
- Neu im Root der Antwort: `"liveSource": { "name": "MobiData BW", "fetchedAt": "<letzter erfolgreicher Lauf>" }`,
  `fetchedAt` `null`, solange es keinen gibt.
- Cache-Header: `#[Cache(maxage: 300, public: true)]` statt heute 3.600 Sekunden, damit der Status höchstens
  5 Minuten älter ist als der letzte Abruf.

Typen im Frontend (`frontend/src/api/types.ts`) entsprechend, ohne `any`.

## 5. Anzeige auf `/ladesaeulen`

- **Marker:** farbiger Rand des Markers, wenn `live` gesetzt ist: grün (mindestens ein Ladepunkt frei), gelb (keiner
  frei, mindestens einer belegt), grau (sonst). Ein zweiter Punkt neben dem Leaflet-`CircleMarker` ginge nur mit
  eigenen Icons; die Füllfarbe bleibt die der Ladeart. Ohne `live` bleibt der Marker wie heute. Farben aus den Stadtfarben bzw.
  Tokens in `docs/DESIGN.md`, in Hell und Dunkel geprüft; die Bedeutung steht nie nur in der Farbe (Text in den Details
  und im Filter).
- **`StationDetails`:** Liste der Ladepunkte mit Status und Zeit, z. B. „frei seit 14:05“, „belegt seit 2 Std.“,
  „außer Betrieb“, dazu „Stand vor 4 Minuten“ (aus `fetchedAt`). Ohne `live`: „kein Live-Status“. Bei
  `"origin": "live"`: Hinweis „Standort nur aus den Live-Daten, Lage gerundet“.
- **Filter „jetzt frei“:** Schalter über der Karte; zeigt nur Standorte mit mindestens einem freien Ladepunkt.
- **Veraltet:** Ist `liveSource.fetchedAt` älter als 30 Minuten oder `null`, steht über der Karte „Live-Status
  veraltet“ bzw. „Live-Status derzeit nicht verfügbar“, alle Farbpunkte sind grau, der Filter ist ausgeschaltet und
  deaktiviert.
- **Hinweis unter der Karte:** „Live-Status für X von Y Ladepunkten. Quelle: MobiData BW.“ mit Link auf
  `/methodik#ladesaeulen`.
- **Footer und `/api/meta`:** „Ladesäulen-Status: MobiData BW (OCPDB), Datenlizenz Deutschland – Namensnennung 2.0;
  Eco-Movement, CC BY 4.0; EWE, CC0“. Der genaue Wortlaut wird vor dem Deploy auf
  `https://www.mobidata-bw.de/dataset/e-ladesaulen` gegengelesen.
- **`/methodik#ladesaeulen`:** Quelle und Abrufintervall, welche Betreiber Live-Daten liefern und welche nicht, was
  die Farben bedeuten, dass „seit“ die letzte Statusänderung meint, warum Standorte nur aus den Live-Daten gerundet
  sind.

## 6. Tests

Fixtures aus echten Antworten für Schwabmünchen (21.12.2026), gekürzt auf wenige Standorte, je einer aus
`bnetza_api`, `datex2_ecomovement` und `datex2_ewe`, dazu eine zweite Seite für das Paging.

Backend (PHPUnit, `MockHttpClient`):
- Client: Parameter `lat`, `lon`, `radius`, `limit`; Paging über `next_path`, Abbruch nach 5 Seiten; nur Quellen aus
  der Config; `STATIC` heraus; Leistung in kW; Fehlerfälle (HTTP 500, kein JSON, `items` fehlt)
- Statusabbildung für alle OCPI-Werte
- Updater: Anlegen und Aktualisieren, Historie nur bei Änderung, Zuordnung (49 m ja, 51 m nein, der nächste gewinnt),
  24-Stunden-, 30-Tage- und 90-Tage-Regel, leere Antwort mit vorhandenem Bestand, Fehler lässt den Bestand stehen
- Provider: `live`-Block, Zählung veralteter Punkte als `unknown`, Features `origin: live` mit gerundeter Position und
  Straße ohne Hausnummer, `summary()` unverändert
- Cron-Route: ohne Token 401/403 wie die anderen, mit Token 200 bzw. 502
- `SourceStatus`: grün, gelb, rot
- Migration: `doctrine:schema:validate` gegen MariaDB in `make check`

Frontend (Vitest): Farbpunkt je Zustand, Details mit Status und „Stand vor …“, „kein Live-Status“, Hinweis für
`origin: live`, Filter „jetzt frei“, „Live-Status veraltet“ und „nicht verfügbar“, Hinweis unter der Karte, Footer.

Abdeckung Backend und Frontend ≥ 80 %.

## 7. Schritte des Betreibers nach dem Deploy

1. Bei all-inkl einen Cronjob anlegen: `https://singoldstrom.de/api/internal/cron/charging?token=<CRON_TOKEN>`, alle
   10 Minuten (wie die anderen Cron-URLs in `docs/DEPLOYMENT.md`).
2. Auf `/status` prüfen, dass „Ladesäulen-Status (MobiData BW)“ grün ist.
3. Auf `/ladesaeulen` die Zuordnung prüfen: reev bei KreuterMedeleSchäfer, TotalEnergies bei Müller & Klöck, EWE bei
   EWE Go; eCarUp und BayWa als eigene Marker.
4. Im Log die Ladepunkte ohne Register-Standort ansehen.
5. Den Quellenvermerk gegen `https://www.mobidata-bw.de/dataset/e-ladesaulen` lesen.
