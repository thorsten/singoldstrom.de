# Gedankenspiel mit Windkraft – Entwurf

Stand: 20.12.2026. Status: vom Betreiber freigegeben und umgesetzt am 20.12.2026.

## Ziel

Das Gedankenspiel auf `/szenario` beantwortet heute: „Was wäre mit mehr Sonne und mehr Speicher?“ Ein dritter Regler
ergänzt Windkraft. Besucher sehen, wie stark Wind die zeitgleiche Deckung im Winter und in der Nacht hebt, also genau
dort, wo Sonne und Speicher wenig ausrichten.

Erfolg heißt: Mit dem Regler auf 0 ändert sich nichts gegenüber heute. Mit Windrädern steigen die Kennzahlen
nachvollziehbar, und die Seite sagt deutlich, dass es in Schwabmünchen kein Windrad gibt und das Modell nichts über
Standorte oder Genehmigungen aussagt.

## Entscheidungen des Betreibers (20.12.2026)

- Regler in **Windrädern**, 0 bis 5, Schrittweite 1. Die Leistung steht daneben.
- Feste Annahme: eine **Schwachwindanlage mit 5,5 MW und 160 m Nabenhöhe**. Kein Hersteller, kein Modellname.
- Hinweis direkt am Regler: „In Schwabmünchen steht kein Windrad. Das Gedankenspiel sagt nichts darüber, ob und wo
  eines gebaut werden dürfte.“
- Der Ertrag wird vorsichtig angesetzt (pauschaler Abschlag).

## Rahmen

- Keine neuen Composer- oder npm-Pakete, keine Migration, kein neuer Endpoint, kein neuer Cronjob.
- Zur Laufzeit gibt es weiterhin keinen externen Abruf. Der Wind steckt wie die Sonne im Referenzjahr
  (`config/scenario/reference-2025.json`), gebaut mit `app:scenario:build-reference`.
- Externe HTTP-Calls sind in Tests gemockt.
- Alle Annahmen liegen in der Config und stehen auf `/methodik` und in `/api/meta`.
- Eine Referenzdatei ohne Wind bleibt gültig: Dann fehlt nur der Wind-Regler.

## Modell

### Windgeschwindigkeit

Quelle ist die Open-Meteo Historical Weather API, dieselbe wie für die Sonne, am selben Ort
(`app.city.latitude`, `app.city.longitude`): stündliche `wind_speed_100m` in m/s (`wind_speed_unit=ms`, `timezone=GMT`), ein Abruf je Jahr.

Die Werte gelten zum Zeitstempel. Für die Stunde, die an einem Zeitstempel endet, gilt der Mittelwert aus diesem und
dem vorigen Wert. Fehlt einer von beiden, zählt die Stunde mit 0.

Von 100 m auf Nabenhöhe rechnet das Potenzgesetz um: `v_Nabe = v_100 × (Nabenhöhe ÷ 100)^α`, mit α = 0,2
(Binnenland). Bei 160 m sind das rund 10 % mehr Wind.

### Leistungskurve

Eine allgemeine Kurve für Schwachwindanlagen, keine Herstellerkurve:

- unter 3 m/s: 0
- 3 bis 11 m/s: `(v³ − 3³) ÷ (11³ − 3³)` der Nennleistung
- 11 bis 25 m/s: Nennleistung
- ab 25 m/s: 0 (Sturmabschaltung)

### Abschlag

Der Ertrag wird mit dem Faktor 0,85 multipliziert. Er steht pauschal für Stillstand, Leitungsverluste und
Abschaltungen (Schall, Schatten, Fledermäuse). Mehrere Windräder schatten sich im Modell nicht gegenseitig ab.

### Ergebnis

Im Referenzjahr steht `windPerKw`: je Stunde die Erzeugung in kWh je kW Nennleistung, nach Abschlag, auf fünf
Stellen gerundet. Die Summe über das Jahr sind die Volllaststunden.

### Plausibilität

Für Bayerisch-Schwaben sind bei solchen Anlagen grob 1.800 bis 2.600 Volllaststunden üblich (Größenordnung aus dem
Wissen des Assistenten, nicht aus einer geprüften Quelle). Der Befehl gibt die Volllaststunden aus. Liegt der Wert
außerhalb, wird **nicht** nachkalibriert: Der Betreiber entscheidet, ob α oder der Abschlag angepasst werden, und die
Begründung kommt in `docs/DECISIONS.md`.

Das Wettermodell kennt keine einzelnen Standorte. Der Jahresertrag ist deshalb nur grob richtig. Für ein
Gedankenspiel reicht das, als Planungsgrundlage nicht. Das steht so auf `/methodik`.

## Config

Neu in `config/packages/singoldstrom.yaml`:

```yaml
# Gedankenspiel: gedachtes Windrad (Schwachwindanlage, keine Herstellerangabe)
app.scenario.wind.turbine_kw: 5500
app.scenario.wind.hub_height_m: 160
app.scenario.wind.max_turbines: 5
app.scenario.wind.shear_exponent: 0.2
app.scenario.wind.cut_in_ms: 3.0
app.scenario.wind.rated_ms: 11.0
app.scenario.wind.cut_out_ms: 25.0
app.scenario.wind.loss_factor: 0.85
```

## Backend

- **`src/Scenario/ArchiveWindClient.php`** (neu): ein Abruf `wind_speed_100m` für ein Jahr; Rückgabe
  Unix-Zeitstempel → m/s oder `null`.
- **`src/Scenario/WindPowerCurve.php`** (neu): reine Rechnung. `perKw(float $speed100m): float` liefert den Anteil
  der Nennleistung nach Höhenumrechnung, Kurve und Abschlag. Eigene Unit-Tests für die vier Abschnitte und die
  Grenzen.
- **`ReferenceYearBuilder`**: baut zusätzlich `windPerKw` und `wind` (Annahmen zum Zeitpunkt des Baus:
  `turbineKw`, `hubHeightM`, `shearExponent`, `lossFactor`, `fullLoadHours`). Schlägt der Wind-Abruf fehl, entsteht
  die Datei **ohne** Wind, und das Ergebnis trägt den Grund. So bleibt der Jahresrückblick, den der Server im Januar
  selbst baut (`ReferenceYearUpdater`), vom Wind unabhängig.
- **`app:scenario:build-reference`**: meldet am Ende „Wind: 2.143 Volllaststunden“ oder „Wind: nicht verfügbar
  (Grund)“. Im zweiten Fall endet der Befehl mit Fehlercode, die Datei wird trotzdem geschrieben.
- **`ReferenceYear`**: liest `windPerKw` optional. Fehlt das Feld, hat es die falsche Länge oder enthält es etwas
  anderes als Zahlen, ist es `null`; Sonne und Verbrauch bleiben nutzbar.
- **`ScenarioProvider`** (`GET /api/scenario`): zusätzlich `windPerKw` (Liste oder `null`) und
  `assumptions.wind` mit `turbineKw`, `hubHeightM`, `maxTurbines`, `lossFactor`. Ohne Wind im Referenzjahr ist
  `assumptions.wind` `null`.
- **`ScenarioAssumptions`** (`/api/meta`): die Wind-Annahmen für `/methodik`.
- `config/openapi.json`: Beispiel und Beschreibung von `/api/scenario` ergänzen.

## Frontend

- **`lib/scenario.ts`**: `SimulationInput` bekommt `windPerKw?: number[]` und `windKw: number`. Erzeugung je Stunde =
  Sonne + Wind; Speicherlogik unverändert. `SimulationResult` bekommt `windMwh`. `pvMwh` bleibt.
- **`ScenarioPage`**: dritter Regler „Windräder: 2 (11 MW)“, 0 bis `maxTurbines`, nur wenn `windPerKw` vorhanden ist.
  Darunter der Hinweis des Betreibers. Neue Voreinstellung „Ein Windrad“. „Heute“ setzt alle drei Regler auf 0.
- Kennzahlen: Die bestehenden Werte (bilanziell, zeitgleich gedeckt) rechnen mit Sonne und Wind. Neu ist eine Zeile
  „Erzeugung Wind im Jahr“, sobald der Regler über 0 steht.
- Monatsbalken: unverändert eine Säule je Monat (zeitgleiche Deckung), keine zweite Farbe. Der Effekt des Winds zeigt
  sich an den Wintermonaten.
- **`/methodik`**, Abschnitt „Gedankenspiel“: Quelle, Höhenumrechnung, Kurve, Abschlag, Grenzen des Modells, kein
  Windrad im Bestand.

## Fehlerfälle

- Referenzdatei ohne `windPerKw` (heutiger Stand bis zum Neubau): Seite wie bisher, kein Wind-Regler.
- `windPerKw` mit falscher Länge: wie ohne Wind.
- Wind-Abruf scheitert beim Bau: Datei ohne Wind, Befehl meldet den Grund.
- Lücken in der Windreihe: betroffene Stunden zählen mit 0, der Befehl nennt die Anzahl.

## Tests

- `WindPowerCurve`: 0 unter Einschaltwind, kubischer Anstieg, Nennleistung, Sturmabschaltung, Höhenumrechnung,
  Abschlag.
- `ArchiveWindClient`: Anfrage-Parameter, Parsen, Fehlerantwort (gemockt).
- `ReferenceYearBuilder`: mit Wind, mit fehlgeschlagenem Wind-Abruf, mit Lücken.
- `ReferenceYear`: Datei ohne Wind, mit Wind, mit kaputter Windreihe.
- `/api/scenario` und `/api/meta`: mit und ohne Wind.
- `simulate`: Wind 0 ergibt exakt das bisherige Ergebnis; Wind deckt Nachtstunden; `windMwh` stimmt.
- `ScenarioPage`: Regler erscheint nur mit Wind, Hinweis steht da, Voreinstellungen.

## Nicht Teil dieses Entwurfs

- Kein Wind in Live-Kachel, Tageskurve, Strommix der Stadt oder Jahresrückblick: Es gibt keine Anlage.
- Keine Standortkarte, keine Aussage zu Vorranggebieten oder Abständen.
- Keine Kosten, keine Wirtschaftlichkeit.

## Schritte des Betreibers

Vor dem Bau, weil die Sandbox Open-Meteo nicht erreicht:

```
curl -s 'https://archive-api.open-meteo.com/v1/archive?latitude=48.1789&longitude=10.7578&hourly=wind_speed_100m&wind_speed_unit=ms&start_date=2025-01-01&end_date=2025-01-02&timezone=GMT' -o var/wind_archive.json
```

Daran wird geprüft, dass der Parameter existiert und wie die Antwort aussieht. Daraus entsteht das Test-Fixture.
Erledigt am 20.12.2026: 48 Stundenwerte in m/s, Fixture `tests/Fixtures/open-meteo/archive-wind.json`.

Nach dem Bau:

- `app:scenario:build-reference` für 2025 laufen lassen, Volllaststunden ansehen, Datei committen.
- `/szenario` ansehen: Regler, Hinweis, Wintermonate.

## Abweichungen bei der Umsetzung (20.12.2026)

- Die Windreihe baut eine eigene Klasse `WindYearBuilder`; `ReferenceYearBuilder` ruft sie auf.
- `ReferenceYearBuilder` liefert bei einem fehlgeschlagenen Wind-Abruf den Schlüssel `windError`. Der Befehl schreibt
  ihn nicht in die Datei; der Server-Bau für den Jahresrückblick (`var/review`) behält ihn zur Diagnose.
- Der Block `wind` in der Referenzdatei enthält zusätzlich `missingHours`.
- `/api/meta` nennt unter `assumptions.scenario.wind` alle Parameter der Kennlinie.
