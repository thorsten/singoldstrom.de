# Eigenversorgungsquote – Design

Stand: 18.12.2026 · Phase 6, Punkt „Eigenversorgungsquote“ in `docs/PLAN.md`

## Ziel

Das Dashboard zeigt, welchen Anteil seines Strombedarfs Schwabmünchen gerade und heute bilanziell aus den
eigenen Solaranlagen deckt: „Das deckt gerade rund X % des Strombedarfs der Stadt (geschätzt)“.

- **Bilanziell:** PV-Erzeugung in der Stadt ÷ Stromverbrauch in der Stadt. Ob der Strom physikalisch vor Ort
  verbraucht wird, spielt keine Rolle. Werte über 100 % sind möglich und werden nicht gekappt.
- **Nur PV:** Wasserkraft und Biogas schätzen wir nicht. Der Vergleichswert aus dem Energienutzungsplan (44 %,
  alle erneuerbaren Quellen) steht deshalb nur als Einordnung auf `/ueber`.
- Der Wert ist im UI immer als Schätzung gekennzeichnet; Methodik, Quelle und Annahmen stehen offen auf `/ueber`.

## Datengrundlage

**Jahresverbrauch** (Datenstand 2022) aus dem *Interkommunalen Energienutzungsplan und der kommunalen
Wärmeplanung für 17 Kommunen der LAG Begegnungsland Lech-Wertach und der ILE „Zwischen Lech und Wertach“*,
bifa Umweltinstitut, 27.03.2025, Kapitel 15 Schwabmünchen, Abbildung 100:

| Sektor | MWh/Jahr | Lastprofil |
|---|---|---|
| Haushalte | 17.300 | H25 (mit Dynamisierung) |
| Gewerbe, Industrie | 56.800 | 50 % G25, 50 % Bandlast (Anteil konfigurierbar) |
| Kommunal | 2.400 | G25 |
| **Summe** | **76.500** | |

Die Summe wird aus den Sektoren berechnet. Im Text des Berichts steht gerundet 76.400 MWh.

**Lastprofile:** BDEW-Standardlastprofile 2025 (H25, G25), veröffentlicht am 18.03.2025. Der Betreiber hat die
Nutzung freigegeben (18.12.2026). Aufbau der Excel-Datei:

- Tabellenblätter `H25`, `G25` (dazu `L25`, `P25`, `S25`, die wir nicht brauchen)
- Zeilen 5–100: 96 Viertelstunden (`00:00-00:15` … `23:45-00:00`), Spalte B
- Spalten C–AL: 12 Monate × 3 Tagestypen in der Reihenfolge `SA`, `FT`, `WT`
  (Samstag, Sonn- und Feiertag, Werktag); Zeile 3 enthält das Monatsdatum als Excel-Seriennummer
- Werte in kWh je Viertelstunde, normiert auf 1.000.000 kWh/Jahr
- H25: Dynamisierung anwenden, G25: nicht

Dynamisierung (H25), `t` = Tag im Jahr (1 … 365/366):

```
x = x₀ · (−3,92E−10 t⁴ + 3,20E−7 t³ − 7,02E−5 t² + 2,10E−3 t + 1,24)
```

## Berechnung

**Konvertierung (einmalig):** `bin/console app:load-profiles:convert <xlsx>` liest die Excel-Datei mit
`ZipArchive` und `SimpleXML` (keine neue Abhängigkeit) und schreibt `config/load-profiles/bdew-2025.json`:
`{ "H25": { "1": { "SA": [96 Werte], "FT": […], "WT": […] }, … "12": … }, "G25": … }` plus Metadaten (Quelle,
Normierung). Die JSON-Datei wird eingecheckt, die Excel-Datei nicht. Zur Laufzeit wird keine Excel-Datei gelesen.

**`LoadProfiles`** lädt die JSON-Datei und liefert den Profilwert für (Profil, Monat, Tagestyp, Viertelstunde).

**`DayTypeResolver`** bestimmt den Tagestyp eines lokalen Datums (Europe/Berlin):

- Sonntag und gesetzliche Feiertage in Bayern → `FT`: Neujahr, Heilige Drei Könige, Karfreitag, Ostermontag,
  1. Mai, Christi Himmelfahrt, Pfingstmontag, Fronleichnam, Mariä Himmelfahrt (in Schwabmünchen Feiertag),
  Tag der Deutschen Einheit, Allerheiligen, 1. und 2. Weihnachtstag. Ostern nach der Gauß'schen Osterformel
  (ohne `ext-calendar`, das auf dem Hosting nicht sicher verfügbar ist).
- Samstag sowie 24.12. und 31.12. (wenn kein Sonntag) → `SA`
- sonst → `WT`

**`ConsumptionEstimator`** (rein, ohne Datenbank) berechnet den Verbrauch in kW für eine Viertelstunde:

- Zeitkonvention wie bei den PV-Werten: Ein Wert mit Zeitstempel `T` (UTC) gilt für das Intervall `(T−15 min, T]`.
  Die Profil-Viertelstunde ergibt sich aus der lokalen Zeit von `T − 15 min`.
- Haushalte: `H25(Monat, Tagestyp, Slot) · Dynamisierung(t)` · Jahresverbrauch / 1.000.000
- Kommune und G25-Anteil des Gewerbes: `G25(Monat, Tagestyp, Slot)` · Jahresverbrauch / 1.000.000
- Bandlast-Anteil: Jahresverbrauch ÷ Anzahl Viertelstunden des Jahres
- **Normierung pro Kalenderjahr:** Weil Dynamisierung und Kalender die Jahressumme leicht verschieben, wird
  jedes Profil auf das konkrete Jahr normiert (Summe über alle Viertelstunden des Jahres = Jahresverbrauch).
  Der Faktor wird pro Jahr und Profil einmal berechnet und im Speicher gehalten.
- kW = kWh je Viertelstunde × 4

**Quote:**

- `shareNow` = aktuelle PV-Schätzung (kW) ÷ Verbrauch derselben Viertelstunde (kW)
- `shareToday` = PV-Energie heute bis zur letzten Schätzung ÷ Verbrauch über dieselben Viertelstunden

## Konfiguration (`config/packages/singoldstrom.yaml`)

```yaml
app.consumption.households_mwh: 17300
app.consumption.commercial_mwh: 56800
app.consumption.municipal_mwh: 2400
# Anteil von Gewerbe/Industrie, der als Bandlast (rund um die Uhr konstant) statt nach G25 verteilt wird
app.consumption.commercial_band_share: 0.5
app.consumption.source_title: 'Interkommunaler Energienutzungsplan und kommunale Wärmeplanung LAG Begegnungsland Lech-Wertach / ILE Zwischen Lech und Wertach, bifa Umweltinstitut, 2025'
app.consumption.source_url: 'https://schwabmuenchen.de/wp-content/uploads/2025/06/550629_bifa_iENP_KWP_LechWertach_Gem-einden_Gemeindeteil-Schwabmuenchen.pdf'
app.consumption.data_year: 2022
# Einordnung auf /ueber: Anteil erneuerbarer Erzeugung (alle Quellen) am Verbrauch laut Bericht
app.consumption.report_renewable_share: 0.44
```

## API

- **`GET /api/summary`** bekommt einen Block:
  ```json
  "consumption": { "nowKw": 9120.5, "shareNow": 0.36, "shareToday": 0.21 }
  ```
  Ohne PV-Schätzung (noch keine Daten): `null` für die Anteile.
- **`GET /api/meta`**: neue Quelle `consumption` (bifa Energienutzungsplan) und `load-profiles` (BDEW
  Standardlastprofile 2025); in `assumptions` ein Block `consumption` mit den drei Sektorwerten,
  `commercialBandShare`, `dataYear`, `reportRenewableShare`, `annualMwh`.

## UI

- **Hero:** unter der kW-Zahl die Zeile „Das deckt gerade rund **X %** des Strombedarfs der Stadt
  (geschätzt)“. Liefert PV nichts (nachts), stattdessen „Heute bisher: **Y %** des Strombedarfs aus Sonnenstrom“.
- **Neue Kachel** in der Reihe „Heute bisher / Prognose heute / Gestern“: „Eigenversorgung heute: Y %“.
- **`/ueber`:** Abschnitt „Eigenversorgung“: Rechenweg, Quelle mit Datenstand, Sektorwerte und Lastprofile,
  Bandlast-Anteil, Hinweis „bilanziell, nur PV“, Einordnung mit den 44 % aus dem Bericht.
- Footer: Quelle „Stromverbrauch: Energienutzungsplan Lech-Wertach (bifa, 2025); Lastprofile: BDEW“.

Bewusst nicht enthalten: Verbrauchslinie im Tagesverlauf (später möglich).

## Tests

- Konvertierung: kleine Excel-Fixture (wenige Zellen, gleiche Struktur) → erwartetes JSON; fehlendes
  Tabellenblatt → Fehler.
- `DayTypeResolver`: Ostern 2026 und 2027, Fronleichnam, Mariä Himmelfahrt, 24.12. an Werktag und an Sonntag,
  normaler Samstag/Werktag.
- `ConsumptionEstimator`: Jahressumme 2026 über alle Viertelstunden = 76.500 MWh (± 0,1 %); Werktagmittag >
  Sonntagmittag beim Gewerbe; Bandlast konstant; Sommer-/Winterzeitumstellung ohne Lücke.
- Quote: feste PV- und Verbrauchswerte → `shareNow`, `shareToday`; Nacht und fehlende Daten.
- API: `summary.consumption` und `meta.assumptions.consumption` im funktionalen Test.
- Frontend: Hero-Zeile Tag/Nacht, Kachel, `/ueber`-Abschnitt (Vitest).

## Offene Punkte

- Excel-Datei liegt ungetrackt in `docs/`; vor dem Commit nach `var/slp/` verschieben (nicht einchecken).
- Sektorwerte aktualisieren, sobald neuere Zahlen veröffentlicht werden.
