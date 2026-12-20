# Wasserkraft live – Entwurf

Stand: 20.12.2026. Status: vom Betreiber freigegeben und umgesetzt am 20.12.2026. Der Abruf über die HND-Tabelle ist am selben Tag aus Lizenzgründen wieder entfernt worden (siehe `docs/DECISIONS.md`, „Wasserkraft: Abruf vom HND entfernt“); Am selben Tag ist auch die Schätzung aus Abflusspegeln insgesamt entfallen („Wasserkraft: nur Leistung und Jahresertrag, keine Abflussdaten“); dieses Dokument ist nur noch Historie.

## Ziel

Das Dashboard zeigt bisher nur die Sonne als Live-Wert. Wasserkraft läuft rund um die Uhr und fällt nachts und im
Winter ins Gewicht. Die Seite schätzt deshalb die aktuelle Leistung der Wasserkraftanlagen im Stadtgebiet aus den
Abflusspegeln an Wertach und Singold, analog zur PV-Schätzung.

Erfolg heißt: Besucher sehen eine Kachel „Wasserkraft jetzt“, eine eigene Linie in der Tageskurve und den Live-Wert
im Strommix der Stadt. Die Zahl ist klar als Schätzung gekennzeichnet, das Modell steht auf `/methodik`, und alle
bestehenden PV-Zahlen bleiben unverändert.

## Entscheidungen des Betreibers (20.12.2026)

- **Kalibrierung über den spezifischen Ertrag des Energienutzungsplans:** 21.361 MWh/a ÷ 5.170 kW = 4.132
  Volllaststunden, angewandt auf die Leistung aus dem MaStR. Die volle Jahressumme des Energienutzungsplans wird nicht
  angesetzt, weil das MaStR weniger Anlagen kennt (siehe „Befunde“).
- **Zuordnung der Anlagen zu Pegeln** wie in der Tabelle unten, von Hand in der Config.
- **Abruf über die HND-Tabelle**, stündlich, im bestehenden Cron der Einstrahlung.
- **Wasserkraft als eigene Größe neben der Sonne.** Die Eigenversorgungsquote und alle anderen PV-Zahlen ändern sich
  in dieser Runde nicht.

## Befunde

- MaStR-Export vom 17.12.2026: 6 Einheiten in Betrieb mit zusammen 2.760 kW netto (2.770 kW brutto). Gerechnet wird mit der Nettoleistung. Eine Anlage mit 2.590 kW netto
  (2.600 kW brutto) stellt rund 94 % der Leistung, die übrigen fünf haben 18 bis 55 kW.
- Energienutzungsplan (Tabelle 29, Stand 2022): 8 Anlagen, 5.170 kW, 21.361 MWh/a. Wo die Differenz von zwei Anlagen
  und rund 2.400 kW liegt, ist offen. `/methodik` nennt die Abweichung.
- HND Bayern (Probe vom 20.12.2026): HTML-Tabelle mit 15-Minuten-Werten, 623 Zeilen zurück bis sechseinhalb Tage, keine
  Lücken, Dezimalkomma, Datum als `TT.MM.JJJJ HH:MM`. Der jüngste Wert war beim Abruf rund 16 Minuten alt.
  `robots.txt` erlaubt alles. Die Seite nennt keine Lizenz und keine Zeitzone.
- GKD Bayern: Download von Tageswerten seit 1950 über ein Formular mit Zustimmung zu den Nutzungsbedingungen, Kodierung
  ISO 8859-1, Lizenz CC BY 4.0. Für die einmalige Kalibrierung geeignet, nicht für einen Cron.
- Der Pegel Türkheim ist laut HND durch Kraftwerksbetrieb beeinflusst und liegt rund 20 km flussaufwärts.

## Pegel und Zuordnung

| Pegel | Nummer | Gewässer | Tabelle (HND) |
|---|---|---|---|
| Türkheim | 12406008 | Wertach | `https://www.hnd.bayern.de/pegel/iller_lech/tuerkheim-12406008/tabelle?methode=abfluss&setdiskr=15` |
| Langerringen | 12483009 | Singold | `https://www.hnd.bayern.de/pegel/iller_lech/langerringen-12483009/tabelle?methode=abfluss&setdiskr=15` |

Der Pegel „Langerringen Hochwasserlauf“ (12483100) bleibt außen vor.

| Einheit | Leistung netto | Pegel |
|---|---|---|
| SEE989743813804 | 2.590 kW | Türkheim |
| SEE907913889855 | 55 kW | Langerringen |
| SEE969245981102 | 37 kW | Langerringen |
| SEE993568080037 | 30 kW | Langerringen |
| SEE924626544192 | 30 kW | Langerringen |
| SEE982604872385 | 18 kW | Langerringen |

Die Config enthält nur MaStR-Nummern und Pegel, keine Betreibernamen.

## Rahmen

- Keine neuen Composer- oder npm-Pakete.
- Eine Migration (Tabelle `river_flow`). Vor dem Anlegen prüfen, dass die Versionsnummer frei ist.
- Kein neuer Cronjob bei all-inkl: Der Abruf hängt am 15-Minuten-Cron der Einstrahlung und läuft höchstens einmal je
  Stunde.
- Externe HTTP-Calls sind in Tests gemockt.
- Alle Annahmen liegen in der Config und stehen auf `/methodik` und in `/api/meta`.
- Die API gibt nur die Summe über alle Anlagen aus, keine Werte je Anlage.

## Daten

### Tabelle `river_flow`

| Spalte | Typ | Bedeutung |
|---|---|---|
| `id` | int | Schlüssel |
| `gauge` | string(32) | Schlüssel des Pegels aus der Config, z. B. `tuerkheim` |
| `measured_at` | datetime (UTC) | Zeitpunkt des Messwerts |
| `flow_m3s` | float | Abfluss in m³/s |

Eindeutig über (`gauge`, `measured_at`). Ein erneut gelieferter Zeitpunkt überschreibt den Wert, weil HND Rohdaten
nachträglich korrigieren kann. Zeilen älter als 400 Tage löscht der Updater.

### `HndClient`

Holt die Tabelle eines Pegels und gibt eine Liste aus Zeitpunkt und Abfluss zurück.

- Liest die Zeilen der Tabelle mit der Klasse `tblsort`: erste Zelle Datum, zweite Zelle Wert.
- Zeilen ohne Zahl (leer, Strich) werden übersprungen.
- Die Zeitstempel gelten als Europe/Berlin und werden nach UTC umgerechnet. Ob HND im Sommer MESZ schreibt, steht
  nicht auf der Seite; das prüft der Betreiber nach der Zeitumstellung (siehe „Schritte des Betreibers“).
- Keine Tabelle oder keine einzige gültige Zeile: Ausnahme mit klarer Meldung, damit ein Formatbruch auf `/status`
  auffällt.
- Timeout und User-Agent wie bei den anderen Clients. Keine Kontaktdaten im User-Agent.

### `RiverFlowUpdater`

`updateIfDue()` folgt dem Muster von `WeatherUpdater`:

- Läuft nur, wenn der letzte erfolgreiche Lauf älter als `app.hydro.interval_minutes` (60) ist.
- Legt einen `ImportRun` mit dem neuen `ImportType::Hydro` (`hydro`) an, holt jeden Pegel aus der Config und schreibt
  die Werte per Upsert.
- Schlägt ein Pegel fehl, werden die übrigen trotzdem gespeichert; der Lauf gilt dann als fehlgeschlagen und nennt den
  Pegel in der Meldung.
- Der Lauf bleibt nie im Zustand „running“, auch nicht bei Datenbankfehlern.
- Aufruf im `CronController` neben Wetter und Strommix, mit eigenem `try`, damit ein Fehler die Einstrahlung nicht
  berührt.

## Modell

Leistung je Einheit = Nennleistung netto × min(1, Q ÷ Q_Ausbau).

- Q ist der jüngste Abfluss des zugeordneten Pegels, Q_Ausbau der kalibrierte Ausbauabfluss dieses Pegels
  (`design_flow`).
- Die Leistung der Stadt ist die Summe über alle Einheiten in Betrieb, die einem Pegel zugeordnet sind.
- Eine Einheit in Betrieb ohne Zuordnung zählt nicht mit. `/status` nennt ihre Anzahl als Hinweis.
- Fehlt `design_flow` bei einem Pegel, gibt es keine Leistung (`null`), und die Kachel erscheint nicht.
- Ist der jüngste Wert eines Pegels älter als `app.hydro.max_age_minutes` (180), gilt die Leistung als nicht aktuell
  (`null`); die Kachel zeigt dann „keine aktuellen Daten“.
- Kein eigener Abschlag für Restwasser: Die Kalibrierung auf die Volllaststunden deckt ihn mit ab. Das steht so auf
  `/methodik`.

Die Klasse `HydroModel` rechnet nur; sie kennt weder Datenbank noch HTTP.

### Config

```yaml
app.hydro.full_load_hours: 4132
app.hydro.full_load_hours_source: 'Energienutzungsplan (bifa, 27.03.2025), Tabelle 29: 21.361 MWh/a bei 5.170 kW'
app.hydro.interval_minutes: 60
app.hydro.max_age_minutes: 180
app.hydro.calibration_years: 10
app.hydro.gauges:
    tuerkheim:
        name: 'Türkheim'
        river: 'Wertach'
        url: 'https://www.hnd.bayern.de/pegel/iller_lech/tuerkheim-12406008/tabelle?methode=abfluss&setdiskr=15'
        design_flow: ~
    langerringen:
        name: 'Langerringen'
        river: 'Singold'
        url: 'https://www.hnd.bayern.de/pegel/iller_lech/langerringen-12483009/tabelle?methode=abfluss&setdiskr=15'
        design_flow: ~
app.hydro.units:
    SEE989743813804: tuerkheim
    SEE907913889855: langerringen
    SEE969245981102: langerringen
    SEE993568080037: langerringen
    SEE924626544192: langerringen
    SEE982604872385: langerringen
app.status.hydro_warn_minutes: 180
app.status.hydro_error_minutes: 720
```

## Kalibrierung

Befehl `app:hydro:calibrate <pegel> <datei>`.

- Liest die Tageswerte des GKD-Downloads (ISO 8859-1). Das genaue Format ist noch nicht bekannt; der Parser entsteht
  gegen die echten Dateien des Betreibers, ein gekürzter Ausschnitt dient als Fixture.
- Nimmt die letzten `app.hydro.calibration_years` vollen Kalenderjahre. Ein Jahr mit mehr als 10 fehlenden Tagen
  wird ausgelassen und genannt; fehlende Tage in den übrigen Jahren zählen mit dem Jahresmittel.
- Sucht Q_Ausbau per Bisektion, sodass die mittleren Volllaststunden je Jahr, also Σ min(1, Q_Tag ÷ Q_Ausbau) × 24,
  gleich `app.hydro.full_load_hours` sind.
- Gibt Q_Ausbau, die Volllaststunden je Jahr und die ausgelassenen Jahre aus. Schreibt nichts: Der Betreiber trägt den
  Wert als `design_flow` in die Config ein und committet ihn.
- Liefert die Reihe selbst bei beliebig kleinem Q_Ausbau weniger als die Zielstunden, bricht der Befehl mit einer
  Meldung ab.

Hinweis zur Genauigkeit: Kalibriert wird mit Tagesmitteln, gerechnet wird live mit 15-Minuten-Werten. Bei
schwankendem Abfluss (Kraftwerksbetrieb oberhalb von Türkheim) weicht die Jahressumme deshalb leicht vom Ziel ab.
Das steht auf `/methodik`.

## API

### `GET /api/hydro`

```json
{
  "nowKw": 1840.0,
  "shareOfCapacity": 0.667,
  "consumptionShare": 0.21,
  "asOf": "2026-12-20T11:30:00+01:00",
  "capacityKw": 2760.0,
  "units": 6,
  "gauges": [
    {"key": "tuerkheim", "name": "Türkheim", "river": "Wertach", "flowM3s": 8.33, "asOf": "2026-12-20T11:30:00+01:00"}
  ],
  "day": {
    "date": "2026-12-20",
    "points": [{"time": "2026-12-20T00:00:00+01:00", "kw": 2100.0}],
    "kwhSoFar": 22400.0
  },
  "assumptions": {"fullLoadHours": 4132, "source": "…", "calibrationYears": 10}
}
```

- `nowKw`, `shareOfCapacity` und `consumptionShare` sind `null`, solange nicht kalibriert ist oder die Daten zu alt
  sind. `asOf` ist der ältere der jüngsten Zeitpunkte der beteiligten Pegel.
- `consumptionShare` = Leistung ÷ geschätzter Verbrauch zum selben Zeitpunkt, aus dem bestehenden
  `ConsumptionEstimator`.
- `capacityKw` und `units` zählen nur zugeordnete Einheiten in Betrieb.
- `day.points`: 15-Minuten-Raster des lokalen Tages bis jetzt, ohne Prognose. Ein Punkt entsteht nur, wenn für jeden
  Pegel ein Wert zu diesem Zeitpunkt vorliegt.
- Cache wie die übrigen öffentlichen Endpoints, Eintrag in `config/openapi.json`.
- Zusätzlich zum Beispiel liefert die Antwort `calibrated` (bool), damit die Kachel „nicht kalibriert“ von „Daten zu alt“ unterscheiden kann.

### `GET /api/mix`

Neues Feld `hydroNowKw` (Zahl oder `null`), analog zu `solarNowKw`.

### `GET /api/meta`

Quelle „Hochwassernachrichtendienst Bayern / Gewässerkundlicher Dienst Bayern (LfU)“ mit Lizenz und die Annahmen der
Wasserkraft.

## Oberfläche

- **Kachel „Wasserkraft jetzt“** auf dem Dashboard: Leistung, darunter „rund X % des geschätzten Verbrauchs“ und der
  Stand. Kennzeichnung „Schätzung aus Abflusspegeln“ mit Link zu `/methodik`. Ohne Kalibrierung fehlt die Kachel, bei
  zu alten Daten zeigt sie „keine aktuellen Daten“.
- **Tageskurve:** eigene Linie für Wasserkraft in einer eigenen Farbe aus `docs/DESIGN.md`, mit Eintrag in der Legende
  und im Tooltip. Sie endet bei „jetzt“. Die PV-Linie und ihre Summen bleiben unverändert.
- **Strommix der Stadt:** zeigt den Live-Wert der Wasserkraft wie den der Sonne.
- **`/methodik`:** Abschnitt „Wasserkraft“ mit Modell, 4.132 Volllaststunden samt Quelle, Abweichung MaStR gegen
  Energienutzungsplan, Pegeln, dem Hinweis auf den Kraftwerkseinfluss in Türkheim und dem Hinweis auf Tagesmittel
  gegen 15-Minuten-Werte.
- **Footer:** Quellenangabe für die Pegeldaten.
- **`/status`:** Eintrag „Abfluss (HND Bayern)“ mit den Schwellen aus der Config, dazu der Hinweis auf nicht
  zugeordnete Einheiten.

## Fehlerfälle

| Fall | Verhalten |
|---|---|
| HND nicht erreichbar oder Formatbruch | Lauf fehlgeschlagen, `/status` wird nach den Schwellen gelb bzw. rot, Kachel nach 180 Minuten „keine aktuellen Daten“ |
| Ein Pegel fällt aus, der andere liefert | Leistung `null`, weil die Summe sonst zu klein wäre |
| Neue Wasserkraft-Einheit im MaStR ohne Zuordnung | zählt nicht mit, Hinweis auf `/status` |
| Einheit aus der Config ist stillgelegt oder fehlt | wird übergangen |
| `design_flow` fehlt | API liefert `null`, Kachel und Linie fehlen |

## Tests

- `HndClient`: Fixture aus der Probe-Seite (gekürzt), leere Zellen, Seite ohne Tabelle, Zeitumrechnung.
- `HydroModel`: unter und über Q_Ausbau, fehlende Zuordnung, fehlende Kalibrierung, veraltete Werte.
- Kalibrierung: Bisektion gegen eine kleine bekannte Reihe, ausgelassene Jahre, Abbruch ohne Lösung, Parser gegen den
  echten Ausschnitt.
- `RiverFlowUpdater`: nicht fällig, Erfolg, ein Pegel fehlgeschlagen, Datenbankfehler.
- Provider und Controller für `/api/hydro`, `/api/mix`, `/api/meta`, Status.
- Frontend: Kachel in allen drei Zuständen, Linie in der Tageskurve, Strommix, Methodik-Abschnitt.
- Abdeckung bleibt in Backend und Frontend über 80 %.

## Schritte des Betreibers

1. Vor dem Bau des Parsers: je Pegel die GKD-Tageswerte (Gesamtzeitraum, Tageswerte) herunterladen und nach
   `var/hydro/` legen.
2. Nach dem Bau: `app:hydro:calibrate` für beide Pegel ausführen, `design_flow` eintragen und committen.
3. Vor dem Veröffentlichen: Nutzungsbedingungen des HND gegenlesen (Lizenz der Messwerte, Regeln für automatische
   Abrufe) und den Quellenvermerk bestätigen.
4. Nach dem Deploy: auf `/status` prüfen, dass „Abfluss (HND Bayern)“ grün ist.
5. Nach der Zeitumstellung Ende März: Zeitstempel der HND-Tabelle gegen die Uhr prüfen (MESZ oder MEZ).

## Nicht in dieser Runde

Wasserkraft in der Eigenversorgungsquote, in Rekorden und `daily_generation`, im Rückblick, im Gedankenspiel, in der
CO₂-Rechnung, in „Beste Zeit für Strom“, im Widget, im Kiosk und in `/api/now`. Eine Prognose der Wasserkraft gibt es
nicht.
