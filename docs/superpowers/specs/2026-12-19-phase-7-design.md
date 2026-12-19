# Phase 7: Mitmachen, Spielen, Kontext – Entwurf

Stand: 19.12.2026. Gehört zu Phase 7 in `docs/PLAN.md` und umfasst die fünf offenen Punkte:
„Meine Anlage fehlt?“, Umrechnungen mit trockenem Humor, „Was macht die Stadt selbst?“, Szenario-Regler und
E-Auto-Anteil im Zeitverlauf. Der Betreiber hat den Entwurf am 19.12.2026 im Chat freigegeben.

Umsetzung in dieser Reihenfolge, ein Commit (bzw. eine kleine Commit-Folge) je Punkt:
1. „Meine Anlage fehlt?“ → 2. Umrechnungen → 3. Stadt selbst → 4. Szenario-Regler → 5. E-Auto-Anteil.
„Stadt selbst“ kommt vor dem Szenario, nutzt für den Jahresertrag aber das Referenzjahr aus Punkt 4. Bis die
Referenzdatei existiert, fällt der Jahresertrag auf einen konfigurierten spezifischen Ertrag zurück (siehe 3).

## Rahmen für alle Punkte

- Keine personenbezogenen Daten. Neue Datenquellen nur mit Quellenangabe im Footer und Methodik auf `/ueber`.
- Externe HTTP-Calls (Open-Meteo-Archiv, KBA/ArcGIS) in Tests immer gemockt. Fixtures folgen der dokumentierten
  Struktur der APIs. Die Sandbox hat keinen Netzzugang; echte Antworten ersetzen die Fixtures, sobald der
  Betreiber die Befehle lokal ausführt.
- Neue Migrationen: Versionsnummer vorher auf Kollision prüfen.
- Alles im UI auf Deutsch, Schätzungen als solche gekennzeichnet.

## 1. „Meine Anlage fehlt?“

**Ziel:** Wer seine Anlage nicht im Dashboard wiederfindet, erfährt, wie man sie im Marktstammdatenregister
einträgt und warum es dauern kann, bis sie erscheint.

- Neue Route `/meine-anlage` (Frontend `ROUTES` in `App.tsx` und `FrontendController`), Seite `MyUnitPage` auf
  Basis von `ProsePage`. Titel „Meine Anlage fehlt? – Singoldstrom“.
- Inhalt:
  - Jede Stromerzeugungsanlage, also auch jede PV-Anlage und jedes Balkonkraftwerk, gehört ins MaStR. Frist:
    ein Monat nach Inbetriebnahme (§ 5 MaStRV).
  - Balkonkraftwerke: vereinfachte Registrierung direkt im MaStR, keine separate Anmeldung beim Netzbetreiber
    nötig (seit Solarpaket I, 2024). Formulierung neutral, mit Link auf die Hilfeseiten der Bundesnetzagentur.
  - Kurz die Schritte: Konto im MaStR anlegen, Anlage registrieren, Daten prüfen.
  - Link `https://www.marktstammdatenregister.de/MaStR`.
  - Singoldstrom importiert den Registerauszug wöchentlich. Neue Einträge erscheinen also frühestens nach dem
    nächsten Import, und nur mit Gemeindeschlüssel bzw. Postleitzahl Schwabmünchen.
  - Hinweis: Einzelne kleine Anlagen erscheinen nie einzeln, nur in den Summen.
- Verlinkt aus: Footer, Satz „Neu diese Woche“ (Link „Meine Anlage fehlt?“), unter dem Ausbau-Diagramm.
- Tests: Route rendert, Seitentitel, Link zum MaStR vorhanden.

## 2. Umrechnungen mit trockenem Humor

**Ziel:** Unter der Live-Zahl steht ein rotierender Satz, der den heutigen Ertrag greifbar macht.

**Faktoren** in `config/packages/singoldstrom.yaml` unter `app.equivalents`, je Eintrag `kwh` (Energie pro
Einheit), `label` (Singular/Plural) und `source`:

| Schlüssel | Bedeutung | Vorschlag | Quelle |
|---|---|---|---|
| `household_day` | Tagesverbrauch eines Haushalts | 3.000 kWh/Jahr ÷ 365 ≈ 8,2 kWh | Annahme, vor dem Launch vom Betreiber zu bestätigen |
| `ev_100km` | 100 km mit dem E-Auto | 18 kWh | ADAC Ecotest, Mittelwert inkl. Ladeverluste |
| `coffee` | Tasse Kaffee (Vollautomat) | 0,025 kWh | Annahme, Größenordnung |
| `phone_charge` | Handy einmal voll laden | 0,015 kWh | Annahme, Größenordnung |

Die Haushaltszahl der Stadt fehlt, deshalb rechnen wir mit einem Durchschnittshaushalt statt mit
17.300 MWh ÷ Haushalte. Werte und Quellen kann der Betreiber in der Config ändern, ohne Code anzufassen.

- Backend: `MetaProvider` liefert die Faktoren unter `equivalents` in `/api/meta` mit.
- Frontend: `lib/equivalents.ts` mit reinen Funktionen. Templates, z. B.:
  - „Das reicht für den Tagesbedarf von {n} Haushalten.“
  - „Damit fährt ein E-Auto {n} km. Einmal zum Mond ist trotzdem noch nicht drin.“ (Mond-Zusatz nur, wenn
    die Strecke unter 384.400 km bleibt)
  - „Genug für {n} Tassen Kaffee. Müdigkeit ist damit offiziell kein Energieproblem mehr.“
  - „Oder {n} Handyladungen. Das Ladekabel suchen muss man trotzdem selbst.“
  Die Witze zielen nie auf Personen oder Institutionen (kein Rathaus, keine Stadtverwaltung).
  Formatierung mit `format.ts` (deutsche Tausenderpunkte, große Zahlen als „2,3 Mio.“). Bei 0 kWh (nachts,
  vor Sonnenaufgang) erscheint kein Satz.
- Komponente `EquivalentLine` unter `LiveTile`, Basis `live.todayKwhSoFar`. Wechsel alle 8 s, `aria-live="off"`.
  Bei `prefers-reduced-motion: reduce` kein automatischer Wechsel, es bleibt beim ersten Satz.
- `/ueber`: Tabelle der Faktoren mit Quellen.
- Tests: Template-Auswahl und Rundung, Grenzfälle (0, sehr groß), Rotation mit Fake-Timern,
  reduced motion, Meta-Provider liefert die Faktoren.

## 3. Was macht die Stadt selbst?

**Ziel:** Eine sachliche Tabelle der PV-Anlagen, die die Stadt Schwabmünchen oder ihre Eigenbetriebe betreiben.

**Auswahl der Betreiber:** Config-Liste `app.mastr.municipal_operators` mit MaStR-Nummern (`ABR…`). Kein
Namensmuster. Zum Befüllen gibt es den Befehl `app:mastr:operators <export>`: Er liest `Marktakteure_*.xml`
und `EinheitenSolar_*.xml` und listet alle Betreiber mit Anlagen in Schwabmünchen, **die keine natürlichen
Personen sind** (Personenart aus dem Katalog), mit Name, MaStR-Nummer, Anzahl Anlagen und kWp. Die Ausgabe
landet nur in der Konsole, nicht in der Datenbank. Natürliche Personen werden schon beim Lesen übersprungen.

**Extract:**
- `MastrExtractor` lädt zusätzlich die Personenart der konfigurierten Betreiber aus `Marktakteure_*.xml`.
  Ein konfigurierter Betreiber, der dort als natürliche Person geführt wird, wird ignoriert; das
  `ExtractResult` zählt das als Warnung (`municipalOperatorIsPerson`).
- `PvUnitRecordFactory`: Ist `AnlagenbetreiberMastrNummer` in der Liste, setzt sie `municipal = true` und
  übernimmt `NameStromerzeugungseinheit` (getrimmt, max. 120 Zeichen) als `municipalName`. Für alle anderen
  Anlagen bleibt beides leer: kein Name, kein Betreiber. Koordinaten werden wie bisher nur ab der
  konfigurierten Mindestleistung übernommen.
- `PvUnitRecord` und das JSON des Extracts bekommen `municipal` (bool) und `municipalName` (string|null).
  Ältere JSON-Dateien ohne die Felder bleiben lesbar (Default `false`/`null`).

**Datenbank:** `pv_unit.municipal` (BOOLEAN, Default 0) und `pv_unit.municipal_name` (VARCHAR(120), NULL).
Neue Migration.

**API:** `GET /api/municipal`, gecacht wie die übrigen Endpoints:

```json
{
  "units": [
    { "name": "PV Grundschule", "kwp": 49.5, "commissionedYear": 2012, "estimatedAnnualKwh": 48000, "status": "operating" }
  ],
  "totals": { "count": 7, "kwp": 312.4, "estimatedAnnualKwh": 301000 },
  "specificYieldKwhPerKwp": 970,
  "specificYieldSource": "reference-2025"
}
```

- Nur Anlagen mit `UnitStatus::counts()`. Sortiert nach kWp absteigend.
- Leerer oder nichtssagender Name (leer, nur Ziffern, gleich der MaStR-Nummer) → `null`, das Frontend zeigt
  „Anlage 1, 2, …“.
- Jahresertrag = kWp × spezifischer Ertrag. Spezifischer Ertrag = Jahressumme `pvPerKwp` aus der
  Referenzdatei (Punkt 4); fehlt die Datei, `app.municipal.fallback_specific_yield` (950 kWh/kWp) mit
  `specificYieldSource: "config"`. Bewusst der Flottenmittelwert, nicht die Ausrichtung der einzelnen Anlage.
- Ist die Liste in der Config leer, liefert der Endpoint `units: []`, und das Frontend blendet den Abschnitt aus.

**Frontend:** Abschnitt „Was macht die Stadt selbst?“ auf der Startseite unterhalb der Nutzungssegmente.
Tabelle mit Name, kWp, Baujahr, geschätztem Jahresertrag und Summenzeile; ein Satz zur Methodik. Keine Karte,
keine Wertung, kein Vergleich mit anderen Kommunen. `/ueber` erklärt Auswahl und Ertragsschätzung.

**Tests:** Factory (städtisch mit Name, nicht städtisch ohne Name), Extractor mit Fixture `Marktakteure_1.xml`
(Organisation, natürliche Person in der Config → Warnung), `operators`-Befehl, Import der neuen Felder,
Provider (Sortierung, Namensbereinigung, beide Ertragsquellen), Frontend-Abschnitt inkl. ausgeblendetem Zustand.

## 4. Szenario-Regler

**Ziel:** Auf `/szenario` kann man mit zusätzlicher PV und zusätzlichem Speicher spielen und sieht, wie sich
die Jahresquote ändert. Klar als Gedankenspiel gekennzeichnet.

**Referenzjahr:**
- Befehl `app:scenario:build-reference --year=2025`. Holt für jedes Ausrichtungs-Bucket der aktuellen Flotte
  (`OrientationBucketBuilder`) die stündliche `global_tilted_irradiance` des Jahres aus dem Open-Meteo-Archiv
  (`https://archive-api.open-meteo.com/v1/archive`, Parameter `hourly`, `tilt`, `azimuth`, `start_date`,
  `end_date`, `timezone=UTC`). Wie beim Live-Client eine Anfrage nach der anderen.
- Rechnet mit dem vorhandenen `GenerationEstimator` die Flottenleistung je Stunde und teilt sie durch die
  installierte kWp → `pvPerKwp` (kWh je kWp und Stunde).
- Stündliche Last aus `ConsumptionEstimator` für dasselbe Jahr (Viertelstunden zu Stunden gemittelt) →
  `consumptionKw`.
- Schreibt `config/scenario/reference-2025.json`: `{ year, generatedAt, source, fleetKwpAtBuild, pvPerKwp[8760],
  consumptionKw[8760] }` (8784 Werte in Schaltjahren). Die Datei wird eingecheckt; zur Laufzeit gibt es keinen
  externen Call. Der Befehl braucht Netz und läuft deshalb lokal beim Betreiber.
- Welche Datei gilt, steht in `app.scenario.reference_file`.

**API:** `GET /api/scenario`, lange gecacht (1 Tag):

```json
{
  "year": 2025,
  "pvPerKwp": [0, 0, …],
  "consumptionKw": [7120.5, …],
  "current": { "pvKwp": 25100, "pvUnits": 2045, "storageKwh": 26000, "storageUnits": 898 },
  "assumptions": { "roundTripEfficiency": 0.9, "strategy": "greedy", "gridCharging": false }
}
```

Fehlt die Referenzdatei, antwortet der Endpoint mit 503 und `{"error": …}`; die Seite zeigt dann einen Hinweis
statt der Regler.

**Simulation** (`frontend/src/lib/scenario.ts`, reine Funktion, eigene Tests):
- Eingabe: Reihen, PV in kWp, Speicher in kWh, Wirkungsgrad.
- Je Stunde: `pv = pvPerKwp × kWp`. Überschuss lädt den Speicher (Ladeverluste: √η beim Laden, √η beim
  Entladen), Defizit entlädt ihn. Keine Lade-/Entladeleistungsgrenze, Start leer, kein Netzladen.
- Ausgabe:
  - **bilanziell**: Σ PV ÷ Σ Last (unabhängig vom Speicher, nicht gekappt)
  - **zeitgleich gedeckt**: Σ (direkt genutzte PV + Speicherentladung) ÷ Σ Last
  - Jahres-PV in MWh
- Vereinfachung, offen benannt: alle Speicher der Stadt als ein gemeinsamer Speicher. In Wirklichkeit dient
  ein Hausspeicher nur seinem Haus; die zeitgleiche Deckung ist deshalb eine Obergrenze.

**UI** (`ScenarioPage`, Route `/szenario`, verlinkt von der Eigenversorgungsquote auf der Startseite):
- Banner „Gedankenspiel, keine Prognose“.
- Regler „zusätzliche PV“: 0 bis +200 % des Bestands, Anzeige in MWp und %.
- Regler „zusätzlicher Speicher“: 0 bis 200 MWh.
- Voreinstellungen: „Heute“, „Doppelt so viel PV“ (+100 %), „Jede Anlage mit Speicher“
  ((pvUnits − storageUnits) × storageKwh ÷ storageUnits zusätzlich).
- Ergebnis: beide Quoten heute vs. Szenario, dazu ein Monatsbalken der zeitgleichen Deckung.
- Neuberechnung beim Ziehen über `useDeferredValue`; 8760 Schritte sind schnell genug.
- Annahmen (Wirkungsgrad, Strategie, Referenzjahr, Vereinfachung) unter den Reglern und auf `/ueber`.
- Kein „jedes zweite Dach“, solange das Dachpotenzial (Phase 8) fehlt.

**Tests:** Archiv-Client mit gemocktem HTTP, Builder (Summen, Schaltjahr, Stunden-Mittelung), Provider inkl.
503, Simulation (ohne Speicher = min(PV, Last); Speicher hebt die zeitgleiche Deckung; Wirkungsgrad greift;
bilanziell unabhängig vom Speicher), Seite mit Presets.

## 5. E-Auto-Anteil im Zeitverlauf

**Ziel:** „8,2 % der Pkw in Schwabmünchen fahren elektrisch, Anfang 2023 waren es 3,7 %.“ Dazu eine Linie für
Schwabmünchen und die Nachbarn neben der Ausbaukurve der Ladesäulen.

**Quelle:** KBA, „FZ Pkw mit Elektroantrieb Gemeinde“ (ArcGIS Feature Service, URL und Felder in `docs/PLAN.md`).

**Config:** `app.ev_share.municipalities`: Liste `{ ags, name }`. Schwabmünchen `09772200`; Nachbarn
Bobingen `09772125`, Königsbrunn `09772147`, Stadt Augsburg `09761000`. Die Nachbar-AGS sind ungeprüft und
werden beim ersten echten Abruf über das Feld `Gemeinde` kontrolliert; der Befehl warnt, wenn für eine AGS
keine Zeilen oder ein anderer Gemeindename kommen.

**Daten:**
- Entity `EvShare`: `ags` (8), `municipality`, `period` (DATE, erster Tag des Monats aus `JJJJ.MM`),
  `sharePercent` (FLOAT), `fetchedAt`. Unique (`ags`, `period`). Neue Migration.
- `KbaEvShareClient`: eine Abfrage mit `where=AGS IN (…)`, `outFields=AGS,Gemeinde,Berichtszeitpunkt,
  Pkw_Elektro_Anteil,ZS_Pkw_Elektro_Anteil`, `returnGeometry=false`, `f=json`. Zeilen mit gesetztem
  `ZS_Pkw_Elektro_Anteil` oder ohne Wert werden verworfen. Fehlerantworten (`error`-Objekt im JSON, HTTP ≠ 200)
  → Exception, nichts wird gelöscht.
- `EvShareUpdater`: Upsert je (ags, period), schreibt einen `ImportRun` mit neuem `ImportType::EvShare`.
- Abruf: Befehl `app:ev-share:fetch` und Cron-Endpoint `GET|POST /api/internal/cron/ev-share` (Token,
  `hash_equals`, wie der Irradiance-Cron). all-inkl-Cron monatlich.
- Datenstatus: veraltet, wenn der letzte erfolgreiche Lauf älter als `app.ev_share.max_age_days` (120) ist.

**API:** `GET /api/ev-share`:

```json
{
  "series": [ { "ags": "09772200", "name": "Schwabmünchen", "points": [ { "period": "2023-01", "share": 3.7 } ] } ],
  "fetchedAt": "2026-12-19",
  "primaryAgs": "09772200"
}
```

**Frontend** auf `/ladesaeulen`:
- Satz aus dem jüngsten und dem ältesten Wert Schwabmünchens („… Anfang 2023 waren es …“; „Anfang“ für
  Januar, sonst Monatsname).
- Liniendiagramm (Recharts wie die übrigen Diagramme, Farben aus dem Theme), Schwabmünchen hervorgehoben,
  Nachbarn gedämpft; daneben bzw. darunter die vorhandene Ausbaukurve der Ladepunkte. Tabelle als Alternative
  (`ChartTable`).
- Kein „E-Autos pro Ladepunkt“.
- Footer: „Datenquelle: Kraftfahrt-Bundesamt, Pkw mit Elektroantrieb (Gemeinden); Datenlizenz by-2-0
  (verlinkt); eigene Darstellung“.
- `/ueber`: Einschränkungen (nur Anteil, Elektro = BEV + PHEV + Brennstoffzelle, Zulassungsort und
  Firmenflotten).

**Tests:** Client mit gemockter Antwort (inkl. `ZS_`-Zeilen und Fehlerobjekt), Updater (Upsert, ImportRun),
Cron-Endpoint (ohne/falsches Token → 401/403 wie bestehend), Provider, Satz-Formatierung, Diagramm und Tabelle.

## Nicht Teil dieser Phase

- Preset „jedes zweite Dach“ (braucht das Dachpotenzial aus Phase 8).
- Ertrag je Anlage nach deren Ausrichtung.
- Absolute E-Auto-Zahlen und E-Autos pro Ladepunkt.

## Offene Punkte für den Betreiber

- `app:mastr:operators` einmal mit dem echten Export ausführen und die städtischen Nummern eintragen.
- `app:scenario:build-reference --year=2025` einmal ausführen und die JSON-Datei einchecken.
- `app:ev-share:fetch` einmal ausführen, Nachbar-AGS kontrollieren, all-inkl-Cron für `ev-share` anlegen.
- Haushaltsfaktor (3.000 kWh/Jahr) bestätigen oder ersetzen.
