# Ladesäulen: Auslastung und Verfügbarkeit aus der Statushistorie – Entwurf

Stand: 21.12.2026. Phase 10, Schritt 5 aus `docs/PLAN.md`, dazu die kleineren Punkte aus dem Review vom 21.12.2026.
Grundlage ist der Live-Status aus `docs/superpowers/specs/2026-12-21-charging-live-status-design.md`. Der Betreiber
hat den Entwurf am 21.12.2026 im Chat freigegeben.

Umfang:
1. Tägliche Verdichtung der Statushistorie zu Stundenwerten je Register-Standort
2. `GET /api/charging-usage` und Anzeige auf `/ladesaeulen`: Auslastung je Tageszeit, Verfügbarkeit
3. Fünf Punkte aus dem Review (Abschnitt 6)

Nicht im Umfang: Ad-hoc-Preise. Die Sandbox erreicht `api.mobidata-bw.de` nicht; die Prüfung von
`/ocpdb/api/ocpi/3.0/tariffs` und `/tariff-associations` wartet auf eine Ausgabe vom Rechner des Betreibers und bleibt
in `docs/PLAN.md` offen. Ebenfalls nicht im Umfang: Auswertungen je Wochentag, Auslastung in Widget, Kiosk oder
`/api/now`.

## Rahmen

- Veröffentlicht werden nur Mittelwerte über mindestens `app.charging.usage_min_days` Tage. Kein Wert für einen
  einzelnen Tag, keine Historie einzelner Ladepunkte, keine Rückschlüsse auf einzelne Ladevorgänge.
- Standorte, die nur aus den Live-Daten stammen (`origin: live`), bekommen keine Auswertung: dahinter kann eine
  private Wallbox stehen, und ihr Nutzungsmuster wäre personenbezogen.
- Rohdaten (`charge_point_status_change`) bleiben wie bisher `app.charging.live_history_days` (90) Tage, danach gibt
  es nur noch die Stundenwerte.
- Kein neuer externer Abruf, kein neuer Cronjob.

## 1. Datenmodell

Neue Tabelle `charging_usage_hour` (Entity `App\Entity\ChargingUsageHour`, Migration `Version20261221200000`):

| Spalte | Typ | Inhalt |
| --- | --- | --- |
| `id` | INT, auto | |
| `station_external_id` | VARCHAR(64) | `externalId` des Register-Standorts |
| `day` | DATE | Kalendertag in Ortszeit (Europe/Berlin) |
| `hour` | SMALLINT | 0–23, Stunde in Ortszeit |
| `available_seconds` | INT | Sekunden „frei“, summiert über die Ladepunkte des Standorts |
| `occupied_seconds` | INT | Sekunden „belegt“ |
| `out_of_service_seconds` | INT | Sekunden „außer Betrieb“ |

Eindeutig über (`station_external_id`, `day`, `hour`), Index auf `day`. Zeit im Status „unbekannt“ wird nicht
gespeichert. Zeilen ohne jede Sekunde entstehen nicht. Die Tabelle wird nicht gekürzt (rund 25 Standorte × 24 Stunden
je Tag).

## 2. Verdichtung

`App\Charging\Usage\UsageIntervals` (reine Rechnung, ohne Datenbank):

- Eingabe: die Statusänderungen eines Ladepunkts, aufsteigend nach `changed_at` und `id`, sowie Anfang und Ende des
  Tages als UTC-Zeitpunkte.
- Der Status am Tagesanfang ist der der letzten Änderung davor; ohne eine solche „unbekannt“ bis zur ersten Änderung.
- Jeder Abschnitt läuft bis zur nächsten Änderung, der letzte bis zum Tagesende.
- Die Abschnitte werden an den Stundengrenzen der Ortszeit geteilt. An den Tagen der Zeitumstellung hat der Tag 23
  oder 25 Stunden; die doppelte Stunde im Herbst landet zweimal in derselben Stunde.
- Ausgabe: je Stunde die Sekunden frei, belegt, außer Betrieb.

`App\Charging\Usage\ChargingUsageAggregator`:

- `aggregatePending(DateTimeImmutable $now): int` verdichtet alle abgeschlossenen Tage in Ortszeit, die noch fehlen:
  vom Tag nach dem letzten Tag in `charging_usage_hour` (oder vom Tag der ältesten Statusänderung) bis gestern,
  höchstens 14 Tage je Lauf. Rückgabe: Zahl der verdichteten Tage.
- Je Tag: Zeilen des Tages löschen, je Ladepunkt die Abschnitte rechnen, je Register-Standort summieren, schreiben.
  Ein zweiter Lauf für denselben Tag ergibt dasselbe.
- Zuordnung Ladepunkt → Standort über `charge_point_live.station_external_id` zum Zeitpunkt der Verdichtung.
  Ladepunkte ohne Zeile in `charge_point_live` oder ohne Register-Standort werden übersprungen.
- Ein Tag ohne jede Zeile wird beim nächsten Lauf erneut versucht; das kostet eine Abfrage.

Aufruf: `ChargingLiveUpdater::update()` ruft nach einem erfolgreichen Abruf `aggregatePending()` auf. Die Arbeit fällt
nur im ersten Lauf nach Mitternacht an. Ein Fehler dort lässt den Lauf des Live-Status erfolgreich, wird geloggt und
steht in der Meldung des `ImportRun`.

Historie kürzen: `ChargePointStatusChangeRepository::deleteBefore()` lässt die jeweils jüngste Zeile je Ladepunkt
stehen. Sonst fehlt der Ausgangsstatus für Ladepunkte, deren Status sich seit mehr als 90 Tagen nicht geändert hat.

Bekannte Unschärfe: Fällt der Abruf für einige Stunden aus, zählt die Zeit bis zur nächsten Änderung als der zuletzt
bekannte Status. Nach `app.charging.live_stale_hours` schreibt der Updater „unbekannt“, ab dann zählt die Zeit nicht
mehr. Der Status kommt alle 10 Minuten; kürzere Belegungen können fehlen.

## 3. Kennzahlen

`App\Api\ChargingUsageProvider`, Fenster: die letzten `app.charging.usage_window_days` (90) Tage bis gestern.

- Auslastung = belegt ÷ (frei + belegt)
- Verfügbarkeit = (frei + belegt) ÷ (frei + belegt + außer Betrieb)
- Zeit „unbekannt“ geht in keine der beiden Zahlen ein.
- Gruppen „Schnell“ und „Normal“ nach dem Typ des Register-Standorts, Sekunden über alle Standorte der Gruppe
  summiert (ein Standort mit mehr Ladepunkten wiegt mehr).
- Auslastung je Tageszeit: dieselbe Rechnung je Stunde 0–23 über alle Tage des Fensters; `null`, wenn in der Stunde
  keine Sekunde frei oder belegt vorliegt.
- Vollste Stunde eines Standorts: die Stunde mit der höchsten Auslastung; `null` bei Auslastung 0.
- Veröffentlicht wird erst, wenn im Fenster mindestens `app.charging.usage_min_days` (14) Tage mit Daten liegen. Für
  einen einzelnen Standort gilt dieselbe Schwelle auf seine eigenen Tage; darunter fehlt er in der Antwort.

Neue Config in `config/packages/singoldstrom.yaml`: `app.charging.usage_window_days: 90`,
`app.charging.usage_min_days: 14`.

## 4. API

`GET /api/charging-usage` (öffentlich, Cache wie `/api/charging-stations`):

```json
{
  "ready": true,
  "readyFrom": null,
  "from": "2026-12-21",
  "to": "2027-01-20",
  "days": 31,
  "minDays": 14,
  "groups": {
    "fast": { "occupancy": 0.18, "availability": 0.97, "hours": [0.02, 0.01, "… 24 Werte, je Wert oder null"] },
    "normal": { "occupancy": 0.09, "availability": 0.99, "hours": ["…"] }
  },
  "stations": {
    "<externalId>": { "occupancy": 0.21, "availability": 0.98, "busiestHour": 17 }
  }
}
```

- Unter der Schwelle: `ready: false`, `readyFrom` = erster Tag mit Daten + `minDays` (das Datum, ab dem die Auswertung
  erscheint; ohne jede Zeile `null`), `groups` und `stations` leer, `from`/`to` `null`.
- Eine Gruppe ohne Daten fehlt in `groups`.
- Anteile als Zahl zwischen 0 und 1, auf drei Stellen gerundet.

## 5. Anzeige

Auf `/ladesaeulen`, zwischen „Karte und Liste“ und den Karten zu E-Autos und Ladepunkten:

Karte „Auslastung“ (`frontend/src/components/charging/ChargingUsageCard.tsx`, mit Recharts nachgeladen):
- Je Gruppe ein Satz: „Schnelllader sind im Schnitt zu 18 % belegt und an 97 % der Zeit betriebsbereit.“ Entsprechend
  „Normallader“.
- Liniendiagramm „Auslastung nach Tageszeit“: x = Stunde 0–23, y = Prozent, eine Linie je Gruppe in den Farben der
  Ladeart (`fast`, `normal` aus `docs/DESIGN.md`), Legende, Tooltip, darunter die Datentabelle (`ChartTable`).
- Fußzeile: „Mittel aus N Tagen seit dem TT.MM.JJJJ, nur Ladepunkte mit Live-Status. Quelle: MobiData BW.“ mit Link
  auf `/methodik#ladesaeulen`.
- Unter der Schwelle statt Satz und Diagramm: „Die Auswertung erscheint ab dem TT.MM.JJJJ, sobald 14 Tage Daten
  vorliegen.“ Ohne jede Zeile: „Die Auswertung erscheint, sobald 14 Tage Daten vorliegen.“
- Schlägt der Abruf fehl, bleibt die Karte weg; der Rest der Seite steht.

Standort-Details (Liste und Popup), nur für Register-Standorte mit Eintrag in `stations`:
- „Im Schnitt zu 21 % belegt, am vollsten gegen 17 Uhr“ (ohne den zweiten Teil bei `busiestHour: null`)
- Liegt die Verfügbarkeit unter 95 %: zusätzlich „an 88 % der Zeit betriebsbereit“

`/methodik#ladesaeulen` bekommt einen Absatz zur Rechnung (Formeln, Fenster, Schwelle, 10-Minuten-Raster, kein Wert
für Standorte nur aus den Live-Daten). `docs/DECISIONS.md` bekommt den Abschnitt „Ladesäulen: Auslastung“.

## 6. Punkte aus dem Review

1. **Zeit der Statusänderung:** `changed_at` ist die gemeldete Statuszeit (`last_updated`) nur, wenn der Ladepunkt
   schon bekannt ist und die Zeit nach seinem letzten Abruf und nicht in der Zukunft liegt; sonst die Abrufzeit. Damit
   liegt keine neue Zeile mehr vor einer älteren.
2. **Doppelte EVSE-ID:** `ChargingLiveUpdater` entdoppelt vor dem Speichern nach EVSE-ID; der Eintrag mit der
   jüngsten Statuszeit gewinnt, bei Gleichstand der erste.
3. **Datenbankfehler:** Fehler aus `store()` und `cleanUp()` werden abgefangen, der Entity Manager wird zurückgesetzt,
   der Lauf endet als fehlgeschlagener `ImportRun` (HTTP 502 am Cron-Endpoint). Der HTTP-Abruf bekommt zusätzlich
   `max_duration` (45 s je Seite).
4. **„X von Y“:** `StationMatcher::match()` ordnet einem Register-Standort höchstens so viele Live-Punkte zu, wie er
   Ladepunkte hat. Überzählige Punkte bleiben ohne Register-Standort und erscheinen als eigener Live-Marker.
5. **Liste:** Der Button im Listeneintrag enthält nur noch Leistung und Betreiber (Inline-Elemente) und überdeckt den
   ganzen Eintrag; Adresse, Ladepunkte und Live-Status stehen daneben als `<p>`/`<ul>`. Bedienung mit Maus und
   Tastatur bleibt gleich.
6. **Adresszeile:** Bei Standorten nur aus den Live-Daten entfernt die API Hausnummern am Anfang und am Ende der
   Straße („12 Lindenweg“, „Lindenweg 7a“ → „Lindenweg“). Bleibt nichts übrig, zeigt die Seite „ohne Straßenangabe“.

## 7. Tests

- `UsageIntervals`: Status am Tagesanfang, Wechsel innerhalb einer Stunde, über Stundengrenzen, „unbekannt“, beide
  Tage der Zeitumstellung.
- `ChargingUsageAggregator`: fehlende Tage, zweiter Lauf ohne Änderung, Ladepunkte ohne Standort, Grenze von 14 Tagen.
- `ChargingUsageProvider` und Endpoint: unter und über der Schwelle, Gruppe ohne Daten, Standort unter der Schwelle.
- `ChargePointStatusChangeRepository::deleteBefore()`: jüngste Zeile je Ladepunkt bleibt.
- Review-Punkte: je ein Test für Statuszeit, Entdoppeln, Datenbankfehler, Obergrenze im Matcher, Hausnummern.
- Frontend: Karte in allen drei Zuständen, Zeile in den Standort-Details, Listen-Button ohne Blockelemente.

Nicht prüfbar in der Sandbox: die Migration gegen MariaDB (nur Vergleich mit dem von Doctrine erzeugten SQL).
