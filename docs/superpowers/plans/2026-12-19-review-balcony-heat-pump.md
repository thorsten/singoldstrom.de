# Jahresrückblick, Balkonkraftwerke, Wärmepumpen-Wetter – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Drei Punkte umsetzen:
- eine eigene Kennzahl für Balkonkraftwerke
- einen Jahresrückblick aus den Referenzjahr-Dateien
- ein Wärmepumpen-Wetter mit COP-Richtwerten und Gradtagzahl

**Architecture:**
- **Balkonkraftwerke und Rückblick** lesen nur vorhandene Daten: MaStR-Tabellen, Referenzjahr-JSON, KBA, Bauzubau.
  Die Lebensdauer-Logik einer Anlage wandert aus `BuildoutProvider` in eine kleine Klasse `UnitLifetime`, die alle
  drei Provider teilen.
- **Wärmepumpen-Wetter:**
  - bekommt die Tabelle `weather_hour`
  - `WeatherUpdater` hängt im Irradiance-Cron, mit stündlicher Drosselung und Archiv-Backfill
  - `HeatPumpModel` rechnet als reine Funktionen
  - `HeatPumpProvider` liefert die API
- **Frontend:** Jede Sicht folgt dem Muster Typ → Fixture → Komponente mit Test → Einbindung in `HomePage` bzw. `App`.

**Tech Stack:** PHP 8.5, Symfony 8, Doctrine (DBAL für Upserts), PHPUnit 13, Mago; React 19, TypeScript strict, Tailwind 4, Recharts, Vitest.

**Spec:** `docs/superpowers/specs/2026-12-19-review-balcony-heat-pump-design.md`

## Global Constraints

- UI und Doku Deutsch; Code, Bezeichner und Commits Englisch.
  - Conventional Commits mit den Scopes `api`, `import`, `mastr`, `charging`, `estimation`, `frontend`, `ui`, `docker`, `deploy`, `deps` oder ohne Scope.
  - Keine `Co-Authored-By`-Zeile.
- Keine personenbezogenen Daten. Die Leistung des Balkon-Zubaus je Jahr ist `null` bei weniger als `app.mastr.ticker_min_group` (3) Geräten.
- Keine neuen Composer- oder npm-Pakete. Im Frontend kein `any`.
- Externe HTTP-Calls (Open-Meteo Forecast und Archiv) in Tests immer mocken.
  - `EstimationTestCase::mockOpenMeteo()` mockt ab Task 5 auch `WeatherClient`.
  - Sonst ruft jeder Cron-Test Open-Meteo wirklich auf.
- Neue Werte und Schwellen kommen in `config/packages/singoldstrom.yaml`. Annahmen und Methodik stehen auf `/ueber`.
- `ImportRun::$message` erscheint nie in einer öffentlichen Antwort.
- Neue Migration `Version20261219700000`. Vorher mit `ls src/Migrations` prüfen, dass die Nummer frei ist.
- Coverage ≥ 80 % in Backend und Frontend.
- Zeitzone für Tage und Monate: `app.timezone` (Europe/Berlin) über `LocalTime`.

## Sandbox-Befehle (statt Docker)

- PHP-Tests: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit [--filter X]`
- Mago:
  - `vendor/bin/mago lint`
  - `vendor/bin/mago fmt --dry-run`, formatieren mit `vendor/bin/mago fmt`
  - `vendor/bin/mago analyze`
- Frontend:
  - Linux-Kopie unter `/tmp/sfe` anlegen: `rsync -a --delete --exclude node_modules frontend/ /tmp/sfe/`
  - Native Bindings liegen in `/tmp/nb`, falls nötig mit `npm i --prefix /tmp/nb --force --no-save` installieren.
  - Dort laufen:
    - `NODE_PATH=/tmp/nb/node_modules npx vitest run [--coverage]`
    - `/tmp/nb/node_modules/@typescript/typescript-linux-arm64/lib/tsc --noEmit -p tsconfig.json`
    - `npx vite build --outDir /tmp/sfe-build`
- Commit:
  - Nachricht von Hand gegen `commitlint.config.mjs` prüfen, dann `git commit --no-verify`.
  - Im Bericht nennen, dass die Hooks und der MariaDB-Migrationscheck nicht liefen.
- Mit Docker auf dem Mac gelten stattdessen `make test`, `make npm-test`, `make precommit` und `make check`.

## Review Focus

1. **Monate mit Zeitumstellung und Jahreswechsel im Rückblick:** Stunde 0 (1.1. 00:00 UTC) ist lokal 01:00 am 1.1. Die letzte Stunde (31.12. 23:00 UTC) ist lokal schon der 1.1. des Folgejahres. Sie wird übersprungen, ohne Absturz und ohne 13. Monat. Test in Task 3.
2. **Unvollständige oder fremde Referenzdatei:**
   - Eine Datei `reference-2026.json` mit weniger Stunden als das Jahr gilt nicht als verfügbar.
   - Dasselbe gilt für eine Datei, deren `year` nicht zum Dateinamen passt.
   - Ergebnis: 404 und kein Eintrag in `years`. Test in Task 3.
3. **Wetter-Cron ohne Netz oder mit kaputter Antwort:**
   - Der Irradiance-Cron antwortet trotzdem wie bisher.
   - Der Weather-Lauf steht auf `failed`.
   - Der nächste Cron versucht es erneut, denn es gibt keinen erfolgreichen Lauf innerhalb der Stunde.
   - Test in Task 6.
4. **Tage mit 23 oder 25 Stunden (Zeitumstellung) beim Wärmepumpen-Wetter:**
   - Ein lokaler Tag mit 23 Stundenwerten ist vollständig, denn die Grenze liegt bei ≥ 20.
   - Ein Tag mit 19 Werten zählt nicht, `today` ist dann `null`.
   - Test in Task 7.
5. **Warmer Tag ohne Heizbedarf:**
   - Alle Stunden liegen über 20 °C. Der COP ist dann `null`, die Gradtagzahl 0.
   - Die Karte zeigt „kaum Heizbedarf“ statt „NaN“ oder „∞“.
   - Tests in Task 7 und Task 8.

Präzisierung gegenüber der Spec (Gradtage „Monat bis heute“):
- `degreeDays` summiert alle vollständigen Tage dieses Jahres vom 1. bis gestern.
- `previousYear` und `changePercent` gibt es nur, wenn **jeder** dieser Tage im Vorjahr ebenfalls vollständig ist, sonst `null`.
- Ein Vergleich über eine Teilmenge der Tage entfällt.

---

### Task 1: Balkonkraftwerke im Backend (`UnitLifetime`, `BalconyProvider`, `GET /api/balcony`)

**Files:**
- Create: `src/Api/UnitLifetime.php`
- Create: `src/Api/BalconyProvider.php`
- Modify: `src/Api/BuildoutProvider.php` (Methode `span()` nutzt `UnitLifetime`)
- Modify: `src/Controller/Api/DashboardController.php` (Route `/api/balcony`)
- Test: `tests/Unit/Api/UnitLifetimeTest.php`, `tests/Unit/Api/BalconyProviderTest.php`, `tests/Functional/Api/DashboardApiTest.php` (neuer Test)

**Interfaces:**
- Produces:
  - `UnitLifetime::of(UnitStatus $status, ?DateTimeImmutable $commissioned, ?DateTimeImmutable $decommissioned): ?UnitLifetime`
  - `UnitLifetime->activeOn(string $day): bool` mit `$day` im Format `Y-m-d`
  - `UnitLifetime->from`, `->to`
- Produces:
  - `BalconyProvider::balcony(): array{units: int, kwp: float, shareOfUnits: float, addedThisYear: int, minGroup: int, byYear: list<array{year: int, added: int, addedKwp: ?float}>}`
  - `BalconyProvider::addedInYear(int $year): array{added: int, addedKwp: ?float}`

- [ ] **Step 1: Write the failing tests**

`tests/Unit/Api/UnitLifetimeTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\UnitLifetime;
use App\Enum\UnitStatus;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class UnitLifetimeTest extends TestCase
{
    public function testPlannedOrUndatedUnitsHaveNoLifetime(): void
    {
        static::assertNull(UnitLifetime::of(UnitStatus::Planned, new DateTimeImmutable('2024-01-01'), null));
        static::assertNull(UnitLifetime::of(UnitStatus::Operating, null, null));
    }

    public function testActiveFromCommissioningUntilTheDayBeforeDecommissioning(): void
    {
        $lifetime = UnitLifetime::of(
            UnitStatus::Decommissioned,
            new DateTimeImmutable('2024-03-10'),
            new DateTimeImmutable('2025-06-01'),
        );
        static::assertNotNull($lifetime);

        static::assertFalse($lifetime->activeOn('2024-03-09'));
        static::assertTrue($lifetime->activeOn('2024-03-10'));
        static::assertTrue($lifetime->activeOn('2025-05-31'));
        static::assertFalse($lifetime->activeOn('2025-06-01'));
    }
}
```

`tests/Unit/Api/BalconyProviderTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\BalconyProvider;
use App\Api\LocalTime;
use App\Entity\PvUnit;
use App\Mastr\PvUnitRecord;
use App\Repository\PvUnitRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class BalconyProviderTest extends TestCase
{
    private static function unit(
        string $number,
        string $location,
        ?string $commissioned,
        float $kwp = 0.8,
        string $status = 'operating',
        ?string $decommissioned = null,
    ): PvUnit {
        return PvUnit::fromRecord(PvUnitRecord::fromArray([
            'mastrNumber' => $number,
            'grossKwp' => $kwp,
            'commissionedAt' => $commissioned,
            'decommissionedAt' => $decommissioned,
            'status' => $status,
            'location' => $location,
        ]), new DateTimeImmutable('2026-12-01'));
    }

    /**
     * @param list<PvUnit> $units
     */
    private static function provider(array $units): BalconyProvider
    {
        $repository = self::createStub(PvUnitRepository::class);
        $repository->method('findAll')->willReturn($units);

        return new BalconyProvider(
            $repository,
            new LocalTime(new MockClock('2026-12-17 11:00:00 UTC'), 'Europe/Berlin'),
            3,
        );
    }

    public function testCountsOperatingBalconyUnitsAndYearlyAdditions(): void
    {
        $provider = self::provider([
            self::unit('SEE1', 'building', '2020-05-01', 9.8),
            self::unit('SEE2', 'building', '2021-05-01', 7.0),
            self::unit('SEE3', 'balcony', '2024-04-01', 0.8),
            self::unit('SEE4', 'balcony', '2026-02-01', 0.6),
            self::unit('SEE5', 'balcony', '2026-03-01', 0.8),
            self::unit('SEE6', 'balcony', '2026-07-01', 0.4),
            // Decommissioned: counts in its commissioning year, not in units
            self::unit('SEE7', 'balcony', '2024-06-01', 0.8, 'decommissioned', '2025-01-10'),
            // Planned: counts nowhere
            self::unit('SEE8', 'balcony', null, 0.8, 'planned'),
        ]);

        $data = $provider->balcony();

        static::assertSame(4, $data['units']);
        static::assertSame(2.6, $data['kwp']);
        static::assertSame(round(4 / 6, 4), $data['shareOfUnits']);
        static::assertSame(3, $data['addedThisYear']);
        static::assertSame(3, $data['minGroup']);
        static::assertSame(
            [
                ['year' => 2024, 'added' => 2, 'addedKwp' => null],
                ['year' => 2025, 'added' => 0, 'addedKwp' => null],
                ['year' => 2026, 'added' => 3, 'addedKwp' => 1.8],
            ],
            $data['byYear'],
        );
        static::assertSame(['added' => 3, 'addedKwp' => 1.8], $provider->addedInYear(2026));
        static::assertSame(['added' => 0, 'addedKwp' => null], $provider->addedInYear(2019));
    }

    public function testWithoutBalconyUnits(): void
    {
        $data = self::provider([self::unit('SEE1', 'building', '2020-05-01')])->balcony();

        static::assertSame(0, $data['units']);
        static::assertSame(0.0, $data['kwp']);
        static::assertSame(0.0, $data['shareOfUnits']);
        static::assertSame([], $data['byYear']);
    }
}
```

Neuer Test in `tests/Functional/Api/DashboardApiTest.php`. Das Fixture enthält ein Balkonkraftwerk von 2024. Den Test zur Klasse hinzufügen und die Klassenbasis wie in den übrigen Tests der Datei nutzen:

```php
    public function testBalcony(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/balcony');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=3600, public');
        static::assertSame(1, $data['units']);
        static::assertSame(['year' => 2024, 'added' => 1, 'addedKwp' => null], $data['byYear'][0]);
    }
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit --filter 'UnitLifetimeTest|BalconyProviderTest|testBalcony'`
Expected: FAIL. Die Klassen `UnitLifetime` und `BalconyProvider` existieren nicht, die Route liefert 404.

- [ ] **Step 3: Implement**

`src/Api/UnitLifetime.php`:

```php
<?php

declare(strict_types=1);

namespace App\Api;

use App\Enum\UnitStatus;
use DateTimeImmutable;

/**
 * When a unit produced: from commissioning until the day before decommissioning. Planned units and units without a
 * commissioning date never count. Shared by the yearly buildout, the balcony figures and the year review.
 */
final readonly class UnitLifetime
{
    private function __construct(
        public DateTimeImmutable $from,
        public ?DateTimeImmutable $to,
    ) {}

    public static function of(
        UnitStatus $status,
        ?DateTimeImmutable $commissioned,
        ?DateTimeImmutable $decommissioned,
    ): ?self {
        if (UnitStatus::Planned === $status || null === $commissioned) {
            return null;
        }

        return new self($commissioned, $decommissioned);
    }

    /** @param string $day Y-m-d */
    public function activeOn(string $day): bool
    {
        return $this->from->format('Y-m-d') <= $day && (null === $this->to || $this->to->format('Y-m-d') > $day);
    }
}
```

In `src/Api/BuildoutProvider.php` den Rumpf von `span()` ersetzen:

```php
        $lifetime = UnitLifetime::of($status, $commissioned, $decommissioned);
        if (null === $lifetime) {
            return null;
        }

        return [
            'from' => (int) $lifetime->from->format('Y'),
            'to' => null === $lifetime->to ? null : (int) $lifetime->to->format('Y'),
        ];
```

`src/Api/BalconyProvider.php`:

```php
<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\PvUnit;
use App\Enum\PvLocation;
use App\Enum\UnitStatus;
use App\Repository\PvUnitRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Balcony units (plug-in solar) as their own figure. Capacity per year only from minGroup units on, so the capacity
 * of single devices cannot be read off.
 */
final readonly class BalconyProvider
{
    public function __construct(
        private PvUnitRepository $pvUnits,
        private LocalTime $time,
        #[Autowire('%app.mastr.ticker_min_group%')]
        private int $minGroup,
    ) {}

    /**
     * @return array{units: int, kwp: float, shareOfUnits: float, addedThisYear: int, minGroup: int, byYear: list<array{year: int, added: int, addedKwp: ?float}>}
     */
    public function balcony(): array
    {
        $all = $this->pvUnits->findAll();
        $operating = array_values(array_filter($all, static fn(PvUnit $unit): bool => UnitStatus::Operating === $unit->status));
        $balcony = array_values(array_filter($operating, self::isBalcony(...)));
        $years = self::years($all);
        $current = (int) $this->time->now()->format('Y');

        $byYear = [];
        if ([] !== $years) {
            for ($year = min(array_keys($years)); $year <= $current; ++$year) {
                $byYear[] = ['year' => $year, ...$this->row($years[$year] ?? null)];
            }
        }

        return [
            'units' => count($balcony),
            'kwp' => round(array_sum(array_map(static fn(PvUnit $unit): float => $unit->grossKwp, $balcony)), 1),
            'shareOfUnits' => [] === $operating ? 0.0 : round(count($balcony) / count($operating), 4),
            'addedThisYear' => $this->row($years[$current] ?? null)['added'],
            'minGroup' => $this->minGroup,
            'byYear' => $byYear,
        ];
    }

    /**
     * @return array{added: int, addedKwp: ?float}
     */
    public function addedInYear(int $year): array
    {
        return $this->row(self::years($this->pvUnits->findAll())[$year] ?? null);
    }

    private static function isBalcony(PvUnit $unit): bool
    {
        return PvLocation::Balcony === $unit->location;
    }

    /**
     * @param list<PvUnit> $units
     *
     * @return array<int, array{added: int, kwp: float}> commissioning year => additions
     */
    private static function years(array $units): array
    {
        $years = [];
        foreach ($units as $unit) {
            $lifetime = self::isBalcony($unit)
                ? UnitLifetime::of($unit->status, $unit->commissionedAt, $unit->decommissionedAt)
                : null;
            if (null === $lifetime) {
                continue;
            }
            $year = (int) $lifetime->from->format('Y');
            $years[$year] = [
                'added' => ($years[$year]['added'] ?? 0) + 1,
                'kwp' => ($years[$year]['kwp'] ?? 0.0) + $unit->grossKwp,
            ];
        }

        return $years;
    }

    /**
     * @param array{added: int, kwp: float}|null $row
     *
     * @return array{added: int, addedKwp: ?float}
     */
    private function row(?array $row): array
    {
        $added = $row['added'] ?? 0;

        return [
            'added' => $added,
            'addedKwp' => null !== $row && $added >= $this->minGroup ? round($row['kwp'], 1) : null,
        ];
    }
}
```

In `src/Controller/Api/DashboardController.php` `BalconyProvider $balcony` in den Konstruktor aufnehmen und die Route ergänzen:

```php
    #[Route('/api/balcony', name: 'api_balcony', methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function balcony(): JsonResponse
    {
        return self::json($this->balcony->balcony());
    }
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit --filter 'UnitLifetimeTest|BalconyProviderTest|DashboardApiTest|Buildout'`
Expected: PASS. Die Ausbau-Tests bleiben grün.

- [ ] **Step 5: Mago und Commit**

```bash
vendor/bin/mago fmt && vendor/bin/mago lint && vendor/bin/mago analyze
git add src/Api/UnitLifetime.php src/Api/BalconyProvider.php src/Api/BuildoutProvider.php src/Controller/Api/DashboardController.php tests/Unit/Api/UnitLifetimeTest.php tests/Unit/Api/BalconyProviderTest.php tests/Functional/Api/DashboardApiTest.php
git commit --no-verify -m "feat(api): add balcony unit figures"
```

---

### Task 2: Karte „Balkonkraftwerke“ auf der Startseite

**Files:**
- Modify: `frontend/src/api/types.ts` (Typ `Balcony`)
- Modify: `frontend/src/test/fixtures.ts` (Fixture `balcony`, Eintrag in `API`)
- Create: `frontend/src/components/dashboard/BalconyCard.tsx`
- Test: `frontend/src/components/dashboard/BalconyCard.test.tsx`
- Modify: `frontend/src/pages/HomePage.tsx`, `frontend/src/pages/HomePage.test.tsx`

**Interfaces:**
- Consumes: `GET /api/balcony` (Task 1)
- Produces: `export interface Balcony`, `export function BalconyCard({ data }: { data: Balcony })`

- [ ] **Step 1: Typ und Fixture**

In `frontend/src/api/types.ts`:

```ts
export interface Balcony {
  units: number;
  kwp: number;
  /** Anteil an allen PV-Anlagen in Betrieb, nach Anzahl (0–1) */
  shareOfUnits: number;
  addedThisYear: number;
  minGroup: number;
  /** addedKwp ist null bei weniger als minGroup Geräten im Jahr */
  byYear: { year: number; added: number; addedKwp: number | null }[];
}
```

In `frontend/src/test/fixtures.ts` den Typ importieren und vor `API` ergänzen:

```ts
export const balcony: Balcony = {
  units: 412,
  kwp: 318.4,
  shareOfUnits: 0.2015,
  addedThisYear: 97,
  minGroup: 3,
  byYear: [
    { year: 2023, added: 61, addedKwp: 44.2 },
    { year: 2024, added: 180, addedKwp: 140.1 },
    { year: 2025, added: 2, addedKwp: null },
    { year: 2026, added: 97, addedKwp: 80.3 },
  ],
};
```

In `API` ergänzen: `'/api/balcony': balcony,`

- [ ] **Step 2: Write the failing test**

`frontend/src/components/dashboard/BalconyCard.test.tsx`:

```tsx
import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { balcony } from '../../test/fixtures';
import { BalconyCard } from './BalconyCard';

describe('BalconyCard', () => {
  it('shows count, capacity, this year, a table per year and the sign-up link', async () => {
    render(<BalconyCard data={balcony} />);

    expect(screen.getByRole('heading', { name: 'Balkonkraftwerke' })).toBeInTheDocument();
    expect(screen.getByText('412')).toBeInTheDocument();
    expect(screen.getByText(/318 kWp/)).toBeInTheDocument();
    expect(screen.getByText('+97 in diesem Jahr')).toBeInTheDocument();
    expect(screen.getByText(/20 % aller Solaranlagen/)).toBeInTheDocument();
    const table = screen.getByRole('table', { name: 'Neue Balkonkraftwerke je Jahr' });
    expect(table).toHaveTextContent('2024');
    expect(table).toHaveTextContent('180');
    expect(screen.getByText(/nur im Marktstammdatenregister gemeldete Geräte/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Balkonkraftwerk anmelden' })).toHaveAttribute('href', '/meine-anlage');
    expect(await screen.findByRole('img', { name: /Neue Balkonkraftwerke je Jahr seit 2023/ })).toBeInTheDocument();
  });

  it('renders nothing without balcony units', () => {
    const { container } = render(<BalconyCard data={{ ...balcony, units: 0, byYear: [] }} />);
    expect(container).toBeEmptyDOMElement();
  });
});
```

- [ ] **Step 3: Run test to verify it fails**

Run (in `/tmp/sfe` nach rsync): `NODE_PATH=/tmp/nb/node_modules npx vitest run src/components/dashboard/BalconyCard.test.tsx`
Expected: FAIL, weil das Modul `./BalconyCard` nicht existiert.

- [ ] **Step 4: Implement**

`frontend/src/components/dashboard/BalconyCard.tsx`:

```tsx
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import type { Balcony } from '../../api/types';
import { useThemeColors } from '../../hooks/useThemeColors';
import { formatNumber, formatPeak, formatPercent } from '../../lib/format';
import { ChartTable } from './ChartTable';

/** Balkonkraftwerke als eigene Kennzahl: Anzahl, Leistung, Zubau pro Jahr und der Weg zur Anmeldung */
export function BalconyCard({ data }: { data: Balcony }) {
  const colors = useThemeColors();
  if (data.units === 0) {
    return null;
  }
  const first = data.byYear[0]?.year;

  return (
    <section aria-labelledby="balcony-heading" className="card flex flex-col">
      <h2 id="balcony-heading" className="text-h2 font-semibold">
        Balkonkraftwerke
      </h2>
      <p className="mt-3 font-display text-4xl font-semibold tabular-nums">{formatNumber(data.units)}</p>
      <p className="mt-1 text-muted">
        {formatPeak(data.kwp)} · <span>+{formatNumber(data.addedThisYear)} in diesem Jahr</span>
      </p>
      <p className="mt-2 text-sm">Das sind {formatPercent(data.shareOfUnits)} aller Solaranlagen in der Stadt, gezählt nach Anzahl.</p>
      {first !== undefined ? (
        <div role="img" aria-label={`Neue Balkonkraftwerke je Jahr seit ${first}`} className="mt-4 h-40 w-full">
          <ResponsiveContainer width="100%" height="100%" initialDimension={{ width: 320, height: 160 }}>
            <BarChart data={data.byYear} margin={{ top: 8, right: 8, bottom: 0, left: -16 }}>
              <CartesianGrid vertical={false} stroke={colors.line} strokeDasharray="2 4" />
              <XAxis dataKey="year" tick={{ fill: colors.muted, fontSize: 12 }} axisLine={false} tickLine={false} />
              <YAxis tick={{ fill: colors.muted, fontSize: 12 }} axisLine={false} tickLine={false} allowDecimals={false} width={40} />
              <Tooltip
                formatter={(value) => [formatNumber(Number(value)), 'Neue Geräte']}
                contentStyle={{ background: colors.surface, borderColor: colors.line, borderRadius: 14, color: colors.text }}
                itemStyle={{ color: colors.text }}
                separator=": "
              />
              <Bar dataKey="added" fill={colors.sun} radius={[4, 4, 0, 0]} isAnimationActive={false} />
            </BarChart>
          </ResponsiveContainer>
        </div>
      ) : null}
      <p className="mt-3 text-sm text-muted">
        Gezählt sind nur im Marktstammdatenregister gemeldete Geräte; tatsächlich sind es mehr. Die Leistung eines Jahres zeigen wir
        erst ab {formatNumber(data.minGroup)} Geräten.
      </p>
      <a className="mt-3 inline-flex min-h-11 items-center font-semibold underline" href="/meine-anlage">
        Balkonkraftwerk anmelden
      </a>
      <ChartTable
        caption="Neue Balkonkraftwerke je Jahr"
        head={['Jahr', 'Neue Geräte', 'Leistung']}
        rows={data.byYear.map((row) => [String(row.year), formatNumber(row.added), row.addedKwp === null ? '–' : formatPeak(row.addedKwp)])}
      />
    </section>
  );
}
```

Vorher die Signatur von `formatPeak` in `frontend/src/lib/format.ts` prüfen: Sie bekommt kWp und liefert z. B. „318 kWp“. `formatPercent` liefert für 0,2015 „20 %“. Weichen die Formate ab, die Erwartungen im Test an die echten Helfer anpassen, nicht die Helfer ändern.

In `frontend/src/pages/HomePage.tsx`:
- Typ `Balcony` importieren.
- Die Karte lazy laden, weil Recharts erst nachgeladen werden soll:
  ```tsx
  const BalconyCard = lazy(() => import('../components/dashboard/BalconyCard').then((module) => ({ default: module.BalconyCard })));
  ```
- `const balcony = useApi<Balcony>('/api/balcony');` ergänzen.
- Die rechte Spalte des Ausbau-Grids so ersetzen, dass Tabelle und Karte untereinander stehen:

```tsx
        <div className="space-y-8">
          {segments.status === 'ok' ? (
            <SegmentTable segments={segments.data} />
          ) : (
            <Placeholder state={segments.status} label="Nutzungsbereiche" />
          )}
          {balcony.status === 'ok' ? (
            <Suspense fallback={<Placeholder state="loading" label="Balkonkraftwerke" />}>
              <BalconyCard data={balcony.data} />
            </Suspense>
          ) : null}
        </div>
```

In `frontend/src/pages/HomePage.test.tsx` im bestehenden „rendert alles“-Test ergänzen:

```tsx
    expect(await screen.findByRole('heading', { name: 'Balkonkraftwerke' })).toBeInTheDocument();
```

- [ ] **Step 5: Run tests and typecheck**

Run: `NODE_PATH=/tmp/nb/node_modules npx vitest run src/components/dashboard/BalconyCard.test.tsx src/pages/HomePage.test.tsx` und `tsc --noEmit` wie oben.
Expected: PASS, keine Typfehler.

- [ ] **Step 6: Commit**

```bash
git add frontend/src/api/types.ts frontend/src/test/fixtures.ts frontend/src/components/dashboard/BalconyCard.tsx frontend/src/components/dashboard/BalconyCard.test.tsx frontend/src/pages/HomePage.tsx frontend/src/pages/HomePage.test.tsx
git commit --no-verify -m "feat(ui): show balcony units on the dashboard"
```

---

### Task 3: Jahresrückblick im Backend (`ReferenceYearFiles`, `FleetCapacity`, `ReviewProvider`, Endpoints)

**Files:**
- Create: `src/Review/ReferenceYearFiles.php`
- Create: `src/Review/FleetCapacity.php`
- Create: `src/Review/ReviewProvider.php`
- Create: `src/Controller/Api/ReviewController.php`
- Create: `tests/Fixtures/review/reference-2025.json`, `tests/Fixtures/review/reference-2024.json` und `tests/Fixtures/review/reference-2023.json` (die letzte ist absichtlich unvollständig). Erzeugt werden sie im Test-Setup, siehe Step 1.
- Modify: `config/packages/singoldstrom.yaml` (`app.review.directory`, Test-Override)
- Test: `tests/Unit/Review/ReferenceYearFilesTest.php`, `tests/Unit/Review/FleetCapacityTest.php`, `tests/Functional/Api/ReviewApiTest.php`

**Interfaces:**
- Consumes: `UnitLifetime` (Task 1), `BalconyProvider::addedInYear()` (Task 1), `BuildoutProvider::years()`, `Co2Factor::meta()`/`tonnes()`, `EvShareRepository::findAllOrdered()`, `ReferenceYear` (`new ReferenceYear($path)->load()`).
- Produces:
  - `ReferenceYearFiles::years(): list<int>`, absteigend
  - `ReferenceYearFiles::pvPerKwp(int $year): ?list<float>`
  - `FleetCapacity::dailyKwp(int $year): array<string, float>` mit Schlüssel `Y-m-d`
  - `ReviewProvider::years(): list<int>`
  - `ReviewProvider::review(int $year): ?array` in der Form aus der Spec
  - `GET /api/review`, `GET /api/review/{year}`

- [ ] **Step 1: Config, Fixtures und failing tests**

In `config/packages/singoldstrom.yaml` unter den Szenario-Parametern ergänzen:

```yaml
    # Jahresrückblick: Verzeichnis der Referenzjahr-Dateien reference-JJJJ.json (app:scenario:build-reference)
    app.review.directory: '%kernel.project_dir%/config/scenario'
```

Unter `when@test: parameters:` ergänzen:

```yaml
        app.review.directory: '%kernel.project_dir%/tests/Fixtures/review'
```

Fixtures mit einem kleinen PHP-Skript erzeugen und einchecken. Das Skript selbst bleibt **nicht** im Projekt, es liegt unter `/tmp`:

```php
<?php
// /tmp/make-review-fixtures.php – run: php /tmp/make-review-fixtures.php /Volumes/Daten/htdocs/singoldstrom.de/tests/Fixtures/review
$dir = $argv[1];
@mkdir($dir, 0o775, true);
foreach ([2025 => 1.0, 2024 => 0.5] as $year => $scale) {
    $start = gmmktime(0, 0, 0, 1, 1, $year);
    $hours = (gmmktime(0, 0, 0, 1, 1, $year + 1) - $start) / 3600;
    $pv = [];
    for ($h = 0; $h < $hours; ++$h) {
        // 1 kWh per kWp every hour from 10 to 13 UTC (4 h/day), scaled; 0 otherwise
        $hourOfDay = intdiv($h, 1) % 24;
        $pv[] = ($hourOfDay >= 10 && $hourOfDay < 14) ? 1.0 * $scale : 0.0;
    }
    file_put_contents("$dir/reference-$year.json", json_encode([
        'year' => $year, 'generatedAt' => '2026-12-19T00:00:00+00:00', 'source' => 'test',
        'fleetKwpAtBuild' => 0.0, 'pvPerKwp' => $pv, 'consumptionKw' => array_fill(0, $hours, 0.0),
    ], JSON_PRESERVE_ZERO_FRACTION) . "\n");
}
// Incomplete file: only 100 hours
file_put_contents("$dir/reference-2023.json", json_encode([
    'year' => 2023, 'pvPerKwp' => array_fill(0, 100, 1.0), 'consumptionKw' => array_fill(0, 100, 0.0),
], JSON_PRESERVE_ZERO_FRACTION) . "\n");
```

Was sich daraus ergibt:
- 2025 liefert 4 kWh/kWp pro Tag, also 1.460 kWh/kWp im Jahr. 2024 liefert die Hälfte.
- Für das MaStR-Fixture vorher die Flottenleistung bestimmen: Summe `grossKwp` der Anlagen, die im ganzen Jahr 2025 aktiv waren. Am einfachsten liefert `FleetCapacity` sie im Test.
- Die Funktionstests prüfen deshalb Beziehungen (2024 = Hälfte von 2025 bei gleicher Flotte, Summe = Summe der Monate) statt fester Zahlen. Wo die Flotte konstant ist, prüfen sie feste Zahlen.

`tests/Unit/Review/ReferenceYearFilesTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Review;

use App\Review\ReferenceYearFiles;
use PHPUnit\Framework\TestCase;

final class ReferenceYearFilesTest extends TestCase
{
    public function testOnlyCompleteFilesWithMatchingYearCount(): void
    {
        $files = new ReferenceYearFiles(__DIR__ . '/../../Fixtures/review');

        static::assertSame([2025, 2024], $files->years());
        static::assertCount(8760, $files->pvPerKwp(2025) ?? []);
        static::assertCount(8784, $files->pvPerKwp(2024) ?? []);
        static::assertNull($files->pvPerKwp(2023));
        static::assertNull($files->pvPerKwp(2022));
    }

    public function testMissingDirectory(): void
    {
        static::assertSame([], new ReferenceYearFiles('/nonexistent')->years());
    }
}
```

`tests/Unit/Review/FleetCapacityTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Review;

use App\Entity\PvUnit;
use App\Mastr\PvUnitRecord;
use App\Repository\PvUnitRepository;
use App\Review\FleetCapacity;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class FleetCapacityTest extends TestCase
{
    public function testCapacityPerLocalDay(): void
    {
        $unit = static fn(string $n, float $kwp, string $from, ?string $to = null): PvUnit => PvUnit::fromRecord(
            PvUnitRecord::fromArray([
                'mastrNumber' => $n,
                'grossKwp' => $kwp,
                'commissionedAt' => $from,
                'decommissionedAt' => $to,
                'status' => null === $to ? 'operating' : 'decommissioned',
            ]),
            new DateTimeImmutable('2026-12-01'),
        );
        $repository = self::createStub(PvUnitRepository::class);
        $repository->method('findAll')->willReturn([
            $unit('A', 10.0, '2020-01-01'),
            $unit('B', 5.0, '2025-03-01'),
            $unit('C', 2.0, '2024-01-01', '2025-07-01'),
        ]);

        $days = new FleetCapacity($repository)->dailyKwp(2025);

        static::assertCount(365, $days);
        static::assertSame(12.0, $days['2025-01-01']);
        static::assertSame(12.0, $days['2025-02-28']);
        static::assertSame(17.0, $days['2025-03-01']);
        static::assertSame(17.0, $days['2025-06-30']);
        static::assertSame(15.0, $days['2025-07-01']);
        static::assertSame(15.0, $days['2025-12-31']);
    }
}
```

`tests/Functional/Api/ReviewApiTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

final class ReviewApiTest extends ApiTestCase
{
    public function testListsOnlyCompleteYears(): void
    {
        $this->world(withEstimates: false);

        static::assertSame(['years' => [2025, 2024]], $this->get('/api/review'));
        static::assertResponseHeaderSame('Cache-Control', 'max-age=3600, public');
    }

    public function testReviewOfAYear(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/review/2025');

        static::assertSame(2025, $data['year']);
        static::assertCount(12, $data['months']);
        static::assertSame('2025-01', $data['months'][0]['month']);
        static::assertSame('2025-12', $data['months'][11]['month']);
        $sum = array_sum(array_column($data['months'], 'energyMwh'));
        static::assertEqualsWithDelta($data['energyMwh'], $sum, 0.6);
        static::assertSame(2024, $data['previousYear']['year']);
        static::assertGreaterThan($data['previousYear']['energyMwh'], $data['energyMwh']);
        // Equal hours every day: the month with most days and the largest fleet wins, February is weakest
        static::assertSame('2025-02', $data['worstMonth']['month']);
        static::assertIsArray($data['buildout']);
        static::assertArrayHasKey('balcony', $data['buildout']);
        static::assertSame(2024, $data['co2']['factorYear']);
        static::assertEqualsWithDelta($data['energyMwh'] * 0.4, $data['co2']['tonnes'], 1.0);
        static::assertNull($data['evShare']);
        static::assertSame('Open-Meteo Archiv, Schätzung ohne Satellitenkorrektur', $data['source']);
    }

    public function testYearWithoutPreviousYear(): void
    {
        $this->world(withEstimates: false);

        static::assertNull($this->get('/api/review/2024')['previousYear']);
    }

    public function testUnknownOrIncompleteYearIs404(): void
    {
        $this->world(withEstimates: false);

        foreach (['/api/review/2023', '/api/review/2019'] as $url) {
            $this->client->request('GET', $url);
            static::assertResponseStatusCodeSame(404);
        }
    }
}
```

Erläuterung zur CO₂-Erwartung: In `when@test` ist der Faktor 400 g/kWh. Daraus folgt: 1 MWh × 400 g/kWh = 0,4 t.

- [ ] **Step 2: Run tests to verify they fail**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit --filter 'ReferenceYearFilesTest|FleetCapacityTest|ReviewApiTest'`
Expected: FAIL, weil die Klassen fehlen.

- [ ] **Step 3: Implement**

`src/Review/ReferenceYearFiles.php`:

```php
<?php

declare(strict_types=1);

namespace App\Review;

use App\Scenario\ReferenceYear;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reference year files (reference-YYYY.json from app:scenario:build-reference) usable for the year review: the year
 * inside matches the file name and there is one value per hour of that year (UTC).
 */
final readonly class ReferenceYearFiles
{
    public function __construct(
        #[Autowire('%app.review.directory%')]
        private string $directory,
    ) {}

    /**
     * @return list<int> newest first
     */
    public function years(): array
    {
        $years = [];
        foreach (glob($this->directory . '/reference-*.json') ?: [] as $file) {
            if (1 === preg_match('/reference-(\d{4})\.json$/', $file, $match) && null !== $this->pvPerKwp((int) $match[1])) {
                $years[] = (int) $match[1];
            }
        }
        rsort($years);

        return $years;
    }

    /**
     * @return list<float>|null hour i covers [1 Jan 00:00 UTC + i h, + 1 h)
     */
    public function pvPerKwp(int $year): ?array
    {
        $data = new ReferenceYear(sprintf('%s/reference-%d.json', $this->directory, $year))->load();
        if (null === $data || $data['year'] !== $year) {
            return null;
        }
        $hours = intdiv(gmmktime(0, 0, 0, 1, 1, $year + 1) - gmmktime(0, 0, 0, 1, 1, $year), 3600);

        return count($data['pvPerKwp']) === $hours ? $data['pvPerKwp'] : null;
    }
}
```

`src/Review/FleetCapacity.php`:

```php
<?php

declare(strict_types=1);

namespace App\Review;

use App\Api\UnitLifetime;
use App\Repository\PvUnitRepository;
use DateTimeImmutable;

/**
 * Installed PV capacity (gross kWp) on every day of a year, including units decommissioned since.
 */
final readonly class FleetCapacity
{
    public function __construct(
        private PvUnitRepository $pvUnits,
    ) {}

    /**
     * @return array<string, float> Y-m-d => kWp
     */
    public function dailyKwp(int $year): array
    {
        $units = [];
        foreach ($this->pvUnits->findAll() as $unit) {
            $lifetime = UnitLifetime::of($unit->status, $unit->commissionedAt, $unit->decommissionedAt);
            if (null !== $lifetime) {
                $units[] = [$lifetime, $unit->grossKwp];
            }
        }

        $days = [];
        for ($day = new DateTimeImmutable(sprintf('%d-01-01', $year)); (int) $day->format('Y') === $year; $day = $day->modify('+1 day')) {
            $key = $day->format('Y-m-d');
            $kwp = 0.0;
            foreach ($units as [$lifetime, $unitKwp]) {
                if ($lifetime->activeOn($key)) {
                    $kwp += $unitKwp;
                }
            }
            $days[$key] = round($kwp, 3);
        }

        return $days;
    }
}
```

`src/Review/ReviewProvider.php`:

```php
<?php

declare(strict_types=1);

namespace App\Review;

use App\Api\BalconyProvider;
use App\Api\BuildoutProvider;
use App\Api\Co2Factor;
use App\Api\LocalTime;
use App\Repository\EvShareRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Year review: PV energy from the archive-based reference year × fleet capacity of each day, plus buildout, CO2 and
 * the electric car share of the year.
 */
final readonly class ReviewProvider
{
    public const string SOURCE = 'Open-Meteo Archiv, Schätzung ohne Satellitenkorrektur';

    /**
     * @param list<array{ags: string, name: string}> $municipalities
     */
    public function __construct(
        private ReferenceYearFiles $files,
        private FleetCapacity $fleet,
        private BuildoutProvider $buildout,
        private BalconyProvider $balcony,
        private Co2Factor $co2,
        private EvShareRepository $evShare,
        private LocalTime $time,
        #[Autowire('%app.ev_share.municipalities%')]
        private array $municipalities,
    ) {}

    /**
     * @return list<int>
     */
    public function years(): array
    {
        return $this->files->years();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function review(int $year): ?array
    {
        $months = $this->monthsKwh($year);
        if (null === $months) {
            return null;
        }
        $total = array_sum($months);
        $previous = $this->monthsKwh($year - 1);
        $rows = [];
        foreach ($months as $month => $kwh) {
            $rows[] = ['month' => $month, 'energyMwh' => round($kwh / 1000, 1)];
        }
        $sorted = $rows;
        usort($sorted, static fn(array $a, array $b): int => $b['energyMwh'] <=> $a['energyMwh']);
        $co2Meta = $this->co2->meta();
        $tonnes = $this->co2->tonnes($total);

        return [
            'year' => $year,
            'energyMwh' => round($total / 1000, 1),
            'previousYear' => null === $previous ? null : ['year' => $year - 1, 'energyMwh' => round(array_sum($previous) / 1000, 1)],
            'months' => $rows,
            'bestMonth' => $sorted[0],
            'worstMonth' => $sorted[count($sorted) - 1],
            'buildout' => $this->buildout($year),
            'co2' => null === $co2Meta || null === $tonnes ? null : ['tonnes' => round($tonnes, 1), 'factorYear' => $co2Meta['year']],
            'evShare' => $this->evShare($year),
            'source' => self::SOURCE,
        ];
    }

    /**
     * @return array<string, float>|null Y-m => kWh, all twelve months
     */
    private function monthsKwh(int $year): ?array
    {
        $pv = $this->files->pvPerKwp($year);
        if (null === $pv) {
            return null;
        }
        $capacity = $this->fleet->dailyKwp($year);
        $months = [];
        for ($month = 1; $month <= 12; ++$month) {
            $months[sprintf('%d-%02d', $year, $month)] = 0.0;
        }
        $start = gmmktime(0, 0, 0, 1, 1, $year);
        foreach ($pv as $hour => $perKwp) {
            // Hour stamped with its start; the last hour of the year is already 1 January locally and is skipped
            $local = new \DateTimeImmutable('@' . ($start + ($hour * 3600)))->setTimezone($this->time->zone);
            $day = $local->format('Y-m-d');
            if (!isset($capacity[$day])) {
                continue;
            }
            $months[$local->format('Y-m')] += $perKwp * $capacity[$day];
        }

        return $months;
    }

    /**
     * @return array{addedKwp: float, addedUnits: int, addedStorageKwh: float, addedChargePoints: int, balcony: array{added: int, addedKwp: ?float}}
     */
    private function buildout(int $year): array
    {
        $row = array_values(array_filter($this->buildout->years(), static fn(array $r): bool => $r['year'] === $year))[0] ?? null;

        return [
            'addedKwp' => $row['addedKwp'] ?? 0.0,
            'addedUnits' => $row['addedUnits'] ?? 0,
            'addedStorageKwh' => $row['addedStorageKwh'] ?? 0.0,
            'addedChargePoints' => $row['addedChargePoints'] ?? 0,
            'balcony' => $this->balcony->addedInYear($year),
        ];
    }

    /**
     * @return array{from: array{period: string, sharePercent: float}, to: array{period: string, sharePercent: float}}|null
     */
    private function evShare(int $year): ?array
    {
        $ags = $this->municipalities[0]['ags'] ?? '';
        $from = sprintf('%d-01-01', $year);
        $to = sprintf('%d-01-01', $year + 1);
        $rows = array_values(array_filter(
            $this->evShare->findAllOrdered(),
            static fn($row): bool => $row->ags === $ags && $row->period->format('Y-m-d') >= $from && $row->period->format('Y-m-d') <= $to,
        ));
        if (count($rows) < 2) {
            return null;
        }
        $point = static fn($row): array => ['period' => $row->period->format('Y-m-d'), 'sharePercent' => round($row->sharePercent, 1)];

        return ['from' => $point($rows[0]), 'to' => $point($rows[count($rows) - 1])];
    }
}
```

`\DateTimeImmutable` per `use DateTimeImmutable;` importieren. Die Closures mit `$row` bekommen den Typ `EvShare` (`use App\Entity\EvShare;`), damit Mago analyze zufrieden ist.

`src/Controller/Api/ReviewController.php`:

```php
<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Review\ReviewProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Year review („Jahresrückblick“): available years and one year.
 */
final readonly class ReviewController
{
    public function __construct(
        private ReviewProvider $reviews,
    ) {}

    private static function json(mixed $data, int $status = 200): JsonResponse
    {
        $response = new JsonResponse(null, $status);
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_PRESERVE_ZERO_FRACTION);

        return $response->setData($data);
    }

    #[Route('/api/review', name: 'api_review_years', methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function years(): JsonResponse
    {
        return self::json(['years' => $this->reviews->years()]);
    }

    #[Route('/api/review/{year}', name: 'api_review', requirements: ['year' => '\d{4}'], methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function review(int $year): JsonResponse
    {
        $review = $this->reviews->review($year);

        return null === $review
            ? self::json(['error' => sprintf('Für %d liegt kein Rückblick vor.', $year)], 404)
            : self::json($review);
    }
}
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit --filter 'ReferenceYearFilesTest|FleetCapacityTest|ReviewApiTest|Scenario'`
Expected: PASS. Die Szenario-Tests bleiben grün, weil `ReferenceYear` unverändert ist.

Weicht `worstMonth` im Fixture ab, etwa weil eine Anlage im Februar stillgelegt wird, die Erwartung anhand der Flotte im Fixture begründet anpassen. Die Assertion nicht einfach löschen.

- [ ] **Step 5: Mago und Commit**

```bash
vendor/bin/mago fmt && vendor/bin/mago lint && vendor/bin/mago analyze
git add config/packages/singoldstrom.yaml src/Review src/Controller/Api/ReviewController.php tests/Fixtures/review tests/Unit/Review tests/Functional/Api/ReviewApiTest.php
git commit --no-verify -m "feat(api): add the year review"
```

---

### Task 4: Seite „Jahresrückblick“, Routen, Footer, Januar-Teaser, `/ueber#rueckblick`

**Files:**
- Modify: `frontend/src/api/types.ts` (`Review`, `ReviewYears`)
- Modify: `frontend/src/test/fixtures.ts` (`review`, `reviewYears`, `API`-Einträge)
- Create: `frontend/src/components/review/reviewText.ts`, `frontend/src/components/review/reviewText.test.ts`
- Create: `frontend/src/components/review/ReviewMonthsChart.tsx`
- Create: `frontend/src/pages/ReviewPage.tsx`, `frontend/src/pages/ReviewPage.test.tsx`
- Create: `frontend/src/components/dashboard/ReviewTeaser.tsx`, `frontend/src/components/dashboard/ReviewTeaser.test.tsx`
- Modify: `frontend/src/App.tsx`, `frontend/src/App.test.tsx`
- Modify: `frontend/src/components/layout/Footer.tsx`, `frontend/src/components/layout/Footer.test.tsx`
- Modify: `frontend/src/pages/HomePage.tsx`, `frontend/src/pages/AboutPage.tsx`, `frontend/src/pages/AboutPage.test.tsx`
- Modify: `src/Controller/FrontendController.php`, `tests/Functional/FrontendControllerTest.php`

**Interfaces:**
- Consumes: `GET /api/review`, `GET /api/review/{year}` (Task 3), `Meta.equivalents`, `Meta.co2`
- Produces:
  - `export function ReviewPage({ year }: { year: number | null })`
  - `export function ReviewTeaser({ now }: { now?: Date })`
  - `export function berlinMonth(date: Date): number` mit Rückgabe 1–12, exportiert aus `reviewText.ts`, wiederverwendet in Task 8
  - `export function yearChange(current: number, previous: number): string`
  - `export function yearlySentences(kwh: number, factors: Equivalent[]): string[]`

- [ ] **Step 1: Typen und Fixtures**

`frontend/src/api/types.ts`:

```ts
export interface ReviewYears {
  /** neuestes Jahr zuerst */
  years: number[];
}

export interface ReviewMonth {
  month: string;
  energyMwh: number;
}

export interface Review {
  year: number;
  energyMwh: number;
  previousYear: { year: number; energyMwh: number } | null;
  months: ReviewMonth[];
  bestMonth: ReviewMonth;
  worstMonth: ReviewMonth;
  buildout: {
    addedKwp: number;
    addedUnits: number;
    addedStorageKwh: number;
    addedChargePoints: number;
    balcony: { added: number; addedKwp: number | null };
  };
  co2: { tonnes: number; factorYear: number } | null;
  evShare: { from: { period: string; sharePercent: number }; to: { period: string; sharePercent: number } } | null;
  source: string;
}
```

`frontend/src/test/fixtures.ts`:

```ts
const MONTH_MWH = [640.2, 1210.5, 2105.0, 2890.3, 3510.8, 3900.1, 3850.4, 3320.9, 2480.6, 1530.2, 720.3, 410.7];

export const review: Review = {
  year: 2025,
  energyMwh: 26570.0,
  previousYear: { year: 2024, energyMwh: 24100.0 },
  months: MONTH_MWH.map((energyMwh, index) => ({ month: `2025-${String(index + 1).padStart(2, '0')}`, energyMwh })),
  bestMonth: { month: '2025-06', energyMwh: 3900.1 },
  worstMonth: { month: '2025-12', energyMwh: 410.7 },
  buildout: { addedKwp: 3100.4, addedUnits: 310, addedStorageKwh: 2900.0, addedChargePoints: 8, balcony: { added: 120, addedKwp: 95.2 } },
  co2: { tonnes: 9140.1, factorYear: 2025 },
  evShare: { from: { period: '2025-01-01', sharePercent: 2.9 }, to: { period: '2026-01-01', sharePercent: 4.1 } },
  source: 'Open-Meteo Archiv, Schätzung ohne Satellitenkorrektur',
};

export const reviewYears: ReviewYears = { years: [2025, 2024] };
```

In `API` ergänzen:

```ts
  '/api/review': reviewYears,
  '/api/review/2025': review,
  '/api/review/2024': { ...review, year: 2024, previousYear: null, co2: null, evShare: null },
```

- [ ] **Step 2: Failing tests für Texte, Seite, Teaser, Routing**

`frontend/src/components/review/reviewText.test.ts`:

```ts
import { describe, expect, it } from 'vitest';
import { meta } from '../../test/fixtures';
import { berlinMonth, yearChange, yearlySentences } from './reviewText';

describe('reviewText', () => {
  it('describes the change to the previous year', () => {
    expect(yearChange(110, 100)).toBe('10 % mehr als im Vorjahr');
    expect(yearChange(90, 100)).toBe('10 % weniger als im Vorjahr');
    expect(yearChange(100, 100)).toBe('so viel wie im Vorjahr');
  });

  it('turns a year of energy into households and kilometres', () => {
    const sentences = yearlySentences(3_000_000, meta.equivalents);
    expect(sentences[0]).toMatch(/Jahresverbrauch von rund 1\.0\d\d Haushalten/);
    expect(sentences.some((sentence) => sentence.includes('E-Auto'))).toBe(true);
  });

  it('reads the month in Berlin', () => {
    // 31.12. 23:30 UTC is already January in Berlin
    expect(berlinMonth(new Date('2026-12-31T23:30:00Z'))).toBe(1);
    expect(berlinMonth(new Date('2026-06-15T12:00:00Z'))).toBe(6);
  });
});
```

Hinweis: `meta.equivalents` im Fixture enthält `household_day` (8,2 kWh) und `ev_100km`. Vorher in `fixtures.ts` nachsehen. Rechnung: 3.000.000 kWh / (8,2 × 365) ≈ 1.002 Haushalte. Stehen andere Werte im Fixture, die Regex an die echten Werte anpassen.

`frontend/src/pages/ReviewPage.test.tsx`:

```tsx
import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { mockApi, reviewYears } from '../test/fixtures';

describe('ReviewPage', () => {
  it('shows the newest year by default', async () => {
    mockApi();
    render(<App path="/rueckblick" />);
    expect(document.title).toBe('Jahresrückblick – Singoldstrom');
    expect(await screen.findByRole('heading', { level: 1, name: 'Jahresrückblick 2025' })).toBeInTheDocument();
    expect(await screen.findByText('26.570 MWh')).toBeInTheDocument();
    expect(screen.getByText('10 % mehr als im Vorjahr')).toBeInTheDocument();
    // Best and worst month also appear in the month table once the chart has loaded
    expect(screen.getAllByText(/Juni 2025/).length).toBeGreaterThan(0);
    expect(screen.getAllByText(/Dezember 2025/).length).toBeGreaterThan(0);
    const buildout = screen.getByRole('list', { name: 'Zubau 2025' });
    expect(within(buildout).getByText('120')).toBeInTheDocument();
    expect(screen.getByText(/9\.140 t CO₂/)).toBeInTheDocument();
    expect(screen.getByText(/von 2,9 % auf 4,1 %/)).toBeInTheDocument();
    expect(screen.getByRole('table', { name: 'Sonnenstrom je Monat 2025' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Schätzung aus Wetterarchivdaten/ })).toHaveAttribute('href', '/ueber#rueckblick');
    expect(screen.getByRole('navigation', { name: 'Jahr wählen' })).toHaveTextContent('2024');
  });

  it('shows an older year without previous year, CO₂ and electric car share', async () => {
    mockApi();
    render(<App path="/rueckblick/2024" />);
    expect(await screen.findByRole('heading', { level: 1, name: 'Jahresrückblick 2024' })).toBeInTheDocument();
    await screen.findByRole('table', { name: 'Sonnenstrom je Monat 2024' });
    expect(screen.queryByText(/als im Vorjahr/)).not.toBeInTheDocument();
    expect(screen.queryByText(/t CO₂/)).not.toBeInTheDocument();
    expect(screen.queryByText(/E-Auto-Anteil/)).not.toBeInTheDocument();
  });

  it('names the factor year when it differs', async () => {
    mockApi();
    render(<App path="/rueckblick/2025" />);
    expect(await screen.findByText(/9\.140 t CO₂/)).toBeInTheDocument();
    expect(screen.queryByText(/mit dem Faktor für/)).not.toBeInTheDocument();
  });

  it('explains a missing year and links the available ones', async () => {
    mockApi();
    render(<App path="/rueckblick/2019" />);
    expect(await screen.findByText('Für 2019 liegt noch kein Rückblick vor.')).toBeInTheDocument();
    // Linked in the year navigation and in the message
    const links = screen.getAllByRole('link', { name: '2025' });
    expect(links.length).toBe(2);
    expect(links.every((link) => link.getAttribute('href') === '/rueckblick/2025')).toBe(true);
  });

  it('says so when there is no year at all', async () => {
    mockApi({ '/api/review': { ...reviewYears, years: [] } });
    render(<App path="/rueckblick" />);
    expect(await screen.findByText(/Noch kein Jahresrückblick/)).toBeInTheDocument();
  });

  it('shows an error when the years cannot be loaded', async () => {
    mockApi({}, ['/api/review']);
    render(<App path="/rueckblick" />);
    expect(await screen.findByRole('alert')).toHaveTextContent('Der Jahresrückblick konnte nicht geladen werden.');
  });
});
```

`frontend/src/components/dashboard/ReviewTeaser.test.tsx`:

```tsx
import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi } from '../../test/fixtures';
import { ReviewTeaser } from './ReviewTeaser';

describe('ReviewTeaser', () => {
  it('links last year in January', async () => {
    mockApi({ '/api/review': { years: [2026, 2025] } });
    render(<ReviewTeaser now={new Date('2027-01-08T10:00:00Z')} />);
    expect(await screen.findByRole('link', { name: /Rückblick 2026/ })).toHaveAttribute('href', '/rueckblick/2026');
  });

  it('stays hidden outside January or without last year', async () => {
    mockApi({ '/api/review': { years: [2025] } });
    const { container, rerender } = render(<ReviewTeaser now={new Date('2027-01-08T10:00:00Z')} />);
    await new Promise((resolve) => setTimeout(resolve, 0));
    expect(container).toBeEmptyDOMElement();
    rerender(<ReviewTeaser now={new Date('2026-12-08T10:00:00Z')} />);
    expect(container).toBeEmptyDOMElement();
  });
});
```

In `frontend/src/components/layout/Footer.test.tsx` ergänzen:

```tsx
    expect(screen.getByRole('link', { name: 'Jahresrückblick' })).toHaveAttribute('href', '/rueckblick');
```

In `tests/Functional/FrontendControllerTest.php` in `pages()` ergänzen:

```php
        yield 'review' => ['/rueckblick', 'Jahresrückblick – Singoldstrom'];
        yield 'review-year' => ['/rueckblick/2025', 'Jahresrückblick – Singoldstrom'];
```

- [ ] **Step 3: Run tests to verify they fail**

Run: `NODE_PATH=/tmp/nb/node_modules npx vitest run src/components/review src/pages/ReviewPage.test.tsx src/components/dashboard/ReviewTeaser.test.tsx src/components/layout/Footer.test.tsx` und `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit --filter FrontendControllerTest`
Expected: FAIL. Die Module fehlen, die Route `/rueckblick` liefert 404, der Footer-Link fehlt.

- [ ] **Step 4: Implement**

`frontend/src/components/review/reviewText.ts`:

```ts
import type { Equivalent } from '../../api/types';
import { formatCount, equivalentSentences } from '../../lib/equivalents';
import { formatNumber } from '../../lib/format';

const BERLIN_MONTH = new Intl.DateTimeFormat('en-US', { month: 'numeric', timeZone: 'Europe/Berlin' });
const MONTH = new Intl.DateTimeFormat('de-DE', { month: 'long', year: 'numeric', timeZone: 'UTC' });

/** Monat (1–12) in Schwabmünchen */
export function berlinMonth(date: Date): number {
  return Number(BERLIN_MONTH.format(date));
}

/** „2025-06“ → „Juni 2025“ */
export function monthLabel(month: string): string {
  return MONTH.format(new Date(`${month}-01T00:00:00Z`));
}

export function yearChange(current: number, previous: number): string {
  const percent = previous > 0 ? Math.round(((current - previous) / previous) * 100) : 0;
  if (percent === 0) {
    return 'so viel wie im Vorjahr';
  }
  return `${formatNumber(Math.abs(percent))} % ${percent > 0 ? 'mehr' : 'weniger'} als im Vorjahr`;
}

/** Jahresmenge in Haushalte (Tagesbedarf × 365) und E-Auto-Kilometer */
export function yearlySentences(kwh: number, factors: Equivalent[]): string[] {
  const household = factors.find((factor) => factor.key === 'household_day');
  const sentences: string[] = [];
  if (household && household.kwh > 0) {
    const households = Math.round(kwh / (household.kwh * 365));
    sentences.push(`Das entspricht dem Jahresverbrauch von rund ${formatCount(households)} Haushalten.`);
  }
  return [...sentences, ...equivalentSentences(kwh, factors.filter((factor) => factor.key === 'ev_100km'))];
}
```

`frontend/src/components/review/ReviewMonthsChart.tsx`:

```tsx
import { Bar, BarChart, CartesianGrid, Cell, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import type { Review } from '../../api/types';
import { useThemeColors } from '../../hooks/useThemeColors';
import { formatNumber } from '../../lib/format';
import { ChartTable } from '../dashboard/ChartTable';
import { monthLabel } from './reviewText';

const SHORT = new Intl.DateTimeFormat('de-DE', { month: 'short', timeZone: 'UTC' });

/** Monatsbalken; bester und schwächster Monat hervorgehoben */
export function ReviewMonthsChart({ review }: { review: Review }) {
  const colors = useThemeColors();
  const data = review.months.map((row) => ({ ...row, label: SHORT.format(new Date(`${row.month}-01T00:00:00Z`)) }));

  return (
    <section aria-labelledby="review-months-heading" className="card">
      <h2 id="review-months-heading" className="text-h2 font-semibold">
        Sonnenstrom je Monat
      </h2>
      <div role="img" aria-label={`Geschätzter Sonnenstrom je Monat ${review.year}`} className="mt-4 h-64 w-full">
        <ResponsiveContainer width="100%" height="100%" initialDimension={{ width: 560, height: 256 }}>
          <BarChart data={data} margin={{ top: 8, right: 8, bottom: 0, left: -8 }}>
            <CartesianGrid vertical={false} stroke={colors.line} strokeDasharray="2 4" />
            <XAxis dataKey="label" tick={{ fill: colors.muted, fontSize: 12 }} axisLine={false} tickLine={false} />
            <YAxis tick={{ fill: colors.muted, fontSize: 12 }} axisLine={false} tickLine={false} width={52} />
            <Tooltip
              formatter={(value) => [`${formatNumber(Number(value))} MWh`, 'Sonnenstrom']}
              contentStyle={{ background: colors.surface, borderColor: colors.line, borderRadius: 14, color: colors.text }}
              itemStyle={{ color: colors.text }}
              separator=": "
            />
            <Bar dataKey="energyMwh" radius={[4, 4, 0, 0]} isAnimationActive={false}>
              {data.map((row) => (
                <Cell
                  key={row.month}
                  fill={row.month === review.bestMonth.month ? colors.sun : row.month === review.worstMonth.month ? colors.muted : colors.line}
                />
              ))}
            </Bar>
          </BarChart>
        </ResponsiveContainer>
      </div>
      <ChartTable
        caption={`Sonnenstrom je Monat ${review.year}`}
        head={['Monat', 'Sonnenstrom']}
        rows={review.months.map((row) => [monthLabel(row.month), `${formatNumber(row.energyMwh)} MWh`])}
      />
    </section>
  );
}
```

Vor der Umsetzung `useThemeColors` prüfen: Gibt es `colors.line`, `colors.sun` und `colors.muted`? `EvShareCard` nutzt `line`, `muted`, `sun`, `surface` und `text`. Ist `line` für Balken zu blass, `colors.sunSoft` nehmen, falls vorhanden, sonst `colors.muted` mit `fillOpacity={0.4}`.

`ChartTable` bekommt vermutlich ein `<caption>` und ist dann über den Rollennamen erreichbar, das ist im Test von `EvShareCard` so belegt. Der Seitentest sucht die Tabelle „Sonnenstrom je Monat 2025“.

`frontend/src/pages/ReviewPage.tsx`:

```tsx
import { lazy, Suspense } from 'react';
import type { Meta, Review, ReviewYears } from '../api/types';
import { Placeholder } from '../components/dashboard/Placeholder';
import { monthLabel, yearChange, yearlySentences } from '../components/review/reviewText';
import { useApi } from '../hooks/useApi';
import { formatDate, formatNumber, formatPeak } from '../lib/format';

const ReviewMonthsChart = lazy(() =>
  import('../components/review/ReviewMonthsChart').then((module) => ({ default: module.ReviewMonthsChart })),
);

export function ReviewPage({ year }: { year: number | null }) {
  const years = useApi<ReviewYears>('/api/review');
  const selected = year ?? (years.status === 'ok' ? (years.data.years[0] ?? null) : null);

  return (
    <>
      <div className="bg-hero pb-16 pt-6 text-white">
        <div className="container-page">
          <h1 className="font-display text-4xl font-semibold sm:text-5xl">Jahresrückblick{selected !== null ? ` ${selected}` : ''}</h1>
          <p className="mt-3 max-w-2xl text-hero-muted">
            Ein Jahr Sonnenstrom und Ausbau in Schwabmünchen.{' '}
            <a className="underline hover:text-white" href="/ueber#rueckblick">
              Schätzung aus Wetterarchivdaten
            </a>
            .
          </p>
          {years.status === 'ok' && years.data.years.length > 0 ? (
            <nav aria-label="Jahr wählen" className="mt-4 flex flex-wrap gap-2">
              {years.data.years.map((item) => (
                <a
                  key={item}
                  href={`/rueckblick/${item}`}
                  aria-current={item === selected ? 'page' : undefined}
                  className="inline-flex min-h-11 items-center rounded-full px-4 underline aria-[current=page]:bg-white/15 aria-[current=page]:no-underline"
                >
                  {item}
                </a>
              ))}
            </nav>
          ) : null}
        </div>
      </div>
      <div className="container-page -mt-10 space-y-8">
        {years.status === 'error' ? (
          <p role="alert" className="card">
            Der Jahresrückblick konnte nicht geladen werden.
          </p>
        ) : years.status === 'loading' ? (
          <Placeholder state="loading" label="Jahresrückblick" />
        ) : selected === null ? (
          <p className="card">Noch kein Jahresrückblick. Der erste erscheint, sobald die Wetterdaten eines ganzen Jahres vorliegen.</p>
        ) : years.data.years.includes(selected) ? (
          <ReviewYear year={selected} />
        ) : (
          <div className="card">
            <p>Für {selected} liegt noch kein Rückblick vor.</p>
            <p className="mt-2">
              Verfügbar:{' '}
              {years.data.years.map((item, index) => (
                <span key={item}>
                  {index > 0 ? ', ' : ''}
                  <a className="underline" href={`/rueckblick/${item}`}>
                    {item}
                  </a>
                </span>
              ))}
            </p>
          </div>
        )}
      </div>
    </>
  );
}

function ReviewYear({ year }: { year: number }) {
  const review = useApi<Review>(`/api/review/${year}`);
  const meta = useApi<Meta>('/api/meta');
  if (review.status !== 'ok') {
    return <Placeholder state={review.status} label="Jahresrückblick" />;
  }
  const data = review.data;
  const sentences = meta.status === 'ok' ? yearlySentences(data.energyMwh * 1000, meta.data.equivalents) : [];

  return (
    <>
      <section className="card">
        <p className="text-sm text-muted">Geschätzter Sonnenstrom {data.year}</p>
        <p className="mt-1 font-display text-5xl font-semibold tabular-nums">{formatNumber(data.energyMwh)} MWh</p>
        {data.previousYear ? <p className="mt-2">{yearChange(data.energyMwh, data.previousYear.energyMwh)}</p> : null}
        <p className="mt-2">
          Sonnigster Monat: {monthLabel(data.bestMonth.month)} ({formatNumber(data.bestMonth.energyMwh)} MWh), schwächster:{' '}
          {monthLabel(data.worstMonth.month)} ({formatNumber(data.worstMonth.energyMwh)} MWh).
        </p>
        {sentences.map((sentence) => (
          <p key={sentence} className="mt-2 text-muted">
            {sentence}
          </p>
        ))}
        {data.co2 ? (
          <p className="mt-2">
            Rund {formatNumber(data.co2.tonnes)} t CO₂ vermieden
            {data.co2.factorYear !== data.year ? ` (mit dem Faktor für ${data.co2.factorYear})` : ''}.
          </p>
        ) : null}
      </section>

      <Suspense fallback={<Placeholder state="loading" label="Sonnenstrom je Monat" />}>
        <ReviewMonthsChart review={data} />
      </Suspense>

      <section aria-labelledby="review-buildout-heading" className="card">
        <h2 id="review-buildout-heading" className="text-h2 font-semibold">
          Zubau {data.year}
        </h2>
        <ul aria-label={`Zubau ${data.year}`} className="mt-4 grid grid-cols-[minmax(0,1fr)] gap-4 sm:grid-cols-3">
          <Figure label="Neue Solarleistung" value={formatPeak(data.buildout.addedKwp)} />
          <Figure label="Neue Solaranlagen" value={formatNumber(data.buildout.addedUnits)} />
          <Figure label="Neue Speicher" value={`${formatNumber(data.buildout.addedStorageKwh)} kWh`} />
          <Figure label="Neue Balkonkraftwerke" value={formatNumber(data.buildout.balcony.added)} />
          <Figure label="Neue Ladepunkte" value={formatNumber(data.buildout.addedChargePoints)} />
        </ul>
      </section>

      {data.evShare ? (
        <section className="card">
          <h2 className="text-h2 font-semibold">E-Auto-Anteil</h2>
          <p className="mt-2">
            Der Anteil der Pkw mit Elektroantrieb stieg von {formatNumber(data.evShare.from.sharePercent, 1)} % auf{' '}
            {formatNumber(data.evShare.to.sharePercent, 1)} % ({formatDate(data.evShare.from.period)} bis {formatDate(data.evShare.to.period)},
            Kraftfahrt-Bundesamt).
          </p>
        </section>
      ) : null}

      <p className="text-sm text-muted">Quelle der Erzeugung: {data.source}.</p>
    </>
  );
}

function Figure({ label, value }: { label: string; value: string }) {
  return (
    <li className="rounded-card bg-surface-muted p-4">
      <span className="block text-sm text-muted">{label}</span>
      <span className="mt-1 block font-display text-2xl font-semibold tabular-nums">{value}</span>
    </li>
  );
}
```

Passend dazu:
- Klassennamen wie `bg-surface-muted` an die vorhandenen Utilities anpassen. Beim Suchen nach `rounded-card` sieht man, was andere Kacheln nutzen, und das wird übernommen.
- Wenn der Anteil nicht gestiegen ist, „stieg“ neutral formulieren: „änderte sich von … auf …“, falls `to < from`.

`frontend/src/components/dashboard/ReviewTeaser.tsx`:

```tsx
import type { ReviewYears } from '../../api/types';
import { useApi } from '../../hooks/useApi';
import { berlinMonth } from '../review/reviewText';

const BERLIN_YEAR = new Intl.DateTimeFormat('en-US', { year: 'numeric', timeZone: 'Europe/Berlin' });

/** Im Januar: Hinweis auf den Rückblick des Vorjahres, sobald er vorliegt */
export function ReviewTeaser({ now = new Date() }: { now?: Date }) {
  const january = berlinMonth(now) === 1;
  const years = useApi<ReviewYears>('/api/review');
  const last = Number(BERLIN_YEAR.format(now)) - 1;
  if (!january || years.status !== 'ok' || !years.data.years.includes(last)) {
    return null;
  }

  return (
    <div className="container-page mt-8">
      <a href={`/rueckblick/${last}`} className="card block font-semibold underline">
        Rückblick {last}: So viel Sonnenstrom hat Schwabmünchen im vergangenen Jahr erzeugt
      </a>
    </div>
  );
}
```

`ReviewTeaser` ruft `useApi` auch außerhalb des Januars auf, damit die Hook-Reihenfolge stabil bleibt. Die Anfrage ist gecacht und klein.

In `frontend/src/pages/HomePage.tsx` nach `<RecordHint …/>` einfügen: `<ReviewTeaser />`.

`frontend/src/App.tsx`:
- `ReviewPage` importieren.
- Vor `const route = ROUTES[normalized];` ergänzen:

```tsx
const REVIEW_PATH = /^\/rueckblick(?:\/(\d{4}))?$/;
```

und in `App`:

```tsx
  const review = REVIEW_PATH.exec(normalized);
  const route = review
    ? { title: 'Jahresrückblick – Singoldstrom', render: () => <ReviewPage year={review[1] ? Number(review[1]) : null} /> }
    : ROUTES[normalized];
```

`REVIEW_PATH` auf Modulebene definieren, also außerhalb der Funktion. In `frontend/src/App.test.tsx` ergänzen, dass `/rueckblick/2025` den Titel setzt. Die Abdeckung dafür liefert schon `ReviewPage.test.tsx`, ein zusätzlicher Test ist nur nötig, wenn `App.test.tsx` Routen explizit auflistet.

`frontend/src/components/layout/Footer.tsx`: in der Liste „Weitere Seiten“ nach „Daten“ ergänzen:

```tsx
            <li><a className="inline-flex min-h-11 items-center underline hover:text-white" href="/rueckblick">Jahresrückblick</a></li>
```

`frontend/src/pages/AboutPage.tsx`: nach dem Abschnitt `#rekorde` ergänzen:

```tsx
      <h2 id="rueckblick">Jahresrückblick</h2>
      <p>
        Der Jahresrückblick rechnet nicht mit den Live-Schätzungen, sondern mit stündlichen Einstrahlungsdaten aus dem Wetterarchiv von
        Open-Meteo. Für jede Stunde nehmen wir den Ertrag pro kWp der heutigen Ausrichtungen und multiplizieren ihn mit der Leistung, die
        an diesem Tag laut Marktstammdatenregister in Betrieb war. Eine Satellitenkorrektur gibt es dabei nicht. Deshalb weichen die
        Summen etwas von den Tageswerten und Rekorden ab.
      </p>
```

In `frontend/src/pages/AboutPage.test.tsx` ergänzen:

```tsx
    expect(screen.getByRole('heading', { name: 'Jahresrückblick' })).toBeInTheDocument();
```

`src/Controller/FrontendController.php`:
- In `PAGES` ergänzen:

```php
        'review' => [
            'title' => 'Jahresrückblick – Singoldstrom',
            'description' => 'Ein Jahr Sonnenstrom in Schwabmünchen: Erzeugung je Monat, Zubau, CO₂ und E-Auto-Anteil.',
        ],
```

- Die Routen ergänzen:

```php
    #[Route('/rueckblick', name: 'review', methods: ['GET'])]
    #[Route('/rueckblick/{year}', name: 'review-year', requirements: ['year' => '\d{4}'], methods: ['GET'])]
```

- In `page()` die erste Zeile ersetzen:

```php
        $name = (string) $request->attributes->get('_route');
        $page = self::PAGES['review-year' === $name ? 'review' : $name] ?? self::PAGES['home'];
```

- [ ] **Step 5: Run tests and typecheck**

Run: Vitest für die geänderten Dateien plus `src/pages/HomePage.test.tsx` und `src/pages/AboutPage.test.tsx`, dazu `tsc --noEmit` und `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit --filter FrontendControllerTest`
Expected: PASS.

- [ ] **Step 6: Mago und Commit**

```bash
vendor/bin/mago fmt && vendor/bin/mago lint && vendor/bin/mago analyze
git add frontend/src src/Controller/FrontendController.php tests/Functional/FrontendControllerTest.php
git commit --no-verify -m "feat(ui): add the year review page"
```

---

### Task 5: Tabelle `weather_hour`, Migration, Repository und `WeatherClient`

**Files:**
- Create: `src/Entity/WeatherHour.php`
- Create: `src/Repository/WeatherHourRepository.php`
- Create: `src/Migrations/Version20261219700000.php`
- Create: `src/Weather/WeatherClient.php`
- Modify: `tests/Unit/Migrations/MigrationsTest.php` (neuer Eintrag)
- Modify: `tests/Functional/EstimationTestCase.php` (`mockWeather()`, aufgerufen in `mockOpenMeteo()`)
- Test: `tests/Unit/Weather/WeatherClientTest.php`, `tests/Functional/Weather/WeatherHourRepositoryTest.php`

**Interfaces:**
- Produces:
  - `WeatherHourRepository::upsert(array<int, float> $temperatures, string $source, DateTimeImmutable $now): int`. Die Schlüssel sind Unix-Timestamps zum Stundenbeginn in UTC. Rückgabe: Anzahl geschriebener Zeilen. `forecast` überschreibt keine `archive`-Zeile.
  - `WeatherHourRepository::temperatures(DateTimeImmutable $fromUtc, DateTimeImmutable $toUtc): array<int, float>` liefert Timestamp → °C für [from, to).
  - `WeatherHourRepository::earliestHour(): ?DateTimeImmutable`
  - `WeatherClient::forecast(int $pastDays = 2, int $forecastDays = 2): array<int, float>`
  - `WeatherClient::archive(DateTimeImmutable $from, DateTimeImmutable $to): array<int, float>`
  - `WeatherClient::FORECAST`, `WeatherClient::ARCHIVE` als URL-Konstanten
  - `EstimationTestCase::weatherFactory(float $forecastC = 2.0, float $archiveC = 0.0): Closure` ist die Callback-Funktion `(string $method, string $url): JsonMockResponse`. Sie liefert stündliche Werte. Forecast: vom Tag `NOW` − 2 bis `NOW` + 2, 00:00 UTC bis 23:00 UTC. Archiv: für den angefragten `start_date` bis `end_date`.
  - `EstimationTestCase::weatherResponses(float $forecastC = 2.0, float $archiveC = 0.0): MockHttpClient` liefert `new MockHttpClient(self::weatherFactory(...))`.
  - `EstimationTestCase::mockWeather(?MockHttpClient $client = null): void`

- [ ] **Step 1: Write the failing tests**

`tests/Unit/Weather/WeatherClientTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Weather;

use App\Weather\WeatherClient;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class WeatherClientTest extends TestCase
{
    public function testForecastAsksForHourlyTemperatureInGmt(): void
    {
        $requested = '';
        $client = new MockHttpClient(static function (string $method, string $url) use (&$requested): JsonMockResponse {
            $requested = $url;

            return new JsonMockResponse(['hourly' => [
                'time' => ['2026-12-17T00:00', '2026-12-17T01:00', '2026-12-17T02:00'],
                'temperature_2m' => [1.5, null, -0.5],
            ]]);
        });

        $values = new WeatherClient($client, 48.18, 10.76)->forecast();

        static::assertStringStartsWith(WeatherClient::FORECAST, $requested);
        static::assertStringContainsString('hourly=temperature_2m', $requested);
        static::assertStringContainsString('timezone=GMT', $requested);
        static::assertStringContainsString('past_days=2', $requested);
        $midnight = new DateTimeImmutable('2026-12-17 00:00 UTC')->getTimestamp();
        static::assertSame([$midnight => 1.5, $midnight + 7200 => -0.5], $values);
    }

    public function testArchiveAsksForTheDateRange(): void
    {
        $requested = '';
        $client = new MockHttpClient(static function (string $method, string $url) use (&$requested): JsonMockResponse {
            $requested = $url;

            return new JsonMockResponse(['hourly' => ['time' => ['2025-01-01T00:00'], 'temperature_2m' => [-3.0]]]);
        });

        $values = new WeatherClient($client, 48.18, 10.76)->archive(
            new DateTimeImmutable('2025-01-01 UTC'),
            new DateTimeImmutable('2026-12-11 UTC'),
        );

        static::assertStringStartsWith(WeatherClient::ARCHIVE, $requested);
        static::assertStringContainsString('start_date=2025-01-01', $requested);
        static::assertStringContainsString('end_date=2026-12-11', $requested);
        static::assertSame([new DateTimeImmutable('2025-01-01 00:00 UTC')->getTimestamp() => -3.0], $values);
    }

    public function testBrokenAnswerThrows(): void
    {
        $this->expectException(RuntimeException::class);

        new WeatherClient(new MockHttpClient(new JsonMockResponse(['hourly' => []])), 48.18, 10.76)->forecast();
    }
}
```

`tests/Functional/Weather/WeatherHourRepositoryTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Functional\Weather;

use App\Repository\WeatherHourRepository;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class WeatherHourRepositoryTest extends KernelTestCase
{
    private static function repository(): WeatherHourRepository
    {
        static::bootKernel();
        $repository = static::getContainer()->get(WeatherHourRepository::class);
        static::assertInstanceOf(WeatherHourRepository::class, $repository);

        return $repository;
    }

    public function testUpsertKeepsArchiveRowsAndReadsRanges(): void
    {
        $repository = self::repository();
        $now = new DateTimeImmutable('2026-12-17 11:00 UTC');
        $h0 = new DateTimeImmutable('2026-12-10 00:00 UTC')->getTimestamp();

        static::assertNull($repository->earliestHour());
        static::assertSame(2, $repository->upsert([$h0 => -1.0, $h0 + 3600 => -2.0], 'archive', $now));
        // Forecast: overwrites nothing from the archive, adds the new hour
        static::assertSame(1, $repository->upsert([$h0 => 5.0, $h0 + 7200 => 3.0], 'forecast', $now));
        // Forecast over forecast: updates
        static::assertSame(1, $repository->upsert([$h0 + 7200 => 4.0], 'forecast', $now));

        static::assertSame(
            [$h0 => -1.0, $h0 + 3600 => -2.0, $h0 + 7200 => 4.0],
            $repository->temperatures(new DateTimeImmutable('@' . $h0), new DateTimeImmutable('@' . ($h0 + 10_800))),
        );
        static::assertSame([], $repository->temperatures(new DateTimeImmutable('@' . ($h0 + 10_800)), new DateTimeImmutable('@' . ($h0 + 20_000))));
        static::assertEquals(new DateTimeImmutable('2026-12-10 00:00 UTC'), $repository->earliestHour());
    }
}
```

In `tests/Unit/Migrations/MigrationsTest.php` ergänzen:

```php
        yield 'weather hour' => ['CREATE TABLE weather_hour'];
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit --filter 'WeatherClientTest|WeatherHourRepositoryTest|MigrationsTest'`
Expected: FAIL, weil Klassen, Entity und Migration fehlen.

- [ ] **Step 3: Implement**

`src/Entity/WeatherHour.php`. Das Mapping dient dem Schema. Gelesen und geschrieben wird über DBAL im Repository:

```php
<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\WeatherHourRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Hourly air temperature (2 m) for the heat pump weather. Written via DBAL by WeatherHourRepository::upsert().
 */
#[ORM\Entity(repositoryClass: WeatherHourRepository::class)]
#[ORM\Table(name: 'weather_hour')]
#[ORM\UniqueConstraint(name: 'uniq_weather_hour_hour', columns: ['hour'])]
class WeatherHour
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    /** Start of the hour, UTC */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public private(set) DateTimeImmutable $hour;

    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $temperatureC = 0.0;

    /** forecast or archive; archive rows are never overwritten by the forecast */
    #[ORM\Column(length: 8)]
    public private(set) string $source = 'forecast';

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public private(set) DateTimeImmutable $updatedAt;

    public function __construct(DateTimeImmutable $hour, DateTimeImmutable $updatedAt)
    {
        $this->hour = $hour;
        $this->updatedAt = $updatedAt;
    }
}
```

`src/Repository/WeatherHourRepository.php`:

```php
<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\WeatherHour;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WeatherHour>
 */
class WeatherHourRepository extends ServiceEntityRepository
{
    public const string ARCHIVE = 'archive';
    public const string FORECAST = 'forecast';
    private const string FORMAT = 'Y-m-d H:i:s';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WeatherHour::class);
    }

    /**
     * @param array<int, float> $temperatures unix timestamp (start of hour, UTC) => °C
     */
    public function upsert(array $temperatures, string $source, DateTimeImmutable $now): int
    {
        if ([] === $temperatures) {
            return 0;
        }
        $connection = $this->getEntityManager()->getConnection();
        /** @var array<string, string> $existing hour => source */
        $existing = $connection->fetchAllKeyValue(
            'SELECT hour, source FROM weather_hour WHERE hour BETWEEN ? AND ?',
            [gmdate(self::FORMAT, min(array_keys($temperatures))), gmdate(self::FORMAT, max(array_keys($temperatures)))],
        );
        $updated = $now->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
        $written = 0;
        $connection->transactional(static function ($connection) use ($temperatures, $source, $existing, $updated, &$written): void {
            foreach ($temperatures as $timestamp => $celsius) {
                $hour = gmdate(self::FORMAT, $timestamp);
                $current = $existing[$hour] ?? null;
                if (self::FORECAST === $source && self::ARCHIVE === $current) {
                    continue;
                }
                $row = ['temperature_c' => $celsius, 'source' => $source, 'updated_at' => $updated];
                null === $current
                    ? $connection->insert('weather_hour', ['hour' => $hour, ...$row])
                    : $connection->update('weather_hour', $row, ['hour' => $hour]);
                ++$written;
            }
        });

        return $written;
    }

    /**
     * @return array<int, float> unix timestamp => °C for hours in [from, to)
     */
    public function temperatures(DateTimeImmutable $fromUtc, DateTimeImmutable $toUtc): array
    {
        $utc = new DateTimeZone('UTC');
        $rows = $this->getEntityManager()->getConnection()->fetchAllKeyValue(
            'SELECT hour, temperature_c FROM weather_hour WHERE hour >= ? AND hour < ? ORDER BY hour',
            [$fromUtc->setTimezone($utc)->format(self::FORMAT), $toUtc->setTimezone($utc)->format(self::FORMAT)],
        );
        $result = [];
        foreach ($rows as $hour => $celsius) {
            $result[new DateTimeImmutable((string) $hour, $utc)->getTimestamp()] = (float) $celsius;
        }

        return $result;
    }

    public function earliestHour(): ?DateTimeImmutable
    {
        $value = $this->getEntityManager()->getConnection()->fetchOne('SELECT MIN(hour) FROM weather_hour');

        return is_string($value) ? new DateTimeImmutable($value, new DateTimeZone('UTC')) : null;
    }
}
```

Hinweise zum Repository:
- Mago analyze verlangt für die Closure einen Typ. Deshalb `use Doctrine\DBAL\Connection;` ergänzen und `static function (Connection $connection)` schreiben, so wie in `DailyGenerationBuilder`.
- Liefert MariaDB `hour` als `2026-12-10 00:00:00` und SQLite ebenso, passen die Schlüssel in `$existing`. Das deckt der Repository-Test ab.

`src/Migrations/Version20261219700000.php`:

```php
<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219700000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Hourly air temperature for the heat pump weather';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');

        $this->addSql('CREATE TABLE weather_hour (id INT AUTO_INCREMENT NOT NULL, hour DATETIME NOT NULL, temperature_c DOUBLE PRECISION NOT NULL, source VARCHAR(8) NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX uniq_weather_hour_hour (hour), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE weather_hour');
    }
}
```

Wo Docker verfügbar ist, mit `make migrations-check` sicherstellen, dass `doctrine:schema:validate` keine Abweichung meldet. In der Sandbox geht das nicht, das kommt in den Bericht.

`src/Weather/WeatherClient.php`:

```php
<?php

declare(strict_types=1);

namespace App\Weather;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Hourly air temperature (2 m) from Open-Meteo: forecast API for the last and next days, archive API for the past.
 */
final readonly class WeatherClient
{
    public const string FORECAST = 'https://api.open-meteo.com/v1/forecast';
    public const string ARCHIVE = 'https://archive-api.open-meteo.com/v1/archive';
    private const string VARIABLE = 'temperature_2m';

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%app.city.latitude%')]
        private float $latitude,
        #[Autowire('%app.city.longitude%')]
        private float $longitude,
    ) {}

    /**
     * @return array<int, float> unix timestamp (start of hour, UTC) => °C
     */
    public function forecast(int $pastDays = 2, int $forecastDays = 2): array
    {
        return $this->fetch(self::FORECAST, ['past_days' => $pastDays, 'forecast_days' => $forecastDays]);
    }

    /**
     * @return array<int, float>
     */
    public function archive(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $utc = new DateTimeZone('UTC');

        return $this->fetch(self::ARCHIVE, [
            'start_date' => $from->setTimezone($utc)->format('Y-m-d'),
            'end_date' => $to->setTimezone($utc)->format('Y-m-d'),
        ]);
    }

    /**
     * @param array<string, int|string> $range
     *
     * @return array<int, float>
     */
    private function fetch(string $url, array $range): array
    {
        $data = $this->httpClient->request('GET', $url, [
            'query' => [
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
                'hourly' => self::VARIABLE,
                'timezone' => 'GMT',
                ...$range,
            ],
            'timeout' => 30,
        ])->toArray();

        $hourly = $data['hourly'] ?? null;
        $times = is_array($hourly) ? $hourly['time'] ?? null : null;
        $values = is_array($hourly) ? $hourly[self::VARIABLE] ?? null : null;
        if (!is_array($times) || !is_array($values)) {
            throw new RuntimeException('Open-Meteo response has no hourly.temperature_2m');
        }

        $utc = new DateTimeZone('UTC');
        $result = [];
        foreach ($times as $index => $time) {
            $date = is_string($time) ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $time, $utc) : false;
            $value = $values[$index] ?? null;
            if (false !== $date && (is_int($value) || is_float($value))) {
                $result[$date->getTimestamp()] = (float) $value;
            }
        }

        return $result;
    }
}
```

In `tests/Functional/EstimationTestCase.php` `use App\Weather\WeatherClient;` und `use Closure;` ergänzen und hinzufügen:

```php
    /**
     * Synthetic hourly temperatures: forecast constant $forecastC from NOW − 2 days to NOW + 2 days (whole UTC days),
     * archive constant $archiveC for the requested start_date..end_date.
     */
    protected static function weatherResponses(float $forecastC = 2.0, float $archiveC = 0.0): MockHttpClient
    {
        return new MockHttpClient(self::weatherFactory($forecastC, $archiveC));
    }

    /**
     * @return Closure(string, string): JsonMockResponse
     */
    protected static function weatherFactory(float $forecastC = 2.0, float $archiveC = 0.0): Closure
    {
        return static function (string $_method, string $url) use ($forecastC, $archiveC): JsonMockResponse {
            $query = [];
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $archive = str_starts_with($url, WeatherClient::ARCHIVE);
            $start = $archive
                ? new DateTimeImmutable(sprintf('%s 00:00 UTC', is_string($query['start_date'] ?? null) ? $query['start_date'] : '2025-01-01'))
                : new DateTimeImmutable(self::NOW)->setTime(0, 0)->modify('-2 days');
            $end = $archive
                ? new DateTimeImmutable(sprintf('%s 00:00 UTC', is_string($query['end_date'] ?? null) ? $query['end_date'] : '2025-01-02'))->modify('+1 day')
                : new DateTimeImmutable(self::NOW)->setTime(0, 0)->modify('+3 days');
            $times = [];
            $values = [];
            for ($hour = $start; $hour < $end; $hour = $hour->modify('+1 hour')) {
                $times[] = $hour->format('Y-m-d\TH:i');
                $values[] = $archive ? $archiveC : $forecastC;
            }

            return new JsonMockResponse(['hourly' => ['time' => $times, 'temperature_2m' => $values]]);
        };
    }

    protected static function mockWeather(?MockHttpClient $client = null): void
    {
        static::getContainer()->set(WeatherClient::class, new WeatherClient($client ?? self::weatherResponses(), 48.1789, 10.7578));
    }
```

In `mockOpenMeteo()` am Ende `self::mockWeather();` aufrufen. Damit ist jeder bestehende Test geschützt, der den Irradiance-Cron auslöst, sobald Task 6 den Updater dort einhängt.

- [ ] **Step 4: Run tests to verify they pass**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit --filter 'WeatherClientTest|WeatherHourRepositoryTest|MigrationsTest'`
Expected: PASS.

- [ ] **Step 5: Mago und Commit**

```bash
vendor/bin/mago fmt && vendor/bin/mago lint && vendor/bin/mago analyze
git add src/Entity/WeatherHour.php src/Repository/WeatherHourRepository.php src/Migrations/Version20261219700000.php src/Weather/WeatherClient.php tests/Unit/Weather tests/Functional/Weather tests/Unit/Migrations/MigrationsTest.php tests/Functional/EstimationTestCase.php
git commit --no-verify -m "feat(estimation): store hourly temperatures from open-meteo"
```

---

### Task 6: `WeatherUpdater` im Irradiance-Cron und Quelle auf `/status`

**Files:**
- Modify: `src/Enum/ImportType.php` (`case Weather = 'weather';`)
- Create: `src/Weather/WeatherUpdater.php`
- Modify: `src/Controller/Internal/CronController.php`
- Modify: `src/Monitoring/SourceStatus.php`
- Modify: `config/packages/singoldstrom.yaml` (`app.weather.interval_minutes`, `app.status.weather_warn_minutes`, `app.status.weather_error_minutes`)
- Test: `tests/Functional/Weather/WeatherUpdaterTest.php`, `tests/Functional/Internal/CronTest.php` (neuer Test), Status-Test anpassen (`grep -rn "evShare" tests/Functional/Monitoring` zeigt die Datei)

**Interfaces:**
- Consumes: `WeatherClient` und `WeatherHourRepository` (Task 5), `ImportRunRepository::findLatestSuccessful()`, `ImportFinishedEvent`
- Produces: `WeatherUpdater::updateIfDue(): ?ImportRun` liefert `null`, wenn kein Abruf fällig ist.

- [ ] **Step 1: Config und failing tests**

`config/packages/singoldstrom.yaml`:

```yaml
    # Wärmepumpen-Wetter: Temperatur höchstens so oft abrufen (läuft im 15-Minuten-Cron der Einstrahlung mit)
    app.weather.interval_minutes: 60
```

und unter den Status-Schwellen:

```yaml
    # Statusseite, Wetter: Gelb bzw. Rot ab diesem Alter des letzten erfolgreichen Abrufs
    app.status.weather_warn_minutes: 120
    app.status.weather_error_minutes: 360
```

`tests/Functional/Weather/WeatherUpdaterTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Functional\Weather;

use App\Enum\ImportStatus;
use App\Repository\WeatherHourRepository;
use App\Tests\Functional\EstimationTestCase;
use App\Weather\WeatherUpdater;
use DateTimeImmutable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class WeatherUpdaterTest extends EstimationTestCase
{
    private static function updater(): WeatherUpdater
    {
        $updater = static::getContainer()->get(WeatherUpdater::class);
        static::assertInstanceOf(WeatherUpdater::class, $updater);

        return $updater;
    }

    private static function rows(): WeatherHourRepository
    {
        $rows = static::getContainer()->get(WeatherHourRepository::class);
        static::assertInstanceOf(WeatherHourRepository::class, $rows);

        return $rows;
    }

    public function testFirstRunFetchesForecastAndBackfillsTheArchive(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::mockWeather();

        $run = self::updater()->updateIfDue();

        static::assertNotNull($run);
        static::assertSame(ImportStatus::Success, $run->status);
        static::assertEquals(new DateTimeImmutable('2025-01-01 00:00 UTC'), self::rows()->earliestHour());
        // Archive ends 6 days ago; forecast covers 15.–19.12.: 0 °C in the archive, 2 °C in the forecast
        $temps = self::rows()->temperatures(new DateTimeImmutable('2026-12-15 00:00 UTC'), new DateTimeImmutable('2026-12-15 01:00 UTC'));
        static::assertSame([new DateTimeImmutable('2026-12-15 00:00 UTC')->getTimestamp() => 2.0], $temps);
        static::assertSame(0.0, array_values(self::rows()->temperatures(new DateTimeImmutable('2025-06-01 UTC'), new DateTimeImmutable('2025-06-01 01:00 UTC')))[0]);
    }

    public function testSkipsWithinTheIntervalAndDoesNotBackfillTwice(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $calls = 0;
        $factory = self::weatherFactory();
        self::mockWeather(new MockHttpClient(static function (string $method, string $url) use (&$calls, $factory): JsonMockResponse {
            ++$calls;

            return $factory($method, $url);
        }));

        self::updater()->updateIfDue();
        static::assertSame(2, $calls);
        static::assertNull(self::updater()->updateIfDue());
        static::assertSame(2, $calls);

        static::mockTime('2026-12-17 12:01:00 UTC');
        static::assertNotNull(self::updater()->updateIfDue());
        // Only the forecast: the archive is complete
        static::assertSame(3, $calls);
    }

    public function testFailedFetchIsRecordedAndRetried(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::mockWeather(new MockHttpClient(new MockResponse('', ['http_code' => 503])));

        $run = self::updater()->updateIfDue();

        static::assertNotNull($run);
        static::assertSame(ImportStatus::Failed, $run->status);
        // No successful run within the interval: the next cron tries again
        static::assertNotNull(self::updater()->updateIfDue());
    }
}
```

`weatherFactory()` stammt aus Task 5. Der Test zählt die Aufrufe: zwei beim ersten Lauf (Forecast und Archiv), keiner innerhalb des Intervalls, einer danach (nur Forecast).

Neuer Test in `tests/Functional/Internal/CronTest.php`. Er prüft, dass ein Wetterfehler die Cron-Antwort nicht ändert. Den Aufruf des Crons wie in den vorhandenen Tests der Datei übernehmen, inklusive Token-Parameter (`grep -n "cron/irradiance" tests/Functional/Internal/CronTest.php`):

```php
    public function testWeatherFailureDoesNotChangeTheIrradianceResponse(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        self::importMastrFixture();
        self::mockOpenMeteo();
        self::mockWeather(new MockHttpClient(new MockResponse('', ['http_code' => 503])));

        $client->request('GET', '/api/internal/cron/irradiance?token=' . self::cronToken());

        static::assertResponseIsSuccessful();
        $weather = self::em()->getRepository(ImportRun::class)->findOneBy(['type' => ImportType::Weather]);
        static::assertInstanceOf(ImportRun::class, $weather);
        static::assertSame(ImportStatus::Failed, $weather->status);
    }
```

`self::cronToken()` durch die Art ersetzen, wie die Datei das Token schon bildet, zum Beispiel einen Konstanten- oder `$_ENV`-Zugriff. Gibt es keinen Helfer, den Ausdruck aus dem nächstliegenden Test übernehmen.

Im Status-Test, also dem Test, der `/api/status` oder `SourceStatus::sources()` prüft, die erwartete Liste um den Schlüssel `weather` erweitern. Ohne einen Weather-Lauf ist das Level `unknown`.

- [ ] **Step 2: Run tests to verify they fail**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit --filter 'WeatherUpdaterTest|CronTest|Status'`
Expected: FAIL, weil `WeatherUpdater` und `ImportType::Weather` fehlen.

- [ ] **Step 3: Implement**

`src/Enum/ImportType.php`: `case Weather = 'weather';` ergänzen.

`src/Weather/WeatherUpdater.php`:

```php
<?php

declare(strict_types=1);

namespace App\Weather;

use App\Entity\ImportRun;
use App\Enum\ImportType;
use App\Import\ImportFinishedEvent;
use App\Repository\ImportRunRepository;
use App\Repository\WeatherHourRepository;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;

/**
 * Runs inside the 15-minute irradiance cron, at most every interval: hourly temperatures (forecast) and, if hours
 * from 1 January of last year on are missing, one archive request. Archive rows are never overwritten.
 */
final readonly class WeatherUpdater
{
    /** The archive lags behind by about five days */
    private const int ARCHIVE_LAG_DAYS = 6;

    public function __construct(
        private WeatherClient $client,
        private WeatherHourRepository $rows,
        private ImportRunRepository $importRuns,
        private EventDispatcherInterface $dispatcher,
        private ClockInterface $clock,
        #[Autowire('%app.weather.interval_minutes%')]
        private int $intervalMinutes,
    ) {}

    public function updateIfDue(): ?ImportRun
    {
        $now = $this->clock->now();
        $last = $this->importRuns->findLatestSuccessful(ImportType::Weather);
        $lastAt = $last?->finishedAt;
        if (null !== $lastAt && ($now->getTimestamp() - $lastAt->getTimestamp()) < ($this->intervalMinutes * 60)) {
            return null;
        }

        $run = new ImportRun(ImportType::Weather, $now);
        $this->importRuns->save($run);
        try {
            $count = $this->rows->upsert($this->client->forecast(), WeatherHourRepository::FORECAST, $now);
            $archive = $this->backfill($now);
            $run->succeed($count + $archive, $this->clock->now(), sprintf('%d forecast hours, %d archive hours', $count, $archive));
        } catch (HttpClientException|RuntimeException $exception) {
            $run->fail($exception->getMessage(), $this->clock->now());
        }
        $this->importRuns->save($run);
        $this->dispatcher->dispatch(new ImportFinishedEvent($run));

        return $run;
    }

    private function backfill(DateTimeImmutable $now): int
    {
        $utc = new DateTimeZone('UTC');
        $start = new DateTimeImmutable(sprintf('%d-01-01 00:00', (int) $now->setTimezone($utc)->format('Y') - 1), $utc);
        $earliest = $this->rows->earliestHour();
        // One day of slack: the archive may start with a few empty hours
        if (null !== $earliest && $earliest <= $start->modify('+1 day')) {
            return 0;
        }

        return $this->rows->upsert(
            $this->client->archive($start, $now->modify(sprintf('-%d days', self::ARCHIVE_LAG_DAYS))),
            WeatherHourRepository::ARCHIVE,
            $now,
        );
    }
}
```

Vorher prüfen, welche Interfaces `EvShareUpdater` für Clock und Dispatcher importiert: `Psr\Clock\ClockInterface` oder `Symfony\Component\Clock\ClockInterface`, PSR- oder Symfony-Dispatcher. Genau dieselben nehmen.

Eine Falle dabei: Im ersten Test ist die Tabelle leer und `earliestHour()` liefert `null`, also läuft der Backfill. Der Forecast schreibt aber **vorher** Zeilen ab dem 15.12. Dann ist `earliest` = 15.12. und liegt nach dem Start, der Backfill läuft also trotzdem. Das ist richtig so.

`src/Controller/Internal/CronController.php`:
- `WeatherUpdater $weather` und `LoggerInterface $logger` in den Konstruktor aufnehmen.
- In `irradiance()`:

```php
        $response = self::response($this->updater->update());
        // Heat pump weather rides along; it records its own ImportRun and must never change this response
        try {
            $this->weather->updateIfDue();
        } catch (\Throwable $exception) {
            $this->logger->error('Weather update failed: {message}', ['message' => $exception->getMessage()]);
        }

        return $response;
```

Den Docblock der Klasse ergänzen: „…, heat pump weather hourly inside the irradiance cron“.

`src/Monitoring/SourceStatus.php`:
- `app.status.weather_warn_minutes` und `app.status.weather_error_minutes` als `int` injizieren.
- In `sources()` nach `irradiance` ergänzen:

```php
            $this->import(
                'weather',
                'Temperatur (Open-Meteo)',
                ImportType::Weather,
                $this->weatherWarnMinutes * 60,
                $this->weatherErrorMinutes * 60,
                false,
            ),
```

Prüfen, ob das Frontend `StatusPage` Schlüssel fest erwartet: `grep -n "evShare\|irradiance" frontend/src/pages/StatusPage.tsx`. Rendert es generisch über `label`, ist nichts zu tun. Sonst den neuen Schlüssel ergänzen und im Fixture `status` eine Zeile `weather` hinzufügen.

- [ ] **Step 4: Run tests to verify they pass**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit`
Expected: Die ganze Suite ist grün. Wichtig, weil alle Cron-Tests jetzt den gemockten Wetterabruf mitlaufen lassen.

- [ ] **Step 5: Mago und Commit**

```bash
vendor/bin/mago fmt && vendor/bin/mago lint && vendor/bin/mago analyze
git add src/Enum/ImportType.php src/Weather/WeatherUpdater.php src/Controller/Internal/CronController.php src/Monitoring/SourceStatus.php config/packages/singoldstrom.yaml tests
git commit --no-verify -m "feat(estimation): fetch temperatures hourly inside the irradiance cron"
```

---

### Task 7: `HeatPumpModel`, `HeatPumpProvider` und `GET /api/heat-pump`

**Files:**
- Modify: `config/packages/singoldstrom.yaml` (`app.heat_pump.*`)
- Create: `src/HeatPump/HeatPumpModel.php`
- Create: `src/HeatPump/HeatPumpProvider.php`
- Create: `src/Controller/Api/HeatPumpController.php`
- Test: `tests/Unit/HeatPump/HeatPumpModelTest.php`, `tests/Unit/HeatPump/HeatPumpProviderTest.php`, `tests/Functional/Api/HeatPumpApiTest.php`

**Interfaces:**
- Consumes: `WeatherHourRepository::temperatures()` (Task 5), `LocalTime::today()`, `LocalTime::dayRange()`
- Produces:
  - `HeatPumpModel::hourlyCop(float $outdoorC, float $flowC): float`
  - `HeatPumpModel::dailyCop(list<float> $temperatures, float $flowC): ?float`
  - `HeatPumpModel::degreeDays(float $meanC): float`
  - `HeatPumpModel::assumptions(): array{carnotEfficiency: float, flowTempFloor: float, flowTempRadiator: float, maxCop: float, indoorTemp: float, heatingLimit: float}`
  - `HeatPumpModel::floorFlow(): float`, `HeatPumpModel::radiatorFlow(): float`
  - `HeatPumpProvider::heatPump(): array{today: ?array, tomorrow: ?array, monthToDate: ?array, assumptions: array}` in der Form aus der Spec
  - `GET /api/heat-pump`

- [ ] **Step 1: Config und failing tests**

`config/packages/singoldstrom.yaml`:

```yaml
    # Wärmepumpen-Wetter (Richtwert): COP nach Carnot mit Gütegrad, gedeckelt; Gradtagzahl G20/15 (VDI 4710/3807)
    app.heat_pump.carnot_efficiency: 0.45
    app.heat_pump.flow_temp_floor: 35.0
    app.heat_pump.flow_temp_radiator: 55.0
    app.heat_pump.max_cop: 7.0
    app.heat_pump.indoor_temp: 20.0
    app.heat_pump.heating_limit: 15.0
```

`tests/Unit/HeatPump/HeatPumpModelTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\HeatPump;

use App\HeatPump\HeatPumpModel;
use PHPUnit\Framework\TestCase;

final class HeatPumpModelTest extends TestCase
{
    private static function model(): HeatPumpModel
    {
        return new HeatPumpModel(0.45, 35.0, 55.0, 7.0, 20.0, 15.0);
    }

    public function testCarnotCopWithEfficiencyAndCap(): void
    {
        static::assertEqualsWithDelta(4.20, self::model()->hourlyCop(2.0, 35.0), 0.01);
        static::assertEqualsWithDelta(2.79, self::model()->hourlyCop(2.0, 55.0), 0.01);
        static::assertSame(7.0, self::model()->hourlyCop(30.0, 35.0));
        static::assertSame(7.0, self::model()->hourlyCop(40.0, 35.0));
    }

    public function testDailyCopIsWeightedByHeatDemand(): void
    {
        // Constant 2 °C: daily COP equals the hourly COP
        static::assertEqualsWithDelta(4.20, self::model()->dailyCop(array_fill(0, 24, 2.0), 35.0) ?? 0.0, 0.01);
        // Cold hours weigh more: below the plain mean of the hourly COPs
        $mixed = [...array_fill(0, 12, -8.0), ...array_fill(0, 12, 12.0)];
        $plainMean = (self::model()->hourlyCop(-8.0, 35.0) + self::model()->hourlyCop(12.0, 35.0)) / 2;
        static::assertLessThan($plainMean, self::model()->dailyCop($mixed, 35.0) ?? 99.0);
    }

    public function testNoHeatDemandGivesNoCop(): void
    {
        static::assertNull(self::model()->dailyCop(array_fill(0, 24, 22.0), 35.0));
    }

    public function testDegreeDaysG2015(): void
    {
        static::assertEqualsWithDelta(18.2, self::model()->degreeDays(1.8), 1e-9);
        static::assertEqualsWithDelta(5.1, self::model()->degreeDays(14.9), 1e-9);
        static::assertSame(0.0, self::model()->degreeDays(15.0));
    }
}
```

`tests/Unit/HeatPump/HeatPumpProviderTest.php`. Der Stub liefert aus einer Map, was im angefragten Zeitraum liegt:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\HeatPump;

use App\Api\LocalTime;
use App\HeatPump\HeatPumpModel;
use App\HeatPump\HeatPumpProvider;
use App\Repository\WeatherHourRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class HeatPumpProviderTest extends TestCase
{
    /**
     * @param array<int, float> $hours
     */
    private static function provider(array $hours, string $now = '2026-12-17 11:00:00 UTC'): HeatPumpProvider
    {
        $repository = self::createStub(WeatherHourRepository::class);
        $repository->method('temperatures')->willReturnCallback(
            static fn(DateTimeImmutable $from, DateTimeImmutable $to): array => array_filter(
                $hours,
                static fn(int $timestamp): bool => $timestamp >= $from->getTimestamp() && $timestamp < $to->getTimestamp(),
                ARRAY_FILTER_USE_KEY,
            ),
        );

        return new HeatPumpProvider(
            $repository,
            new HeatPumpModel(0.45, 35.0, 55.0, 7.0, 20.0, 15.0),
            new LocalTime(new MockClock($now), 'Europe/Berlin'),
        );
    }

    /**
     * @return array<int, float> every hour from $from (UTC) to $to (exclusive) at $celsius
     */
    private static function hours(string $from, string $to, float $celsius): array
    {
        $result = [];
        for ($t = new DateTimeImmutable($from)->getTimestamp(); $t < new DateTimeImmutable($to)->getTimestamp(); $t += 3600) {
            $result[$t] = $celsius;
        }

        return $result;
    }

    public function testTodayTomorrowAndMonthToDate(): void
    {
        $hours = self::hours('2025-11-30 23:00 UTC', '2025-12-31 23:00 UTC', 4.0)
            + self::hours('2026-11-30 23:00 UTC', '2026-12-18 23:00 UTC', 2.0);

        $data = self::provider($hours)->heatPump();

        static::assertSame('2026-12-17', $data['today']['date']);
        static::assertSame(2.0, $data['today']['meanC']);
        static::assertSame(4.2, $data['today']['copFloor']);
        static::assertSame(2.8, $data['today']['copRadiator']);
        static::assertSame(18.0, $data['today']['degreeDays']);
        static::assertSame('2026-12-18', $data['tomorrow']['date']);
        // 1.–16.12.: 16 days × 18 vs. 16 days × 16 last year
        static::assertSame('2026-12-01', $data['monthToDate']['from']);
        static::assertSame('2026-12-16', $data['monthToDate']['to']);
        static::assertSame(288.0, $data['monthToDate']['degreeDays']);
        static::assertSame(256.0, $data['monthToDate']['previousYear']);
        static::assertSame(12.5, $data['monthToDate']['changePercent']);
        static::assertSame(0.45, $data['assumptions']['carnotEfficiency']);
    }

    public function testIncompleteDaysAndMissingPreviousYear(): void
    {
        // Today only 19 hours, tomorrow missing, no data last year
        $hours = self::hours('2026-11-30 23:00 UTC', '2026-12-16 23:00 UTC', 2.0)
            + self::hours('2026-12-16 23:00 UTC', '2026-12-17 18:00 UTC', 2.0);

        $data = self::provider($hours)->heatPump();

        static::assertNull($data['today']);
        static::assertNull($data['tomorrow']);
        static::assertSame(288.0, $data['monthToDate']['degreeDays']);
        static::assertNull($data['monthToDate']['previousYear']);
        static::assertNull($data['monthToDate']['changePercent']);
    }

    public function testDstDayWith23HoursIsComplete(): void
    {
        // 29.03.2026 in Berlin: 23 hours (22:00 UTC on 28.03. until 22:00 UTC on 29.03.)
        $hours = self::hours('2026-03-28 23:00 UTC', '2026-03-29 22:00 UTC', 8.0);

        $data = self::provider($hours, '2026-03-29 10:00:00 UTC')->heatPump();

        static::assertSame('2026-03-29', $data['today']['date']);
        static::assertSame(12.0, $data['today']['degreeDays']);
    }

    public function testWarmDayHasNoCopButZeroDegreeDays(): void
    {
        $hours = self::hours('2026-07-14 22:00 UTC', '2026-07-15 22:00 UTC', 24.0);

        $today = self::provider($hours, '2026-07-15 10:00:00 UTC')->heatPump()['today'];

        static::assertNull($today['copFloor']);
        static::assertNull($today['copRadiator']);
        static::assertSame(0.0, $today['degreeDays']);
    }

    public function testFirstOfTheMonthHasNoMonthToDate(): void
    {
        static::assertNull(self::provider([], '2026-12-01 10:00:00 UTC')->heatPump()['monthToDate']);
    }
}
```

`tests/Functional/Api/HeatPumpApiTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Weather\WeatherUpdater;

final class HeatPumpApiTest extends ApiTestCase
{
    public function testHeatPumpWeatherFromTheStoredHours(): void
    {
        $this->world(withEstimates: false);
        self::mockWeather();
        $updater = static::getContainer()->get(WeatherUpdater::class);
        static::assertInstanceOf(WeatherUpdater::class, $updater);
        $updater->updateIfDue();

        $data = $this->get('/api/heat-pump');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=900, public');
        static::assertSame('2026-12-17', $data['today']['date']);
        static::assertSame(4.2, $data['today']['copFloor']);
        static::assertSame(35.0, $data['assumptions']['flowTempFloor']);
    }

    public function testWithoutWeatherData(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/heat-pump');

        static::assertNull($data['today']);
        static::assertNull($data['tomorrow']);
        static::assertNull($data['monthToDate']);
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit --filter 'HeatPump'`
Expected: FAIL, weil die Klassen fehlen.

- [ ] **Step 3: Implement**

`src/HeatPump/HeatPumpModel.php`:

```php
<?php

declare(strict_types=1);

namespace App\HeatPump;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Rough efficiency of air-to-water heat pumps (Carnot COP × efficiency, capped) and heating degree days G20/15.
 * A guide value, not a measurement; the parameters are shown on /ueber.
 */
final readonly class HeatPumpModel
{
    private const float KELVIN = 273.15;

    public function __construct(
        #[Autowire('%app.heat_pump.carnot_efficiency%')]
        private float $efficiency,
        #[Autowire('%app.heat_pump.flow_temp_floor%')]
        private float $floorFlow,
        #[Autowire('%app.heat_pump.flow_temp_radiator%')]
        private float $radiatorFlow,
        #[Autowire('%app.heat_pump.max_cop%')]
        private float $maxCop,
        #[Autowire('%app.heat_pump.indoor_temp%')]
        private float $indoorTemp,
        #[Autowire('%app.heat_pump.heating_limit%')]
        private float $heatingLimit,
    ) {}

    public function floorFlow(): float
    {
        return $this->floorFlow;
    }

    public function radiatorFlow(): float
    {
        return $this->radiatorFlow;
    }

    public function hourlyCop(float $outdoorC, float $flowC): float
    {
        $flow = $flowC + self::KELVIN;
        $outdoor = $outdoorC + self::KELVIN;
        if ($outdoor >= $flow) {
            return $this->maxCop;
        }

        return min($this->maxCop, ($this->efficiency * $flow) / ($flow - $outdoor));
    }

    /**
     * Heat-demand weighted: ΣQ / Σ(Q / COP) with Q = max(0, indoor − T). Null without heat demand.
     *
     * @param list<float> $temperatures
     */
    public function dailyCop(array $temperatures, float $flowC): ?float
    {
        $heat = 0.0;
        $electricity = 0.0;
        foreach ($temperatures as $celsius) {
            $demand = max(0.0, $this->indoorTemp - $celsius);
            if ($demand <= 0.0) {
                continue;
            }
            $heat += $demand;
            $electricity += $demand / $this->hourlyCop($celsius, $flowC);
        }

        return $heat > 0.0 ? $heat / $electricity : null;
    }

    public function degreeDays(float $meanC): float
    {
        return $meanC < $this->heatingLimit ? $this->indoorTemp - $meanC : 0.0;
    }

    /**
     * @return array{carnotEfficiency: float, flowTempFloor: float, flowTempRadiator: float, maxCop: float, indoorTemp: float, heatingLimit: float}
     */
    public function assumptions(): array
    {
        return [
            'carnotEfficiency' => $this->efficiency,
            'flowTempFloor' => $this->floorFlow,
            'flowTempRadiator' => $this->radiatorFlow,
            'maxCop' => $this->maxCop,
            'indoorTemp' => $this->indoorTemp,
            'heatingLimit' => $this->heatingLimit,
        ];
    }
}
```

`src/HeatPump/HeatPumpProvider.php`:

```php
<?php

declare(strict_types=1);

namespace App\HeatPump;

use App\Api\LocalTime;
use App\Repository\WeatherHourRepository;
use DateTimeImmutable;

/**
 * Heat pump weather for today and tomorrow plus degree days of the month so far, compared with last year.
 * A local day counts only with at least MIN_HOURS hourly values (DST days have 23 or 25).
 */
final readonly class HeatPumpProvider
{
    private const int MIN_HOURS = 20;

    public function __construct(
        private WeatherHourRepository $rows,
        private HeatPumpModel $model,
        private LocalTime $time,
    ) {}

    /**
     * @return array{today: ?array<string, mixed>, tomorrow: ?array<string, mixed>, monthToDate: ?array<string, mixed>, assumptions: array<string, float>}
     */
    public function heatPump(): array
    {
        $today = $this->time->today();
        $monthStart = $today->modify('first day of this month');
        $days = $this->byLocalDay($monthStart, $today->modify('+2 days'));
        $lastYear = $this->byLocalDay($monthStart->modify('-1 year'), $today->modify('-1 year'));

        return [
            'today' => $this->day($today, $days),
            'tomorrow' => $this->day($today->modify('+1 day'), $days),
            'monthToDate' => $this->monthToDate($monthStart, $today, $days, $lastYear),
            'assumptions' => $this->model->assumptions(),
        ];
    }

    /**
     * @param array<string, list<float>> $days
     *
     * @return array{date: string, meanC: float, minC: float, maxC: float, copFloor: ?float, copRadiator: ?float, degreeDays: float}|null
     */
    private function day(DateTimeImmutable $localDay, array $days): ?array
    {
        $temperatures = $days[$localDay->format('Y-m-d')] ?? [];
        if (count($temperatures) < self::MIN_HOURS) {
            return null;
        }
        $mean = array_sum($temperatures) / count($temperatures);
        $floor = $this->model->dailyCop($temperatures, $this->model->floorFlow());
        $radiator = $this->model->dailyCop($temperatures, $this->model->radiatorFlow());

        return [
            'date' => $localDay->format('Y-m-d'),
            'meanC' => round($mean, 1),
            'minC' => round(min($temperatures), 1),
            'maxC' => round(max($temperatures), 1),
            'copFloor' => null === $floor ? null : round($floor, 1),
            'copRadiator' => null === $radiator ? null : round($radiator, 1),
            'degreeDays' => round($this->model->degreeDays($mean), 1),
        ];
    }

    /**
     * From the 1st until yesterday. The comparison needs every counted day complete last year as well.
     *
     * @param array<string, list<float>> $days
     * @param array<string, list<float>> $lastYear
     *
     * @return array{from: string, to: string, degreeDays: float, previousYear: ?float, changePercent: ?float}|null
     */
    private function monthToDate(DateTimeImmutable $monthStart, DateTimeImmutable $today, array $days, array $lastYear): ?array
    {
        $current = 0.0;
        $previous = 0.0;
        $counted = 0;
        $comparable = true;
        $last = null;
        for ($day = $monthStart; $day < $today; $day = $day->modify('+1 day')) {
            $temperatures = $days[$day->format('Y-m-d')] ?? [];
            if (count($temperatures) < self::MIN_HOURS) {
                continue;
            }
            $current += $this->model->degreeDays(array_sum($temperatures) / count($temperatures));
            ++$counted;
            $last = $day;
            $before = $lastYear[$day->modify('-1 year')->format('Y-m-d')] ?? [];
            if (count($before) < self::MIN_HOURS) {
                $comparable = false;
                continue;
            }
            $previous += $this->model->degreeDays(array_sum($before) / count($before));
        }
        if (0 === $counted || null === $last) {
            return null;
        }
        $current = round($current, 1);
        $previous = round($previous, 1);

        return [
            'from' => $monthStart->format('Y-m-d'),
            'to' => $last->format('Y-m-d'),
            'degreeDays' => $current,
            'previousYear' => $comparable ? $previous : null,
            'changePercent' => $comparable && $previous > 0.0 ? round((($current - $previous) / $previous) * 100, 1) : null,
        ];
    }

    /**
     * @return array<string, list<float>> local Y-m-d => hourly temperatures, for local days [from, to)
     */
    private function byLocalDay(DateTimeImmutable $fromLocalDay, DateTimeImmutable $toLocalDay): array
    {
        [$start] = $this->time->dayRange($fromLocalDay);
        [$end] = $this->time->dayRange($toLocalDay);
        $days = [];
        foreach ($this->rows->temperatures($start, $end) as $timestamp => $celsius) {
            $days[new DateTimeImmutable('@' . $timestamp)->setTimezone($this->time->zone)->format('Y-m-d')][] = $celsius;
        }

        return $days;
    }
}
```

Erwartungswerte im Provider-Test nachrechnen:
- Heute 2 °C: Gradtagzahl 20 − 2 = 18.
- 1. bis 16.12.: 16 Tage × 18 = 288.
- Vorjahr 4 °C: 16 × 16 = 256.
- Änderung: (288 − 256) / 256 = 12,5 %.

`src/Controller/Api/HeatPumpController.php`:

```php
<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\HeatPump\HeatPumpProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Heat pump weather („Wärmepumpen-Wetter“): guide values from the hourly temperature.
 */
final readonly class HeatPumpController
{
    public function __construct(
        private HeatPumpProvider $heatPump,
    ) {}

    #[Route('/api/heat-pump', name: 'api_heat_pump', methods: ['GET'])]
    #[Cache(maxage: 900, public: true)]
    public function heatPump(): JsonResponse
    {
        $response = new JsonResponse(null);
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_PRESERVE_ZERO_FRACTION);

        return $response->setData($this->heatPump->heatPump());
    }
}
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit --filter 'HeatPump'`
Expected: PASS.

- [ ] **Step 5: Mago und Commit**

```bash
vendor/bin/mago fmt && vendor/bin/mago lint && vendor/bin/mago analyze
git add config/packages/singoldstrom.yaml src/HeatPump src/Controller/Api/HeatPumpController.php tests/Unit/HeatPump tests/Functional/Api/HeatPumpApiTest.php
git commit --no-verify -m "feat(api): add the heat pump weather"
```

---

### Task 8: Karte „Wärmepumpen-Wetter“, saisonale Position, `/ueber#waermepumpen`, Footer

**Files:**
- Modify: `frontend/src/api/types.ts` (`HeatPump`, `HeatPumpDay`)
- Modify: `frontend/src/test/fixtures.ts` (`heatPump`, `API`-Eintrag)
- Create: `frontend/src/components/dashboard/HeatPumpCard.tsx`, `frontend/src/components/dashboard/HeatPumpCard.test.tsx`
- Modify: `frontend/src/pages/HomePage.tsx`, `frontend/src/pages/HomePage.test.tsx`
- Modify: `frontend/src/pages/AboutPage.tsx`, `frontend/src/pages/AboutPage.test.tsx`
- Modify: `frontend/src/components/layout/Footer.tsx`, `frontend/src/components/layout/Footer.test.tsx`

**Interfaces:**
- Consumes: `GET /api/heat-pump` (Task 7), `berlinMonth()` (Task 4)
- Produces:
  - `export function HeatPumpCard({ data }: { data: HeatPump })`
  - `export function isHeatingSeason(date: Date): boolean`, exportiert aus `HeatPumpCard.tsx`

- [ ] **Step 1: Typen und Fixture**

`frontend/src/api/types.ts`:

```ts
export interface HeatPumpDay {
  date: string;
  meanC: number;
  minC: number;
  maxC: number;
  /** null ohne Heizbedarf */
  copFloor: number | null;
  copRadiator: number | null;
  degreeDays: number;
}

export interface HeatPump {
  today: HeatPumpDay | null;
  tomorrow: HeatPumpDay | null;
  monthToDate: { from: string; to: string; degreeDays: number; previousYear: number | null; changePercent: number | null } | null;
  assumptions: {
    carnotEfficiency: number;
    flowTempFloor: number;
    flowTempRadiator: number;
    maxCop: number;
    indoorTemp: number;
    heatingLimit: number;
  };
}
```

`frontend/src/test/fixtures.ts`:

```ts
export const heatPump: HeatPump = {
  today: { date: '2026-12-17', meanC: 1.8, minC: -2.1, maxC: 5.0, copFloor: 4.2, copRadiator: 2.8, degreeDays: 18.2 },
  tomorrow: { date: '2026-12-18', meanC: 3.0, minC: 0.4, maxC: 6.1, copFloor: 4.4, copRadiator: 2.9, degreeDays: 17.0 },
  monthToDate: { from: '2026-12-01', to: '2026-12-16', degreeDays: 290.4, previousYear: 270.1, changePercent: 7.5 },
  assumptions: { carnotEfficiency: 0.45, flowTempFloor: 35, flowTempRadiator: 55, maxCop: 7, indoorTemp: 20, heatingLimit: 15 },
};
```

`API` um `'/api/heat-pump': heatPump,` ergänzen.

- [ ] **Step 2: Write the failing tests**

`frontend/src/components/dashboard/HeatPumpCard.test.tsx`:

```tsx
import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { heatPump } from '../../test/fixtures';
import { HeatPumpCard, isHeatingSeason } from './HeatPumpCard';

describe('HeatPumpCard', () => {
  it('shows today and tomorrow with both flow temperatures and the month so far', () => {
    render(<HeatPumpCard data={heatPump} />);

    expect(screen.getByRole('heading', { name: 'Wärmepumpen-Wetter' })).toBeInTheDocument();
    const today = screen.getByRole('group', { name: 'Heute' });
    expect(within(today).getByText('1,8 °C')).toBeInTheDocument();
    expect(within(today).getByText('4,2')).toBeInTheDocument();
    expect(within(today).getByText('2,8')).toBeInTheDocument();
    expect(within(screen.getByRole('group', { name: 'Morgen' })).getByText('4,4')).toBeInTheDocument();
    expect(screen.getByText('Dezember bisher: 290 Gradtage, 8 % mehr als im Vorjahr')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Richtwert' })).toHaveAttribute('href', '/ueber#waermepumpen');
  });

  it('says there is hardly any heat demand on warm days', () => {
    const warm = { ...heatPump.today!, copFloor: null, copRadiator: null, degreeDays: 0 };
    render(<HeatPumpCard data={{ ...heatPump, today: warm, tomorrow: null, monthToDate: null }} />);

    expect(within(screen.getByRole('group', { name: 'Heute' })).getByText('kaum Heizbedarf')).toBeInTheDocument();
    expect(screen.queryByRole('group', { name: 'Morgen' })).not.toBeInTheDocument();
    expect(screen.queryByText(/bisher/)).not.toBeInTheDocument();
  });

  it('leaves out the comparison without last year', () => {
    render(<HeatPumpCard data={{ ...heatPump, monthToDate: { ...heatPump.monthToDate!, previousYear: null, changePercent: null } }} />);
    expect(screen.getByText('Dezember bisher: 290 Gradtage')).toBeInTheDocument();
  });

  it('renders nothing without today and tomorrow', () => {
    const { container } = render(<HeatPumpCard data={{ ...heatPump, today: null, tomorrow: null }} />);
    expect(container).toBeEmptyDOMElement();
  });

  it('knows the heating season in Berlin', () => {
    expect(isHeatingSeason(new Date('2026-10-01T10:00:00Z'))).toBe(true);
    expect(isHeatingSeason(new Date('2026-03-31T10:00:00Z'))).toBe(true);
    expect(isHeatingSeason(new Date('2026-04-01T10:00:00Z'))).toBe(false);
    expect(isHeatingSeason(new Date('2026-09-30T21:30:00Z'))).toBe(true);
  });
});
```

Erläuterungen zu den Erwartungen:
- „8 %“: `changePercent` 7,5 wird für die Anzeige auf eine ganze Zahl gerundet. `formatNumber(7.5)` liefert mit `maximumFractionDigits: 0` „8“. Vorher prüfen, wie `formatNumber` rundet. Rundet es anders, die Erwartung anpassen.
- „Dezember“: Der Monat kommt aus `monthToDate.to`.
- Der letzte Fall: 30.09. 21:30 UTC ist in Berlin schon der 1. Oktober.

In `frontend/src/pages/HomePage.test.tsx` einen Test ergänzen, der die saisonale Position prüft:

```tsx
  it('puts the heat pump weather above the best times in winter and at the end in summer', async () => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-17T10:00:00Z'));
    mockApi();
    const { unmount } = render(<App path="/" />);
    const card = await screen.findByRole('heading', { name: 'Wärmepumpen-Wetter' });
    const best = await screen.findByRole('heading', { name: /Beste Zeit/ });
    expect(card.compareDocumentPosition(best) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    unmount();

    vi.setSystemTime(new Date('2026-07-15T10:00:00Z'));
    mockApi();
    render(<App path="/" />);
    const summerCard = await screen.findByRole('heading', { name: 'Wärmepumpen-Wetter' });
    const summerBest = await screen.findByRole('heading', { name: /Beste Zeit/ });
    expect(summerBest.compareDocumentPosition(summerCard) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
  });
```

`vi` aus `vitest` importieren, falls nicht schon geschehen. Die Überschrift der Beste-Zeit-Karte vorher in `BestTimesCard.tsx` nachsehen und die Regex anpassen.

In `frontend/src/pages/AboutPage.test.tsx` ergänzen:

```tsx
    expect(screen.getByRole('heading', { name: 'Wärmepumpen-Wetter' })).toBeInTheDocument();
    expect(await screen.findByText(/Gütegrad von 0,45/)).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Balkonkraftwerke' })).toBeInTheDocument();
```

In `frontend/src/components/layout/Footer.test.tsx` ergänzen:

```tsx
    expect(screen.getByText(/Einstrahlung und Temperatur/)).toBeInTheDocument();
```

- [ ] **Step 3: Run tests to verify they fail**

Run: `NODE_PATH=/tmp/nb/node_modules npx vitest run src/components/dashboard/HeatPumpCard.test.tsx src/pages/HomePage.test.tsx src/pages/AboutPage.test.tsx src/components/layout/Footer.test.tsx`
Expected: FAIL.

- [ ] **Step 4: Implement**

`frontend/src/components/dashboard/HeatPumpCard.tsx`:

```tsx
import type { HeatPump, HeatPumpDay } from '../../api/types';
import { formatNumber } from '../../lib/format';
import { berlinMonth } from '../review/reviewText';

const MONTH = new Intl.DateTimeFormat('de-DE', { month: 'long', timeZone: 'UTC' });

/** Oktober bis März: Wärmepumpen-Wetter steht oben auf der Startseite */
export function isHeatingSeason(date: Date): boolean {
  const month = berlinMonth(date);
  return month >= 10 || month <= 3;
}

/** Richtwerte für Luft-Wasser-Wärmepumpen heute und morgen, dazu die Gradtagzahl des Monats */
export function HeatPumpCard({ data }: { data: HeatPump }) {
  if (data.today === null && data.tomorrow === null) {
    return null;
  }
  const month = data.monthToDate;

  return (
    <section aria-labelledby="heat-pump-heading" className="card">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="heat-pump-heading" className="text-h2 font-semibold">
          Wärmepumpen-Wetter
        </h2>
        <a className="text-sm text-muted underline" href="/ueber#waermepumpen">
          Richtwert
        </a>
      </div>
      <p className="mt-2 text-muted">Wie viel Wärme eine Luft-Wasser-Wärmepumpe aus einer Kilowattstunde Strom macht (COP).</p>
      <div className="mt-4 grid grid-cols-[minmax(0,1fr)] gap-4 sm:grid-cols-2">
        {data.today ? <DayColumn label="Heute" day={data.today} /> : null}
        {data.tomorrow ? <DayColumn label="Morgen" day={data.tomorrow} /> : null}
      </div>
      {month ? (
        <p className="mt-4">
          {MONTH.format(new Date(`${month.to}T00:00:00Z`))} bisher: {formatNumber(month.degreeDays)} Gradtage
          {month.changePercent !== null && month.changePercent !== 0
            ? `, ${formatNumber(Math.abs(month.changePercent))} % ${month.changePercent > 0 ? 'mehr' : 'weniger'} als im Vorjahr`
            : ''}
        </p>
      ) : null}
    </section>
  );
}

function DayColumn({ label, day }: { label: string; day: HeatPumpDay }) {
  return (
    <div role="group" aria-label={label} className="rounded-card border border-line p-4">
      <p className="text-sm text-muted">{label}</p>
      <p className="mt-1 font-display text-2xl font-semibold tabular-nums">{formatNumber(day.meanC, 1)} °C</p>
      <p className="text-sm text-muted">
        {formatNumber(day.minC, 1)} bis {formatNumber(day.maxC, 1)} °C · {formatNumber(day.degreeDays, 1)} Gradtage
      </p>
      {day.copFloor === null || day.copRadiator === null ? (
        <p className="mt-3">kaum Heizbedarf</p>
      ) : (
        <dl className="mt-3 grid grid-cols-2 gap-2">
          <div>
            <dt className="text-sm text-muted">Fußbodenheizung</dt>
            <dd className="font-display text-xl font-semibold tabular-nums">{formatNumber(day.copFloor, 1)}</dd>
          </div>
          <div>
            <dt className="text-sm text-muted">Heizkörper</dt>
            <dd className="font-display text-xl font-semibold tabular-nums">{formatNumber(day.copRadiator, 1)}</dd>
          </div>
        </dl>
      )}
    </div>
  );
}
```

Hinweise zur Karte:
- `formatNumber(1.8, 1)` muss „1,8“ liefern. Vorher in `lib/format.ts` prüfen, ob `digits` minimale **und** maximale Nachkommastellen setzt.
- Mit einer 4 im Fixture braucht „4,2“ beides. Fehlt die Mindestzahl, liefert `formatNumber(4, 1)` „4“. Für diese Werte dann ein lokales `new Intl.NumberFormat('de-DE', { minimumFractionDigits: 1, maximumFractionDigits: 1 })` nutzen.
- Rahmenklassen wie `border-line` an die vorhandenen Utilities anpassen.

In `frontend/src/pages/HomePage.tsx`:
- `HeatPump` importieren, dazu `HeatPumpCard` und `isHeatingSeason`.
- `const heatPump = useApi<HeatPump>('/api/heat-pump', POLL_MS);` ergänzen.
- Vor dem `return` ergänzen:

```tsx
  const heatPumpCard =
    heatPump.status === 'ok' ? (
      <div className="container-page mt-8">
        <HeatPumpCard data={heatPump.data} />
      </div>
    ) : null;
  const winter = isHeatingSeason(new Date());
```

- `{winter ? heatPumpCard : null}` nach `<ReviewTeaser />` setzen, also vor `#beste-zeit`.
- `{winter ? null : heatPumpCard}` ganz am Ende nach dem Abschnitt der städtischen Anlagen setzen.

In `frontend/src/pages/AboutPage.tsx`:
- `const heatPump = useApi<HeatPump>('/api/heat-pump');` ergänzen.
- Nach `#rueckblick` ergänzen:

```tsx
      <h2 id="waermepumpen">Wärmepumpen-Wetter</h2>
      <p>
        Der COP sagt, wie viele Kilowattstunden Wärme eine Wärmepumpe aus einer Kilowattstunde Strom macht. Wir schätzen ihn für jede
        Stunde mit der Carnot-Formel: COP = Gütegrad × T_Vorlauf / (T_Vorlauf − T_Außen), Temperaturen in Kelvin
        {heatPump.status === 'ok' ? (
          <>
            , mit einem Gütegrad von {formatNumber(heatPump.data.assumptions.carnotEfficiency, 2)}, gedeckelt bei{' '}
            {formatNumber(heatPump.data.assumptions.maxCop)}. Für Fußbodenheizung nehmen wir {formatNumber(heatPump.data.assumptions.flowTempFloor)} °C
            Vorlauf an, für Heizkörper {formatNumber(heatPump.data.assumptions.flowTempRadiator)} °C
          </>
        ) : null}
        . Den Tageswert gewichten wir nach Heizbedarf: Kalte Stunden zählen mehr als milde.
      </p>
      <p>
        Das ist ein Richtwert für Luft-Wasser-Wärmepumpen. Echte Geräte liegen je nach Modell, Abtauung und Einstellung darüber oder
        darunter. Die Temperatur stammt von Open-Meteo.
      </p>
      <p>
        Gradtage zeigen, wie viel geheizt werden muss. Wir nutzen die Gradtagzahl G20/15 nach VDI 4710: An Tagen mit einem
        Tagesmittel unter 15 °C zählt die Differenz zu 20 °C Raumtemperatur. Verglichen wird der Monat bis gestern mit denselben
        Tagen im Vorjahr.
      </p>

      <h2>Balkonkraftwerke</h2>
      <p>
        Balkonkraftwerke (Steckersolargeräte) müssen im Marktstammdatenregister angemeldet werden. Viele sind es nicht, deshalb liegt
        die tatsächliche Zahl höher als die gezählte. Die Leistung eines Jahres zeigen wir erst ab drei Geräten, damit sich keine
        einzelnen Geräte herauslesen lassen.
      </p>
```

`AboutPage.test.tsx` erwartet den „Gütegrad von 0,45“. `formatNumber(0.45, 2)` muss dafür „0,45“ liefern, siehe den Hinweis zu `formatNumber` oben.

`frontend/src/components/layout/Footer.tsx`: In der Open-Meteo-Zeile „Einstrahlung:“ durch „Einstrahlung und Temperatur:“ ersetzen.

- [ ] **Step 5: Run tests, coverage and typecheck**

Run in `/tmp/sfe`: `NODE_PATH=/tmp/nb/node_modules npx vitest run --coverage` und `tsc --noEmit`
Expected: alles grün, Coverage ≥ 80 % in allen vier Metriken.

- [ ] **Step 6: Commit**

```bash
git add frontend/src
git commit --no-verify -m "feat(ui): add the heat pump weather card"
```

---

### Task 9: PLAN.md, Gesamtcheck, Abschluss

**Files:**
- Modify: `docs/PLAN.md`

- [ ] **Step 1: PLAN.md aktualisieren**

In Phase 9:
- Den Punkt „**Wärmepumpen-Wetter:**“ von `- [ ]` auf `- [x]` setzen und anhängen: „(umgesetzt am 19.12.2026, Entwurf: `docs/superpowers/specs/2026-12-19-review-balcony-heat-pump-design.md`)“.
- Darunter zwei neue, abgehakte Punkte ergänzen:

```markdown
- [x] **Jahresrückblick:** `/rueckblick` mit Jahressumme, Monaten, Zubau, CO₂ und E-Auto-Anteil, aus den Referenzjahr-Dateien (umgesetzt am 19.12.2026, gleicher Entwurf)
- [x] **Balkonkraftwerke:** eigene Karte auf der Startseite mit Anzahl, Leistung und Zubau je Jahr (umgesetzt am 19.12.2026, gleicher Entwurf)
- [ ] Schritte des Betreibers:
  - Anfang Januar 2027 `app:scenario:build-reference --year=2026` ausführen und `config/scenario/reference-2026.json` einchecken
  - Nach dem Deploy auf `/status` prüfen, dass „Temperatur (Open-Meteo)“ grün ist (der erste Lauf holt das Archiv ab 1.1.2025)
```

Unter „9. Ideen für später“ die Zeilen „Wochen- und Jahresrückblick …“ und „**Balkonkraftwerke:** …“ entfernen.

- [ ] **Step 2: Gesamtcheck**

Run:
- `vendor/bin/mago lint && vendor/bin/mago fmt --dry-run && vendor/bin/mago analyze`
- `DATABASE_URL="sqlite:////tmp/singold_test.db" XDEBUG_MODE=coverage php bin/phpunit --coverage-text`. Coverage-Treiber wie in `make coverage` nutzen, Gate ≥ 80 %.
- In `/tmp/sfe`: `NODE_PATH=/tmp/nb/node_modules npx vitest run --coverage`, `tsc --noEmit`, `npx vite build --outDir /tmp/sfe-build`

Expected: alles grün.

Nicht prüfbar in der Sandbox: `make migrations-check` (MariaDB, `doctrine:schema:validate`) und die Git-Hooks. Beides kommt ausdrücklich in den Bericht.

- [ ] **Step 3: Commit**

```bash
git add docs/PLAN.md
git commit --no-verify -m "docs: tick off year review, balcony units and heat pump weather"
```

- [ ] **Step 4: Sandbox aufräumen**

Prüfen, dass keine Hilfsdateien im Projekt liegen. `/tmp/make-review-fixtures.php` liegt außerhalb. `git status` muss sauber sein.
