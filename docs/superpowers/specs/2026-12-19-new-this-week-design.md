# „Neu diese Woche“-Ticker – Entwurf

Stand: 19.12.2026. Gehört zu Phase 7 „Mitmachen, Spielen, Kontext“ in `docs/PLAN.md`.

## Ziel

Besucherinnen und Besucher sehen über dem Ausbau-Diagramm in einem Satz, was sich seit dem vorigen
MaStR-Import getan hat: wie viele Anlagen neu in Betrieb sind, wie viele außer Betrieb gingen, dazu
Balkonkraftwerke und Speicher. Immer nur aggregiert, nie eine einzelne Anlage.

Erfolgskriterien:

- Nach jedem erfolgreichen MaStR-Import stehen Zugänge und Abgänge für PV und Speicher am `ImportRun`.
- Die Startseite zeigt über dem Ausbau-Diagramm einen Satz zum letzten erfolgreichen Import.
- Gruppen mit weniger als 3 Anlagen verraten keine Leistung.
- Ohne Vergleichsbasis (erster Import, Altdaten) erscheint kein Satz.

## Entscheidungen

| Frage | Entscheidung |
|-------|--------------|
| Was ist ein Zugang? | Eine Einheit, die jetzt in Betrieb ist (`UnitStatus::counts()`) und es beim vorigen Import nicht war: neue MaStR-Nummer oder Wechsel von geplant bzw. vorübergehend stillgelegt auf in Betrieb. Entscheidung des Betreibers vom 19.12.2026 |
| Was ist ein Abgang? | Eine Einheit, die beim vorigen Import in Betrieb war und es jetzt nicht mehr ist: Status geändert oder MaStR-Nummer verschwunden |
| Nach Inbetriebnahmedatum zählen? | Nein. Viele Anlagen werden erst Monate später eingetragen; der Ticker zeigt, was neu im Register ist |
| Speicher | Ja, gleiche Logik, Anzahl und nutzbare Kapazität in kWh |
| Balkonkraftwerke | Teilmenge der PV-Zugänge über `PvLocation::Balcony` |
| Speicherort | Nullable JSON-Spalte `changes` an `import_run`, gelesen über das Value Object `UnitChanges`. Keine eigenen Spalten, keine eigene Entity |
| Zeitraum | Nur der letzte erfolgreiche Import, kein Verlauf |
| Anzeige | Ein Satz über dem Ausbau-Diagramm, nicht im Hero |
| Endpoint | Kein neuer. `GET /api/buildout` bekommt das Feld `latestChanges` |
| Kleine Gruppen | Mindestgröße `app.mastr.ticker_min_group` = 3. Darunter nur die Anzahl, keine kWp bzw. kWh |

## Zählung

Neue Klasse `App\Import\UnitChangeCounter`, ohne Abhängigkeit zu Doctrine, damit sie für sich testbar ist.

Eingabe je Einheitenart:

- alter Bestand: `array<string, PvUnit>` bzw. `array<string, StorageUnit>` nach MaStR-Nummer (dieselben Arrays,
  die der `EntitySynchronizer` bekommt)
- neue Records: `array<string, PvUnitRecord>` bzw. `array<string, StorageUnitRecord>` nach MaStR-Nummer

Regeln je MaStR-Nummer:

| alt in Betrieb | neu in Betrieb | Ergebnis |
|----------------|----------------|----------|
| nein / fehlt | ja | Zugang |
| ja | nein / fehlt | Abgang |
| ja | ja | nichts (auch wenn sich die Leistung ändert) |
| nein / fehlt | nein / fehlt | nichts |

Bei einem Zugang zählt die Leistung des neuen Records, bei einem Abgang die des alten Bestands.

Ergebnis ist `App\Import\UnitChanges` (final readonly):

```php
final readonly class UnitChanges
{
    public function __construct(
        public DateTimeImmutable $comparedTo, // Start des vorigen erfolgreichen Imports (UTC)
        public int $pvAdded,
        public float $pvAddedKwp,
        public int $balconyAdded,
        public float $balconyAddedKwp,
        public int $pvRemoved,
        public float $pvRemovedKwp,
        public int $storageAdded,
        public float $storageAddedKwh,
        public int $storageRemoved,
        public float $storageRemovedKwh,
    ) {}

    /** @return array<string, int|float|string> */
    public function toArray(): array;

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self;
}
```

`comparedTo` wird im JSON als ISO-Zeitstempel (`DATE_ATOM`) gespeichert; erst die API macht daraus ein lokales Datum.
 `fromArray` wirft bei fehlenden oder falsch typisierten Feldern
eine Exception; der Leser behandelt das wie `null`.

## Import

`MastrImporter::import()`:

1. Vor dem Sync den vorigen erfolgreichen Lauf holen (`findLatestSuccessful`; der laufende Run hat noch Status
   `Running` und zählt nicht mit).
2. In `store()` die indizierten Bestände und Records an den `UnitChangeCounter` geben, bevor der
   `EntitySynchronizer` sie verändert.
3. `ImportRun::succeed()` bekommt einen optionalen Parameter `?UnitChanges $changes`.

`changes` bleibt `null`, wenn

- es keinen vorigen erfolgreichen MaStR-Import gibt (erster Lauf, Bestand ist leer),
- der Lauf scheitert (Plausibilitätsprüfung, ungültige Records); `fail()` setzt nichts.

Mit `skipPlausibilityCheck` wird ganz normal gezählt.

`ImportRun` bekommt:

```php
#[ORM\Column(type: Types::JSON, nullable: true)]
private ?array $changes = null;

public function changes(): ?UnitChanges; // null bei fehlenden oder kaputten Daten
```

Migration: eine Spalte `changes JSON DEFAULT NULL` an `import_run`. Bestehende Läufe behalten `null`.

## API

`GET /api/buildout` liefert zusätzlich:

```json
{
  "years": [...],
  "latestChanges": {
    "importedAt": "2026-12-17",
    "comparedTo": "2026-12-10",
    "minGroup": 3,
    "pv": { "added": 12, "addedKwp": 84.2, "removed": 2, "removedKwp": null },
    "balcony": { "added": 5 },
    "storage": { "added": 7, "addedKwh": 63.0, "removed": 0, "removedKwh": null }
  }
}
```

- `latestChanges` kommt aus dem letzten erfolgreichen MaStR-Import. Hat er kein `changes`, ist das Feld `null`.
- Die Schwelle wird schon im Backend angewendet: Liegt die Anzahl einer Gruppe über 0 und unter `minGroup`, ist
  der zugehörige kWp- bzw. kWh-Wert `null`. Bei Anzahl 0 ist er `null`. Die Leistung kleiner Gruppen verlässt den
  Server damit nicht.
- Leistungen auf eine Nachkommastelle gerundet. `importedAt` und `comparedTo` als lokales Datum (`app.timezone`).
- Neue Klasse `App\Api\ChangesProvider` liefert das Array; der `DashboardController` hängt es an.

Config in `config/packages/singoldstrom.yaml`: `app.mastr.ticker_min_group: 3`.

## Frontend

- Typen in `frontend/src/api/types.ts`: `Buildout.latestChanges: LatestChanges | null`.
- Komponente `frontend/src/components/dashboard/NewThisWeek.tsx`, ein reiner Textbaustein. `BuildoutChart` bekommt die
  optionale Prop `latestChanges` und zeigt den Satz in der Karte „Ausbau“ direkt unter der Überschrift.
- Die Satzlogik liegt als reine Funktion `newThisWeekText(changes): string | null` in
  `frontend/src/components/dashboard/newThisWeekText.ts`, damit sie ohne Rendering testbar ist.

Satzformen (Zahlen über `formatNumber`, `formatPeak` und `formatEnergy` aus `lib/format`, Singular und Plural korrekt):

| Fall | Satz |
|------|------|
| Normalfall | „Seit dem 10.12.2026: 12 neue Anlagen mit zusammen 84 kWp, davon 5 Balkonkraftwerke. Dazu 7 neue Speicher mit 63 kWh. 2 Anlagen außer Betrieb.“ |
| Einzahl | „1 neue Anlage“, „1 Balkonkraftwerk“, „1 neuer Speicher“, „1 Anlage außer Betrieb“ |
| Leistung `null` | Teil „mit zusammen …“ bzw. „mit … kWh“ entfällt: „2 neue Anlagen.“ |
| Keine PV-Zugänge, aber anderes | Satz beginnt mit dem nächsten vorhandenen Teil: „Seit dem 10.12.2026: 3 neue Speicher mit 21 kWh.“ |
| Teil mit Anzahl 0 | entfällt |
| Alles 0 | „Seit dem 10.12.2026 keine neuen Anlagen im Register.“ |
| `latestChanges` ist `null` | nichts |

Das Datum ist `comparedTo` (Datum des vorigen Imports). Die Balkonkraftwerke zeigen nur die Anzahl. Die API liefert
für sie bewusst keine Leistung: Aus PV-Leistung minus Balkon-Leistung ließe sich sonst die Leistung von ein oder
zwei übrigen Anlagen errechnen, auch wenn beide Gruppen für sich über der Schwelle liegen.

## `/ueber`

Kurzer Absatz im Abschnitt „Grenzen“:

> „Neu seit dem letzten Import“ vergleicht zwei wöchentliche Abzüge des Marktstammdatenregisters. Neu ist eine
> Anlage, sobald sie dort als in Betrieb geführt wird, auch wenn sie schon länger läuft: Viele Anlagen werden
> erst Wochen oder Monate nach der Inbetriebnahme eingetragen. Gruppen mit weniger als drei Anlagen nennen wir
> ohne Leistung, damit keine einzelne Anlage erkennbar ist.

## Fehlerfälle

| Fall | Verhalten |
|------|-----------|
| Erster Import | `changes` = `null`, kein Satz |
| Import scheitert | `changes` bleibt `null`; der letzte erfolgreiche Lauf und sein Satz bleiben sichtbar |
| JSON kaputt oder alte Form | `ImportRun::changes()` liefert `null`, kein Satz, kein 500 |
| `/api/buildout` liefert einen Fehler | wie bisher Placeholder für die ganze Karte |

## Tests

PHPUnit:

- `UnitChangeCounterTest`: neue Nummer in Betrieb; neue Nummer geplant (kein Zugang); geplant → in Betrieb;
  in Betrieb → stillgelegt; Nummer verschwindet; in Betrieb bleibt in Betrieb mit geänderter Leistung (nichts);
  Balkonkraftwerk; Speicher Zugang und Abgang.
- `UnitChangesTest`: `toArray`/`fromArray`-Rundweg; kaputte Daten lösen eine Exception aus.
- `ImportRunTest`: `changes()` liefert `null` bei `null` und bei kaputtem JSON.
- `MastrImporterTest`: erster Lauf → `null`; zweiter Lauf mit Zugängen und Abgängen → Zahlen und `comparedTo`;
  abgelehnter Lauf → `null`.
- `ChangesProviderTest`: Schwelle (Anzahl 0, 1, 2, 3); kein erfolgreicher Lauf → `null`; Rundung.
- Funktionstest `/api/buildout`: Feld `latestChanges` vorhanden.

Vitest:

- `newThisWeekText.test.ts`: alle Satzformen der Tabelle oben, Einzahl und Mehrzahl, Leistung `null`.
- `NewThisWeek.test.tsx`: rendert den Satz; rendert nichts bei `null`.
- `HomePage.test.tsx`: Satz erscheint über dem Ausbau mit den Fixtures.

Abdeckung bleibt über 80 % in Backend und Frontend.

## Nicht im Umfang

- Verlauf über mehrere Wochen
- Zugänge nach Nutzungsbereich oder Ausrichtung
- Benachrichtigungen, Feed oder Social-Media-Posts
