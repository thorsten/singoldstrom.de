# „Beste Zeit für Strom“ Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Show residents one recommended 3-hour window per day (today, tomorrow) for using electricity, based on the grid's renewable share, the day-ahead price and Schwabmünchen's own PV forecast.

**Architecture:** Energy-Charts data (price, renewable share) is fetched inside the existing 15-minute irradiance cron when due and stored in a new `grid_signal` table. A pure `BestTimeCalculator` scores local hours and picks the window; `BestTimesProvider` serves `GET /api/best-times`. The React home page shows a new card with text and an hour strip.

**Tech Stack:** Symfony 8 / PHP 8.5, Doctrine (MariaDB, SQLite in sandbox tests), PHPUnit 13, React 19 + TypeScript strict + Tailwind 4, Vitest.

**Spec:** `docs/superpowers/specs/2026-12-18-best-times-design.md`

## Global Constraints

- UI and docs in German; code, identifiers, commits in English.
- Commits: Conventional Commits, scopes from `CLAUDE.md` (`api`, `import`, `estimation`, `frontend`, `ui`, …), imperative, lower case, no full stop, no `Co-Authored-By`.
- Before each commit: `vendor/bin/mago lint`, `vendor/bin/mago format`, `vendor/bin/mago analyze` without new warnings; frontend `npx tsc --noEmit`, no `any`.
- Coverage ≥ 80 % backend and frontend.
- External HTTP calls are always mocked in tests.
- All timestamps are stored in UTC in zone-less `DATETIME` columns. `LocalTime::now()` returns Europe/Berlin and must be converted with `->setTimezone(new DateTimeZone('UTC'))` before it is stored.
- Sandbox test command (no Docker): `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit …`. Never create `.env*.local` files.
- Energy-Charts: only the API, never the website's chart JSON. Price licence must contain `CC BY 4.0`.
- Weights 0.5 / 0.3 / 0.2 (renewable / price / PV), window 3 hours, publish hour 13, refresh 3 hours, stale hour 15, retention 7 days.
- Colours: `sun` is not used for the hour strip; light green never as text on light background.

## Review Focus

1. **Local time stored as UTC:** `GridSignalUpdater` gets `now` from `LocalTime` (Europe/Berlin). Stored `fetchedAt` must be the UTC wall time. Pinned in Task 4, test `testStoresFetchTimeInUtc`.
2. **Window ending at midnight:** a window 21–24 Uhr must read `"to": "24:00"`, not `"00:00"`. Pinned in Task 5, test `testWindowEndingAtMidnightReads2400`.
3. **Daylight-saving days:** 29.03.2026 has 23 local hours, 25.10.2026 has 25. Pinned in Task 2, test `testHourStartsFollowDaylightSaving`.
4. **Independence of both sources:** an Open-Meteo failure must not stop the grid fetch, and an Energy-Charts failure must not fail the irradiance run. Pinned in Task 4, tests `testGridFailureDoesNotFailTheRun` and `testGridSignalsAreFetchedEvenIfOpenMeteoFails`.
5. **Today without any grid data:** the API returns today's hours with `score: null` and no window; the UI shows the hatched strip and „Für heute keine Empfehlung mehr“. Pinned in Task 5 (`testTodayWithoutSignalsHasHoursButNoWindow`) and Task 7 (`shows hatched cells without data`).

---

## File Structure

| File | Responsibility |
|------|----------------|
| `config/packages/singoldstrom.yaml` | new `app.best_times.*` parameters |
| `src/Entity/GridSignal.php` | one 15-minute grid signal (price, renewable share) |
| `src/Repository/GridSignalRepository.php` | range queries, latest fetch time, price presence, cleanup |
| `src/Migrations/Version20261218100000.php` | `grid_signal` table |
| `src/Grid/BestTimeCalculator.php` | pure scoring and window search |
| `src/Grid/EnergyChartsClient.php` | HTTP client for price and renewable share |
| `src/Grid/GridSignalUpdater.php` | decides when to fetch, upserts, cleans up |
| `src/Grid/BestTimesProvider.php` | builds the `/api/best-times` response |
| `src/Estimation/IrradianceUpdater.php` | calls the grid updater in every run |
| `src/Controller/Api/DashboardController.php` | new route |
| `src/Api/MetaProvider.php` | assumptions and source for `/ueber` |
| `src/Monitoring/DataHealth.php` | missing prices for tomorrow |
| `frontend/src/api/types.ts` | `BestTimes` types, `Meta.assumptions.bestTimes` |
| `frontend/src/components/dashboard/BestTimesCard.tsx` | card with text, hour strip, details table |
| `frontend/src/styles/app.css` | `score-1…5` tokens, hatched `score-none` |
| `frontend/src/pages/HomePage.tsx`, `AboutPage.tsx`, `components/layout/Footer.tsx` | integration |
| `docs/DESIGN.md`, `docs/PLAN.md` | page layout 4b, tokens, checkbox |

---

### Task 1: Grid signal storage

**Files:**
- Modify: `config/packages/singoldstrom.yaml`
- Create: `src/Entity/GridSignal.php`
- Create: `src/Repository/GridSignalRepository.php`
- Create: `src/Migrations/Version20261218100000.php`
- Test: `tests/Functional/Grid/GridSignalRepositoryTest.php`

**Interfaces:**
- Produces:
  - `new GridSignal(DateTimeImmutable $timestamp, DateTimeImmutable $fetchedAt)`; properties `timestamp`, `?float priceEurMwh`, `?float renewableShare`, `fetchedAt`; methods `recordPrice(float $price, DateTimeImmutable $at): void`, `recordRenewableShare(float $share, DateTimeImmutable $at): void`
  - `GridSignalRepository::findBetween(DateTimeImmutable $from, DateTimeImmutable $to): list<GridSignal>` (from inclusive, to exclusive, ordered)
  - `GridSignalRepository::findIndexedBetween(DateTimeImmutable $from, DateTimeImmutable $to): array<int, GridSignal>` (unix timestamp keys)
  - `GridSignalRepository::findLatestFetchedAt(): ?DateTimeImmutable` (UTC)
  - `GridSignalRepository::hasPriceBetween(DateTimeImmutable $from, DateTimeImmutable $to): bool`
  - `GridSignalRepository::deleteBefore(DateTimeImmutable $before): int`
  - Parameters `app.best_times.*` (see Step 1)

- [ ] **Step 1: Add the configuration**

Append to `config/packages/singoldstrom.yaml` after the `app.estimation.*` block:

```yaml
    # „Beste Zeit für Strom“: Gewichte des Gesamtwerts (Erneuerbaren-Anteil im Netz, Börsenpreis, lokale PV)
    app.best_times.weight_renewable: 0.5
    app.best_times.weight_price: 0.3
    app.best_times.weight_pv: 0.2
    # Länge des empfohlenen Zeitfensters in Stunden
    app.best_times.window_hours: 3
    # Day-Ahead-Preise erscheinen gegen 13 Uhr; ab dann wird auf die Werte für morgen gewartet
    app.best_times.publish_hour: 13
    # Erneuerbaren-Prognose auffrischen, wenn der letzte Abruf älter ist (Stunden)
    app.best_times.refresh_hours: 3
    # Ab dieser Stunde meldet das Monitoring fehlende Preise für morgen
    app.best_times.stale_hour: 15
    # Signale älter als so viele Tage werden gelöscht
    app.best_times.retention_days: 7
```

- [ ] **Step 2: Write the failing repository test**

`tests/Functional/Grid/GridSignalRepositoryTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Functional\Grid;

use App\Entity\GridSignal;
use App\Repository\GridSignalRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class GridSignalRepositoryTest extends KernelTestCase
{
    private static function repository(): GridSignalRepository
    {
        $repository = static::getContainer()->get(GridSignalRepository::class);
        static::assertInstanceOf(GridSignalRepository::class, $repository);

        return $repository;
    }

    private static function store(string $timestamp, ?float $price, ?float $share, string $fetchedAt): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);
        $signal = new GridSignal(new DateTimeImmutable($timestamp), new DateTimeImmutable($fetchedAt));
        if (null !== $price) {
            $signal->recordPrice($price, new DateTimeImmutable($fetchedAt));
        }
        if (null !== $share) {
            $signal->recordRenewableShare($share, new DateTimeImmutable($fetchedAt));
        }
        $em->persist($signal);
        $em->flush();
    }

    public function testRangeQueriesAndLatestFetch(): void
    {
        static::bootKernel();
        self::store('2026-12-17 10:00 UTC', 80.0, 55.0, '2026-12-17 09:00 UTC');
        self::store('2026-12-17 10:15 UTC', null, 56.0, '2026-12-17 09:30 UTC');
        self::store('2026-12-18 10:00 UTC', null, 60.0, '2026-12-17 09:30 UTC');

        $from = new DateTimeImmutable('2026-12-17 00:00 UTC');
        $to = new DateTimeImmutable('2026-12-18 00:00 UTC');
        static::assertCount(2, self::repository()->findBetween($from, $to));
        static::assertSame(
            [new DateTimeImmutable('2026-12-17 10:00 UTC')->getTimestamp(), new DateTimeImmutable('2026-12-17 10:15 UTC')->getTimestamp()],
            array_keys(self::repository()->findIndexedBetween($from, $to)),
        );
        static::assertEquals(new DateTimeImmutable('2026-12-17 09:30 UTC'), self::repository()->findLatestFetchedAt());

        static::assertTrue(self::repository()->hasPriceBetween($from, $to));
        static::assertFalse(self::repository()->hasPriceBetween($to, $to->modify('+1 day')));
    }

    public function testEmptyTableAndCleanup(): void
    {
        static::bootKernel();
        static::assertNull(self::repository()->findLatestFetchedAt());

        self::store('2026-12-01 10:00 UTC', 80.0, 55.0, '2026-12-01 09:00 UTC');
        self::store('2026-12-17 10:00 UTC', 80.0, 55.0, '2026-12-17 09:00 UTC');

        static::assertSame(1, self::repository()->deleteBefore(new DateTimeImmutable('2026-12-10 00:00 UTC')));
        static::assertCount(1, self::repository()->findBetween(
            new DateTimeImmutable('2026-11-01 00:00 UTC'),
            new DateTimeImmutable('2027-01-01 00:00 UTC'),
        ));
    }
}
```

- [ ] **Step 3: Run it and see it fail**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit tests/Functional/Grid/GridSignalRepositoryTest.php --no-coverage`
Expected: error `Class "App\Entity\GridSignal" not found`.

- [ ] **Step 4: Create the entity**

`src/Entity/GridSignal.php`:

```php
<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\GridSignalRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Grid signals of one 15-minute step (UTC) from Energy-Charts: day-ahead price and renewable share of the load.
 */
#[ORM\Entity(repositoryClass: GridSignalRepository::class)]
#[ORM\Table(name: 'grid_signal')]
#[ORM\UniqueConstraint(name: 'uniq_grid_signal_timestamp', columns: ['timestamp'])]
class GridSignal
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    public private(set) ?float $priceEurMwh = null;

    /** Percent, 0–100 */
    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    public private(set) ?float $renewableShare = null;

    public function __construct(
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public private(set) DateTimeImmutable $timestamp,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public private(set) DateTimeImmutable $fetchedAt,
    ) {}

    public function recordPrice(float $price, DateTimeImmutable $at): void
    {
        $this->priceEurMwh = $price;
        $this->fetchedAt = $at;
    }

    public function recordRenewableShare(float $share, DateTimeImmutable $at): void
    {
        $this->renewableShare = $share;
        $this->fetchedAt = $at;
    }
}
```

- [ ] **Step 5: Create the repository**

`src/Repository/GridSignalRepository.php`:

```php
<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\GridSignal;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GridSignal>
 */
class GridSignalRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GridSignal::class);
    }

    /**
     * @return list<GridSignal> ordered by time, from inclusive, to exclusive
     */
    public function findBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<GridSignal> */
        return $this
            ->createQueryBuilder('s')
            ->where('s.timestamp >= :from AND s.timestamp < :to')
            ->setParameter('from', self::utc($from), Types::DATETIME_IMMUTABLE)
            ->setParameter('to', self::utc($to), Types::DATETIME_IMMUTABLE)
            ->orderBy('s.timestamp', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<int, GridSignal> indexed by unix timestamp
     */
    public function findIndexedBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $indexed = [];
        foreach ($this->findBetween($from, $to) as $signal) {
            $indexed[$signal->timestamp->getTimestamp()] = $signal;
        }

        return $indexed;
    }

    public function findLatestFetchedAt(): ?DateTimeImmutable
    {
        /** @var GridSignal|null $latest */
        $latest = $this
            ->createQueryBuilder('s')
            ->orderBy('s.fetchedAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $latest?->fetchedAt;
    }

    public function hasPriceBetween(DateTimeImmutable $from, DateTimeImmutable $to): bool
    {
        $count = $this
            ->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->where('s.timestamp >= :from AND s.timestamp < :to AND s.priceEurMwh IS NOT NULL')
            ->setParameter('from', self::utc($from), Types::DATETIME_IMMUTABLE)
            ->setParameter('to', self::utc($to), Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $count > 0;
    }

    public function deleteBefore(DateTimeImmutable $before): int
    {
        $deleted = $this
            ->createQueryBuilder('s')
            ->delete()
            ->where('s.timestamp < :before')
            ->setParameter('before', self::utc($before), Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->execute();

        return is_int($deleted) ? $deleted : 0;
    }

    /**
     * DATETIME columns have no zone: parameters must be in UTC like the stored values.
     */
    private static function utc(DateTimeImmutable $time): DateTimeImmutable
    {
        return $time->setTimezone(new DateTimeZone('UTC'));
    }
}
```

- [ ] **Step 6: Create the migration**

`src/Migrations/Version20261218100000.php`, same style as `Version20261217300000.php`:

```php
<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Grid signals from Energy-Charts';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');

        $this->addSql('CREATE TABLE grid_signal (id INT AUTO_INCREMENT NOT NULL, price_eur_mwh DOUBLE PRECISION DEFAULT NULL, renewable_share DOUBLE PRECISION DEFAULT NULL, timestamp DATETIME NOT NULL, fetched_at DATETIME NOT NULL, UNIQUE INDEX uniq_grid_signal_timestamp (timestamp), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE grid_signal');
    }
}
```

The CI runs `doctrine:migrations:migrate` and `doctrine:schema:validate` against MariaDB. If the user has Docker running, `make` targets can check this locally; in the sandbox only the SQLite schema from the mapping is tested.

- [ ] **Step 7: Run the test and see it pass**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit tests/Functional/Grid/GridSignalRepositoryTest.php --no-coverage`
Expected: `OK (2 tests, …)`.

- [ ] **Step 8: Lint and commit**

```bash
vendor/bin/mago format src tests && vendor/bin/mago lint && vendor/bin/mago analyze
git add config/packages/singoldstrom.yaml src/Entity/GridSignal.php src/Repository/GridSignalRepository.php src/Migrations/Version20261218100000.php tests/Functional/Grid/GridSignalRepositoryTest.php
git commit -m "feat(import): store grid signals from energy-charts"
```

---

### Task 2: Best time calculator

**Files:**
- Create: `src/Grid/BestTimeCalculator.php`
- Test: `tests/Unit/Grid/BestTimeCalculatorTest.php`

**Interfaces:**
- Consumes: parameters `app.best_times.weight_*`, `app.best_times.window_hours` (Task 1)
- Produces:
  - `BestTimeCalculator::hourStarts(DateTimeImmutable $localDay): list<DateTimeImmutable>` (static; zone of `$localDay`)
  - `BestTimeCalculator::average(array<int, float|null> $values, DateTimeImmutable $hourStart): ?float` (static)
  - `BestTimeCalculator::day(list<array{start: DateTimeImmutable, price: ?float, renewable: ?float, pvKw: float}> $hours, float $pvPeak, ?DateTimeImmutable $notBefore = null): array{hours: list<array{start: DateTimeImmutable, price: ?float, renewable: ?float, pvKw: float, score: ?float}>, window: ?array{from: DateTimeImmutable, to: DateTimeImmutable}}`

- [ ] **Step 1: Write the failing tests**

`tests/Unit/Grid/BestTimeCalculatorTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grid;

use App\Grid\BestTimeCalculator;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class BestTimeCalculatorTest extends TestCase
{
    private static function calculator(): BestTimeCalculator
    {
        return new BestTimeCalculator(0.5, 0.3, 0.2, 3);
    }

    /**
     * @param list<array{?float, ?float, float}> $values price, renewable, pvKw per hour from 00:00 local
     *
     * @return list<array{start: DateTimeImmutable, price: ?float, renewable: ?float, pvKw: float}>
     */
    private static function hours(array $values, string $day = '2026-12-18'): array
    {
        $start = new DateTimeImmutable($day . ' 00:00', new DateTimeZone('Europe/Berlin'));
        $hours = [];
        foreach ($values as $index => [$price, $renewable, $pvKw]) {
            $hours[] = ['start' => $start->modify("+{$index} hours"), 'price' => $price, 'renewable' => $renewable, 'pvKw' => $pvKw];
        }

        return $hours;
    }

    public function testScoreCombinesTheWeightedParts(): void
    {
        $result = self::calculator()->day(self::hours([
            [50.0, 100.0, 10.0], // cheapest, fully renewable, PV peak → 1.0
            [150.0, 0.0, 0.0], // most expensive, nothing renewable, no PV → 0.0
            [100.0, 50.0, 5.0], // 0.5·0.5 + 0.3·0.5 + 0.2·0.5 = 0.5
        ]), 10.0);

        static::assertEqualsWithDelta(1.0, $result['hours'][0]['score'], 1e-9);
        static::assertEqualsWithDelta(0.0, $result['hours'][1]['score'], 1e-9);
        static::assertEqualsWithDelta(0.5, $result['hours'][2]['score'], 1e-9);
    }

    public function testNegativePricesAreTheBestPrices(): void
    {
        $result = self::calculator()->day(self::hours([[-20.0, 0.0, 0.0], [80.0, 0.0, 0.0]]), 0.0);

        static::assertEqualsWithDelta(0.3, $result['hours'][0]['score'], 1e-9);
        static::assertEqualsWithDelta(0.0, $result['hours'][1]['score'], 1e-9);
    }

    public function testEqualPricesAndNoPvUseNeutralValues(): void
    {
        $result = self::calculator()->day(self::hours([[80.0, 40.0, 0.0], [80.0, 40.0, 0.0]]), 0.0);

        // 0.5·0.4 + 0.3·0.5 + 0.2·0 = 0.35
        static::assertEqualsWithDelta(0.35, $result['hours'][0]['score'], 1e-9);
    }

    public function testWindowIsTheBestThreeConsecutiveHoursAndTheEarlierOnTies(): void
    {
        $values = array_fill(0, 24, [100.0, 20.0, 0.0]);
        $values[11] = $values[12] = $values[13] = [100.0, 90.0, 0.0];
        $values[18] = $values[19] = $values[20] = [100.0, 90.0, 0.0];

        $window = self::calculator()->day(self::hours($values), 0.0)['window'];

        static::assertNotNull($window);
        static::assertSame('2026-12-18 11:00', $window['from']->format('Y-m-d H:i'));
        static::assertSame('2026-12-18 14:00', $window['to']->format('Y-m-d H:i'));
    }

    public function testWindowOnlyStartsInTheFuture(): void
    {
        $values = array_fill(0, 24, [100.0, 20.0, 0.0]);
        $values[11] = $values[12] = $values[13] = [100.0, 90.0, 0.0];
        $values[18] = $values[19] = $values[20] = [100.0, 80.0, 0.0];
        $notBefore = new DateTimeImmutable('2026-12-18 11:20', new DateTimeZone('Europe/Berlin'));

        $window = self::calculator()->day(self::hours($values), 0.0, $notBefore)['window'];

        static::assertNotNull($window);
        static::assertSame('12:00', $window['from']->format('H:i'));

        $late = new DateTimeImmutable('2026-12-18 21:10', new DateTimeZone('Europe/Berlin'));
        static::assertNull(self::calculator()->day(self::hours($values), 0.0, $late)['window']);
    }

    public function testHoursWithMissingValuesHaveNoScoreAndBreakWindows(): void
    {
        $values = array_fill(0, 6, [100.0, 50.0, 0.0]);
        $values[1] = [null, 50.0, 0.0];
        $values[4] = [100.0, null, 0.0];

        $result = self::calculator()->day(self::hours($values), 0.0);

        static::assertNull($result['hours'][1]['score']);
        static::assertNull($result['hours'][4]['score']);
        static::assertNull($result['window']);
    }

    public function testHourStartsFollowDaylightSaving(): void
    {
        $zone = new DateTimeZone('Europe/Berlin');

        static::assertCount(24, BestTimeCalculator::hourStarts(new DateTimeImmutable('2026-12-18', $zone)));
        static::assertCount(23, BestTimeCalculator::hourStarts(new DateTimeImmutable('2026-03-29', $zone)));
        $autumn = BestTimeCalculator::hourStarts(new DateTimeImmutable('2026-10-25', $zone));
        static::assertCount(25, $autumn);
        static::assertSame('02:00', $autumn[2]->format('H:i'));
        static::assertSame('02:00', $autumn[3]->format('H:i'));
    }

    public function testAverageOfTheQuarterHoursInAnHour(): void
    {
        $hour = new DateTimeImmutable('2026-12-18 10:00 UTC');
        $ts = $hour->getTimestamp();

        static::assertEqualsWithDelta(
            20.0,
            BestTimeCalculator::average([$ts => 10.0, $ts + 900 => 30.0, $ts + 1800 => null, $ts + 3600 => 99.0], $hour),
            1e-9,
        );
        static::assertNull(BestTimeCalculator::average([$ts + 3600 => 5.0], $hour));
    }
}
```

- [ ] **Step 2: Run them and see them fail**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit tests/Unit/Grid/BestTimeCalculatorTest.php --no-coverage`
Expected: error `Class "App\Grid\BestTimeCalculator" not found`.

- [ ] **Step 3: Implement the calculator**

`src/Grid/BestTimeCalculator.php`:

```php
<?php

declare(strict_types=1);

namespace App\Grid;

use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Scores local hours for „Beste Zeit für Strom“ and picks the best window. Pure logic, no I/O.
 * Score = weighted renewable share (absolute), price (relative within the day) and local PV (relative to the
 * two-day peak); hours without price or renewable share have no score.
 */
final readonly class BestTimeCalculator
{
    public function __construct(
        #[Autowire('%app.best_times.weight_renewable%')]
        private float $weightRenewable,
        #[Autowire('%app.best_times.weight_price%')]
        private float $weightPrice,
        #[Autowire('%app.best_times.weight_pv%')]
        private float $weightPv,
        #[Autowire('%app.best_times.window_hours%')]
        private int $windowHours,
    ) {}

    /**
     * Starts of the local hours of a day: 24, or 23/25 on daylight-saving days.
     *
     * @return list<DateTimeImmutable>
     */
    public static function hourStarts(DateTimeImmutable $localDay): array
    {
        $start = $localDay->setTime(0, 0);
        $end = $start->modify('+1 day')->getTimestamp();
        $hours = [];
        for ($timestamp = $start->getTimestamp(); $timestamp < $end; $timestamp += 3600) {
            $hours[] = $start->setTimestamp($timestamp);
        }

        return $hours;
    }

    /**
     * Mean of the values in [hourStart, hourStart + 1 h), null if there is none.
     *
     * @param array<int, float|null> $values unix timestamp => value
     */
    public static function average(array $values, DateTimeImmutable $hourStart): ?float
    {
        $from = $hourStart->getTimestamp();
        $sum = 0.0;
        $count = 0;
        foreach ($values as $timestamp => $value) {
            if (null !== $value && $timestamp >= $from && $timestamp < ($from + 3600)) {
                $sum += $value;
                $count++;
            }
        }

        return 0 === $count ? null : $sum / $count;
    }

    /**
     * @param list<array{start: DateTimeImmutable, price: ?float, renewable: ?float, pvKw: float}> $hours one local day
     * @param ?DateTimeImmutable $notBefore windows must not start before this time (today: now)
     *
     * @return array{
     *     hours: list<array{start: DateTimeImmutable, price: ?float, renewable: ?float, pvKw: float, score: ?float}>,
     *     window: ?array{from: DateTimeImmutable, to: DateTimeImmutable},
     * }
     */
    public function day(array $hours, float $pvPeak, ?DateTimeImmutable $notBefore = null): array
    {
        $prices = array_values(array_filter(
            array_map(static fn(array $hour): ?float => $hour['price'], $hours),
            static fn(?float $price): bool => null !== $price,
        ));
        $min = [] === $prices ? 0.0 : min($prices);
        $max = [] === $prices ? 0.0 : max($prices);

        $scored = [];
        foreach ($hours as $hour) {
            $scored[] = [...$hour, 'score' => $this->score($hour, $min, $max, $pvPeak)];
        }

        return ['hours' => $scored, 'window' => $this->window($scored, $notBefore)];
    }

    /**
     * @param array{start: DateTimeImmutable, price: ?float, renewable: ?float, pvKw: float} $hour
     */
    private function score(array $hour, float $min, float $max, float $pvPeak): ?float
    {
        if (null === $hour['price'] || null === $hour['renewable']) {
            return null;
        }
        $price = $max > $min ? ($max - $hour['price']) / ($max - $min) : 0.5;
        $renewable = max(0.0, min(1.0, $hour['renewable'] / 100));
        $pv = $pvPeak > 0 ? max(0.0, min(1.0, $hour['pvKw'] / $pvPeak)) : 0.0;

        return ($this->weightRenewable * $renewable) + ($this->weightPrice * $price) + ($this->weightPv * $pv);
    }

    /**
     * Best consecutive run of windowHours scored hours; the earlier one wins on ties.
     *
     * @param list<array{start: DateTimeImmutable, price: ?float, renewable: ?float, pvKw: float, score: ?float}> $hours
     *
     * @return ?array{from: DateTimeImmutable, to: DateTimeImmutable}
     */
    private function window(array $hours, ?DateTimeImmutable $notBefore): ?array
    {
        $best = null;
        $bestMean = -INF;
        $last = count($hours) - $this->windowHours;
        for ($index = 0; $index <= $last; $index++) {
            $slice = array_slice($hours, $index, $this->windowHours);
            if (null !== $notBefore && $slice[0]['start'] < $notBefore) {
                continue;
            }
            $scores = array_map(static fn(array $hour): ?float => $hour['score'], $slice);
            if (in_array(null, $scores, true)) {
                continue;
            }
            $mean = array_sum($scores) / $this->windowHours;
            if ($mean > ($bestMean + 1e-9)) {
                $bestMean = $mean;
                $best = $index;
            }
        }

        if (null === $best) {
            return null;
        }

        return [
            'from' => $hours[$best]['start'],
            'to' => $hours[$best + $this->windowHours - 1]['start']->modify('+1 hour'),
        ];
    }
}
```

- [ ] **Step 4: Run the tests and see them pass**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit tests/Unit/Grid/BestTimeCalculatorTest.php --no-coverage`
Expected: `OK (8 tests, …)`.

- [ ] **Step 5: Lint and commit**

```bash
vendor/bin/mago format src tests && vendor/bin/mago lint && vendor/bin/mago analyze
git add src/Grid/BestTimeCalculator.php tests/Unit/Grid/BestTimeCalculatorTest.php
git commit -m "feat(estimation): score hours and pick the best time for electricity"
```

---

### Task 3: Energy-Charts client

**Files:**
- Create: `tests/Fixtures/energy-charts/price.json`, `tests/Fixtures/energy-charts/ren_share_forecast.json` (real responses, from the user)
- Create: `src/Grid/EnergyChartsClient.php`
- Test: `tests/Unit/Grid/EnergyChartsClientTest.php`

**Interfaces:**
- Produces:
  - `EnergyChartsClient::prices(DateTimeImmutable $fromDay, DateTimeImmutable $toDay): array<int, float>` (unix timestamp → €/MWh; days inclusive)
  - `EnergyChartsClient::renewableShares(): array<int, float>` (unix timestamp → percent)
  - Constants `BASE_URL`, `PRICE_PATH`, `SHARE_PATH`, `LICENSE_KEY`, `TIME_KEY`, `PRICE_KEY`, `SHARE_KEY`
  - Throws `RuntimeException` on HTTP errors, wrong licence or unexpected format; message names the endpoint

- [ ] **Step 1: Get real responses from the user**

The sandbox cannot reach Energy-Charts. Ask the user to run on their machine and paste the first lines of each output:

```bash
mkdir -p tests/Fixtures/energy-charts
curl -s 'https://api.energy-charts.info/price?bzn=DE-LU' -o tests/Fixtures/energy-charts/price.json
curl -s 'https://api.energy-charts.info/ren_share_forecast?country=de' -o tests/Fixtures/energy-charts/ren_share_forecast.json
head -c 600 tests/Fixtures/energy-charts/price.json; echo; head -c 600 tests/Fixtures/energy-charts/ren_share_forecast.json
```

If either returns 404, retry with the `/v2/` prefix named in `docs/PLAN.md` (`https://api.energy-charts.info/v2/price?bzn=DE-LU`). Note which path works, which key holds the timestamps (expected `unix_seconds`), the value keys (expected `price` and `ren_share`) and the licence key (expected `license_info`). Set the constants in Step 3 to those exact values. Large files are fine; keep them as they are.

- [ ] **Step 2: Write the failing tests**

`tests/Unit/Grid/EnergyChartsClientTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grid;

use App\Grid\EnergyChartsClient;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class EnergyChartsClientTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/energy-charts/';

    public function testParsesTheRealPriceResponse(): void
    {
        $urls = [];
        $client = new MockHttpClient(static function (string $_method, string $url) use (&$urls): MockResponse {
            $urls[] = $url;

            return new MockResponse((string) file_get_contents(self::FIXTURES . 'price.json'));
        });

        $prices = new EnergyChartsClient($client)->prices(
            new DateTimeImmutable('2026-12-18'),
            new DateTimeImmutable('2026-12-19'),
        );

        static::assertNotEmpty($prices);
        static::assertContainsOnlyFloat($prices);
        static::assertStringContainsString('bzn=DE-LU', $urls[0]);
        static::assertStringContainsString('start=2026-12-18', $urls[0]);
        static::assertStringContainsString('end=2026-12-19', $urls[0]);
    }

    public function testParsesTheRealRenewableShareResponse(): void
    {
        $client = new MockHttpClient(new MockResponse((string) file_get_contents(self::FIXTURES . 'ren_share_forecast.json')));

        $shares = new EnergyChartsClient($client)->renewableShares();

        static::assertNotEmpty($shares);
        foreach ($shares as $share) {
            static::assertGreaterThanOrEqual(0.0, $share);
            static::assertLessThanOrEqual(100.0, $share);
        }
    }

    public function testSkipsNullValues(): void
    {
        $client = new MockHttpClient(new JsonMockResponse([
            EnergyChartsClient::TIME_KEY => [1_766_052_000, 1_766_052_900],
            EnergyChartsClient::SHARE_KEY => [55.5, null],
        ]));

        static::assertSame([1_766_052_000 => 55.5], new EnergyChartsClient($client)->renewableShares());
    }

    public function testRejectsAPriceLicenceOtherThanCcBy(): void
    {
        $client = new MockHttpClient(new JsonMockResponse([
            EnergyChartsClient::LICENSE_KEY => 'Only for private and internal use',
            EnergyChartsClient::TIME_KEY => [1_766_052_000],
            EnergyChartsClient::PRICE_KEY => [80.0],
        ]));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Energy-Charts price licence is not CC BY 4.0: Only for private and internal use');

        new EnergyChartsClient($client)->prices(new DateTimeImmutable('2026-12-18'), new DateTimeImmutable('2026-12-19'));
    }

    public function testRateLimitNamesRetryAfter(): void
    {
        $client = new MockHttpClient(new MockResponse('', [
            'http_code' => 429,
            'response_headers' => ['Retry-After' => '30'],
        ]));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Energy-Charts HTTP 429 on ' . EnergyChartsClient::SHARE_PATH . ', Retry-After: 30');

        new EnergyChartsClient($client)->renewableShares();
    }

    public function testOtherErrorsAndBrokenResponsesFail(): void
    {
        $failing = new EnergyChartsClient(new MockHttpClient(new MockResponse('', ['http_code' => 503])));
        try {
            $failing->renewableShares();
            static::fail('Expected an exception');
        } catch (RuntimeException $exception) {
            static::assertSame('Energy-Charts HTTP 503 on ' . EnergyChartsClient::SHARE_PATH, $exception->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Energy-Charts response has no ' . EnergyChartsClient::TIME_KEY . '/' . EnergyChartsClient::SHARE_KEY);
        new EnergyChartsClient(new MockHttpClient(new JsonMockResponse(['foo' => 1])))->renewableShares();
    }
}
```

- [ ] **Step 3: Run them and see them fail**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit tests/Unit/Grid/EnergyChartsClientTest.php --no-coverage`
Expected: error `Class "App\Grid\EnergyChartsClient" not found`.

- [ ] **Step 4: Implement the client**

`src/Grid/EnergyChartsClient.php` (adjust the path and key constants to what Step 1 showed):

```php
<?php

declare(strict_types=1);

namespace App\Grid;

use DateTimeImmutable;
use RuntimeException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Energy-Charts API (Fraunhofer ISE): day-ahead price DE-LU and the forecast renewable share of the load.
 * Only API responses under CC BY 4.0 may be shown; other bidding zones are for private use only.
 */
final readonly class EnergyChartsClient
{
    public const string BASE_URL = 'https://api.energy-charts.info';
    public const string PRICE_PATH = '/price';
    public const string SHARE_PATH = '/ren_share_forecast';
    public const string LICENSE_KEY = 'license_info';
    public const string TIME_KEY = 'unix_seconds';
    public const string PRICE_KEY = 'price';
    public const string SHARE_KEY = 'ren_share';
    public const string REQUIRED_LICENSE = 'CC BY 4.0';

    public function __construct(
        private HttpClientInterface $httpClient,
    ) {}

    /**
     * @return array<int, float> unix timestamp => €/MWh
     */
    public function prices(DateTimeImmutable $fromDay, DateTimeImmutable $toDay): array
    {
        $data = $this->get(self::PRICE_PATH, [
            'bzn' => 'DE-LU',
            'start' => $fromDay->format('Y-m-d'),
            'end' => $toDay->format('Y-m-d'),
        ]);
        $license = $data[self::LICENSE_KEY] ?? null;
        if (!is_string($license) || !str_contains($license, self::REQUIRED_LICENSE)) {
            throw new RuntimeException(sprintf(
                'Energy-Charts price licence is not %s: %s',
                self::REQUIRED_LICENSE,
                is_string($license) ? $license : 'missing',
            ));
        }

        return self::series($data, self::PRICE_KEY);
    }

    /**
     * @return array<int, float> unix timestamp => percent
     */
    public function renewableShares(): array
    {
        return self::series($this->get(self::SHARE_PATH, ['country' => 'de']), self::SHARE_KEY);
    }

    /**
     * @param array<string, string> $query
     *
     * @return array<array-key, mixed>
     */
    private function get(string $path, array $query): array
    {
        $response = $this->httpClient->request('GET', self::BASE_URL . $path, ['query' => $query, 'timeout' => 15]);
        $status = $response->getStatusCode();
        if (429 === $status) {
            $retryAfter = $response->getHeaders(false)['retry-after'][0] ?? 'unknown';

            throw new RuntimeException(sprintf('Energy-Charts HTTP 429 on %s, Retry-After: %s', $path, $retryAfter));
        }
        if ($status >= 400) {
            throw new RuntimeException(sprintf('Energy-Charts HTTP %d on %s', $status, $path));
        }

        return $response->toArray();
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<int, float>
     */
    private static function series(array $data, string $key): array
    {
        $times = $data[self::TIME_KEY] ?? null;
        $values = $data[$key] ?? null;
        if (!is_array($times) || !is_array($values)) {
            throw new RuntimeException(sprintf('Energy-Charts response has no %s/%s', self::TIME_KEY, $key));
        }

        $series = [];
        foreach ($times as $index => $time) {
            $value = $values[$index] ?? null;
            if (is_int($time) && (is_int($value) || is_float($value))) {
                $series[$time] = (float) $value;
            }
        }

        return $series;
    }
}
```

- [ ] **Step 5: Run the tests and see them pass**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit tests/Unit/Grid/EnergyChartsClientTest.php --no-coverage`
Expected: `OK (6 tests, …)`. If the real fixtures fail, the constants from Step 1 are wrong: fix the constants, not the tests.

- [ ] **Step 6: Lint and commit**

```bash
vendor/bin/mago format src tests && vendor/bin/mago lint && vendor/bin/mago analyze
git add src/Grid/EnergyChartsClient.php tests/Unit/Grid/EnergyChartsClientTest.php tests/Fixtures/energy-charts
git commit -m "feat(import): fetch day-ahead prices and renewable share from energy-charts"
```

---

### Task 4: Grid signal updater in the cron

**Files:**
- Create: `src/Grid/GridSignalUpdater.php`
- Modify: `src/Estimation/IrradianceUpdater.php` (constructor, `update()`)
- Modify: `tests/Functional/EstimationTestCase.php` (mock Energy-Charts)
- Modify: `tests/Functional/Internal/CronTest.php` (one assertion, new tests)
- Test: `tests/Functional/Grid/GridSignalUpdaterTest.php`

**Interfaces:**
- Consumes: `GridSignalRepository` and `GridSignal` (Task 1), `EnergyChartsClient` (Task 3), `App\Api\LocalTime`
- Produces:
  - `GridSignalUpdater::updateIfDue(): string` — `''` when not due, `'grid signals updated'` or `'grid signals failed: <reason>'`
  - `GridSignalUpdater::isDue(): bool`
  - `EstimationTestCase::mockEnergyCharts(?MockHttpClient $client = null): void` and `EstimationTestCase::energyChartsResponses(): MockHttpClient` (synthetic data for 17.–18.12.2026)
  - Irradiance run messages end with `, grid signals updated` / `, grid signals failed: …` when a fetch happened

- [ ] **Step 1: Add the Energy-Charts mock to the shared test case**

In `tests/Functional/EstimationTestCase.php` add imports `App\Grid\EnergyChartsClient`, `Symfony\Component\HttpClient\Response\JsonMockResponse`, `DateTimeImmutable`, and these methods; call `self::mockEnergyCharts();` as the last line of `mockOpenMeteo()`:

```php
    /**
     * Synthetic Energy-Charts data in 15-minute steps for 17. and 18.12.2026 (UTC): price 120 €/MWh at night and
     * 60 €/MWh from 10 to 14 UTC, renewable share 40 % and 80 % from 10 to 14 UTC.
     */
    protected static function energyChartsResponses(): MockHttpClient
    {
        $times = [];
        $prices = [];
        $shares = [];
        $start = new DateTimeImmutable('2026-12-17 00:00 UTC')->getTimestamp();
        for ($timestamp = $start; $timestamp < $start + (2 * 86_400); $timestamp += 900) {
            $hour = (int) gmdate('G', $timestamp);
            $good = $hour >= 10 && $hour < 14;
            $times[] = $timestamp;
            $prices[] = $good ? 60.0 : 120.0;
            $shares[] = $good ? 80.0 : 40.0;
        }

        return new MockHttpClient(static fn(string $_method, string $url): JsonMockResponse => str_contains(
            $url,
            EnergyChartsClient::PRICE_PATH,
        )
            ? new JsonMockResponse([
                EnergyChartsClient::LICENSE_KEY => 'CC BY 4.0 from Bundesnetzagentur | SMARD.de',
                EnergyChartsClient::TIME_KEY => $times,
                EnergyChartsClient::PRICE_KEY => $prices,
            ])
            : new JsonMockResponse([EnergyChartsClient::TIME_KEY => $times, EnergyChartsClient::SHARE_KEY => $shares]));
    }

    protected static function mockEnergyCharts(?MockHttpClient $client = null): void
    {
        static::getContainer()->set(
            EnergyChartsClient::class,
            new EnergyChartsClient($client ?? self::energyChartsResponses()),
        );
    }
```

Note: `PRICE_PATH` (`/price`) is not a substring of `SHARE_PATH` (`/ren_share_forecast`). If Task 3 changed the paths, keep this check unambiguous.

- [ ] **Step 2: Write the failing updater tests**

`tests/Functional/Grid/GridSignalUpdaterTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Functional\Grid;

use App\Entity\GridSignal;
use App\Grid\GridSignalUpdater;
use App\Repository\GridSignalRepository;
use App\Tests\Functional\EstimationTestCase;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GridSignalUpdaterTest extends EstimationTestCase
{
    private static function updater(): GridSignalUpdater
    {
        $updater = static::getContainer()->get(GridSignalUpdater::class);
        static::assertInstanceOf(GridSignalUpdater::class, $updater);

        return $updater;
    }

    private static function repository(): GridSignalRepository
    {
        $repository = static::getContainer()->get(GridSignalRepository::class);
        static::assertInstanceOf(GridSignalRepository::class, $repository);

        return $repository;
    }

    public function testFirstRunFetchesAndStores(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::mockEnergyCharts();

        static::assertSame('grid signals updated', self::updater()->updateIfDue());

        $signal = self::repository()->findOneBy(['timestamp' => new DateTimeImmutable('2026-12-17 11:00 UTC')]);
        static::assertInstanceOf(GridSignal::class, $signal);
        static::assertSame(60.0, $signal->priceEurMwh);
        static::assertSame(80.0, $signal->renewableShare);
        static::assertSame(192, self::repository()->count());
    }

    public function testStoresFetchTimeInUtc(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::mockEnergyCharts();
        self::updater()->updateIfDue();

        static::getContainer()->get(EntityManagerInterface::class)->clear();
        static::assertEquals(new DateTimeImmutable(self::NOW), self::repository()->findLatestFetchedAt());
    }

    public function testNotDueRightAfterAFetchBeforeThePublishHour(): void
    {
        static::mockTime(self::NOW); // 12:00 local
        static::bootKernel();
        self::mockEnergyCharts();
        self::updater()->updateIfDue();

        static::mockTime('2026-12-17 11:15:00 UTC');
        static::assertFalse(self::updater()->isDue());
        static::assertSame('', self::updater()->updateIfDue());
    }

    public function testDueAfterThePublishHourWhileTomorrowHasNoPrice(): void
    {
        static::mockTime('2026-12-18 11:00:00 UTC'); // fixture covers 17.–18.12.; nothing for 19.12.
        static::bootKernel();
        self::mockEnergyCharts();
        self::updater()->updateIfDue();

        static::mockTime('2026-12-18 12:15:00 UTC'); // 13:15 local
        static::assertTrue(self::updater()->isDue());
    }

    public function testDueAgainAfterTheRefreshInterval(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::mockEnergyCharts();
        self::updater()->updateIfDue();

        static::mockTime('2026-12-17 14:00:00 UTC');
        static::assertTrue(self::updater()->isDue());
    }

    public function testFailureIsReportedNotThrown(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::mockEnergyCharts(new MockHttpClient(new MockResponse('', ['http_code' => 503])));

        static::assertStringStartsWith('grid signals failed: Energy-Charts HTTP 503', self::updater()->updateIfDue());
        static::assertSame(0, self::repository()->count());
    }

    public function testOldSignalsAreRemoved(): void
    {
        static::mockTime('2026-12-25 11:00:00 UTC');
        static::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist(new GridSignal(new DateTimeImmutable('2026-12-10 10:00 UTC'), new DateTimeImmutable('2026-12-10 09:00 UTC')));
        $em->flush();
        self::mockEnergyCharts();

        self::updater()->updateIfDue();

        static::assertNull(self::repository()->findOneBy(['timestamp' => new DateTimeImmutable('2026-12-10 10:00 UTC')]));
    }
}
```

- [ ] **Step 3: Run them and see them fail**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit tests/Functional/Grid/GridSignalUpdaterTest.php --no-coverage`
Expected: errors `Class "App\Grid\GridSignalUpdater" not found` (or service not found).

- [ ] **Step 4: Implement the updater**

`src/Grid/GridSignalUpdater.php`:

```php
<?php

declare(strict_types=1);

namespace App\Grid;

use App\Api\LocalTime;
use App\Entity\GridSignal;
use App\Repository\GridSignalRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;

/**
 * Runs inside the 15-minute irradiance cron and fetches Energy-Charts only when due: no data yet, the last fetch is
 * older than refresh_hours, or it is after publish_hour and tomorrow has no price yet. Two requests per fetch.
 */
final readonly class GridSignalUpdater
{
    public function __construct(
        private GridSignalRepository $signals,
        private EnergyChartsClient $client,
        private EntityManagerInterface $entityManager,
        private LocalTime $time,
        #[Autowire('%app.best_times.publish_hour%')]
        private int $publishHour,
        #[Autowire('%app.best_times.refresh_hours%')]
        private int $refreshHours,
        #[Autowire('%app.best_times.retention_days%')]
        private int $retentionDays,
    ) {}

    /**
     * @return string suffix for the run message, empty if nothing was due
     */
    public function updateIfDue(): string
    {
        if (!$this->isDue()) {
            return '';
        }

        try {
            $this->update();
        } catch (HttpClientException|RuntimeException $exception) {
            return 'grid signals failed: ' . $exception->getMessage();
        }

        return 'grid signals updated';
    }

    public function isDue(): bool
    {
        $now = $this->time->now();
        $latest = $this->signals->findLatestFetchedAt();
        if (null === $latest || ($now->getTimestamp() - $latest->getTimestamp()) >= ($this->refreshHours * 3600)) {
            return true;
        }

        [$from, $to] = $this->time->dayRange($this->time->today()->modify('+1 day'));

        return (int) $now->format('G') >= $this->publishHour && !$this->signals->hasPriceBetween($from, $to);
    }

    private function update(): void
    {
        $today = $this->time->today();
        $prices = $this->client->prices($today, $today->modify('+1 day'));
        $shares = $this->client->renewableShares();
        $timestamps = array_keys($prices + $shares);
        if ([] === $timestamps) {
            throw new RuntimeException('Energy-Charts returned no values');
        }

        // Stored like every other timestamp: UTC wall time in a zone-less DATETIME column
        $now = $this->time->now()->setTimezone(new DateTimeZone('UTC'));
        $existing = $this->signals->findIndexedBetween(
            new DateTimeImmutable('@' . min($timestamps)),
            new DateTimeImmutable('@' . (max($timestamps) + 1)),
        );
        foreach ($timestamps as $timestamp) {
            $signal = $existing[$timestamp] ?? null;
            if (null === $signal) {
                $signal = new GridSignal(new DateTimeImmutable('@' . $timestamp), $now);
                $this->entityManager->persist($signal);
            }
            if (isset($prices[$timestamp])) {
                $signal->recordPrice($prices[$timestamp], $now);
            }
            if (isset($shares[$timestamp])) {
                $signal->recordRenewableShare($shares[$timestamp], $now);
            }
        }
        $this->entityManager->flush();
        $this->signals->deleteBefore($now->modify(sprintf('-%d days', $this->retentionDays)));
    }
}
```

- [ ] **Step 5: Run the updater tests and see them pass**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit tests/Functional/Grid/GridSignalUpdaterTest.php --no-coverage`
Expected: `OK (7 tests, …)`.

- [ ] **Step 6: Write the failing cron integration tests**

In `tests/Functional/Internal/CronTest.php`:

1. In `testPersistentRateLimitFailsWithTheReasonAfterOneRetry` replace
   `static::assertSame('Open-Meteo HTTP 429: Minutely API request limit exceeded.', $run->message);`
   with
   `static::assertStringStartsWith('Open-Meteo HTTP 429: Minutely API request limit exceeded.', (string) $run->message);`
2. Add the import `use App\Entity\GridSignal;` and these tests:

```php
    public function testGridFailureDoesNotFailTheRun(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo();
        self::mockEnergyCharts(new MockHttpClient(new MockResponse('', ['http_code' => 503])));

        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseIsSuccessful();

        $run = self::latestRun();
        static::assertSame(ImportStatus::Success, $run->status);
        static::assertStringContainsString(', grid signals failed: Energy-Charts HTTP 503', (string) $run->message);
    }

    public function testGridSignalsAreFetchedEvenIfOpenMeteoFails(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo(new MockResponse('', ['http_code' => 503]));

        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseStatusCodeSame(502);

        $run = self::latestRun();
        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertStringEndsWith(', grid signals updated', (string) $run->message);
        static::assertSame(192, self::em()->getRepository(GridSignal::class)->count());
    }
```

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit tests/Functional/Internal/CronTest.php --no-coverage`
Expected: the two new tests FAIL (no grid message in the run).

- [ ] **Step 7: Call the grid updater from the irradiance run**

In `src/Estimation/IrradianceUpdater.php` add `use App\Grid\GridSignalUpdater;`, a constructor parameter `private GridSignalUpdater $grid,` (after `$dispatcher`), and replace `update()` with:

```php
    public function update(): ImportRun
    {
        $run = new ImportRun(ImportType::Irradiance, $this->clock->now());
        $this->importRuns->save($run);

        $count = 0;
        $message = '';
        $error = null;
        try {
            $buckets = $this->buckets();
            [$series, $retried] = $this->fetchForecast($this->planes($buckets));
            $count = $this->store($this->estimate($buckets, $series), self::SOURCE);
            $message = sprintf(
                '%d estimates%s%s',
                $count,
                $retried ? ', retried after rate limit' : '',
                $this->correct($buckets),
            );
        } catch (HttpClientException|RuntimeException $exception) {
            $error = $exception->getMessage();
        }

        // Grid signals do not depend on the irradiance: fetched even if Open-Meteo failed, and never fail the run
        $grid = $this->grid->updateIfDue();
        $suffix = '' === $grid ? '' : ', ' . $grid;
        if (null === $error) {
            $run->succeed($count, $this->clock->now(), $message . $suffix);
        } else {
            $run->fail($error . $suffix, $this->clock->now());
        }

        $this->importRuns->save($run);
        $this->dispatcher->dispatch(new ImportFinishedEvent($run));

        return $run;
    }
```

Also extend the class docblock with one line: „Afterwards the grid signals for „Beste Zeit für Strom“ are refreshed when due.“ (in English).

- [ ] **Step 8: Run the whole suite**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit --no-coverage`
Expected: all tests pass. Any test that runs the cron without `mockOpenMeteo()` would now reach the real Energy-Charts API: add `self::mockEnergyCharts();` there.

- [ ] **Step 9: Lint and commit**

```bash
vendor/bin/mago format src tests && vendor/bin/mago lint && vendor/bin/mago analyze
git add src/Grid/GridSignalUpdater.php src/Estimation/IrradianceUpdater.php tests/Functional/EstimationTestCase.php tests/Functional/Internal/CronTest.php tests/Functional/Grid/GridSignalUpdaterTest.php
git commit -m "feat(import): refresh grid signals in the irradiance cron when due"
```

---

### Task 5: Endpoint `GET /api/best-times` and meta

**Files:**
- Create: `src/Grid/BestTimesProvider.php`
- Modify: `src/Controller/Api/DashboardController.php`
- Modify: `src/Api/MetaProvider.php`
- Test: `tests/Functional/Api/BestTimesApiTest.php`
- Modify: the existing meta test in `tests/Functional/Api/DashboardApiTest.php` (assert the new keys)

**Interfaces:**
- Consumes: `GridSignalRepository::findBetween`, `findLatestFetchedAt` (Task 1); `BestTimeCalculator` (Task 2); `GenerationEstimateRepository::findBetween`; `LocalTime::today()`, `now()`, `dayRange()`, `format()`, `zone`
- Produces:
  - `BestTimesProvider::bestTimes(): array{days: list<array{date: string, pending: bool, window: ?array{from: string, to: string}, hours: list<array{start: string, score: ?float, renewableShare: ?float, priceEurMwh: ?float, pvKw: float}>}>, updatedAt: ?string, attribution: string}`
  - `BestTimesProvider::ATTRIBUTION`
  - JSON route `api_best_times`
  - Meta: `assumptions.bestTimes = {weightRenewable, weightPrice, weightPv, windowHours}` and a source `{key: 'energy-charts', …}`

- [ ] **Step 1: Write the failing endpoint tests**

`tests/Functional/Api/BestTimesApiTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\GridSignal;
use App\Tests\Functional\EstimationTestCase;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

final class BestTimesApiTest extends EstimationTestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function fetch(\Symfony\Bundle\FrameworkBundle\KernelBrowser $client): array
    {
        $client->request('GET', '/api/best-times');
        static::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        static::assertIsArray($data);

        return $data;
    }

    public function testTodayHasAWindowAndTomorrowIsPendingWithoutPrices(): void
    {
        static::mockTime('2026-12-17 08:00:00 UTC'); // 09:00 local
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo();
        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');

        // The fixture covers 17. and 18.12.; remove 18.12. prices to simulate "not yet published"
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->createQuery('UPDATE ' . GridSignal::class . ' s SET s.priceEurMwh = NULL WHERE s.timestamp >= :from')
            ->setParameter('from', new DateTimeImmutable('2026-12-17 23:00:00'))
            ->execute();

        $data = self::fetch($client);
        static::assertResponseHeaderSame('Cache-Control', 'max-age=300, public');

        [$today, $tomorrow] = $data['days'];
        static::assertSame('2026-12-17', $today['date']);
        static::assertFalse($today['pending']);
        static::assertCount(24, $today['hours']);
        // Best grid hours: 10–14 UTC = 11–15 local; PV peaks around noon
        static::assertSame(['from' => '11:00', 'to' => '14:00'], $today['window']);
        static::assertSame('2026-12-17T00:00:00+01:00', $today['hours'][0]['start']);
        static::assertSame(120.0, $today['hours'][0]['priceEurMwh']);
        static::assertSame(40.0, $today['hours'][0]['renewableShare']);

        static::assertSame(['date' => '2026-12-18', 'pending' => true, 'window' => null, 'hours' => []], $tomorrow);
        static::assertNotNull($data['updatedAt']);
        static::assertStringContainsString('SMARD.de', $data['attribution']);
    }

    public function testTodayWithoutSignalsHasHoursButNoWindow(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();

        $data = self::fetch($client);

        static::assertCount(24, $data['days'][0]['hours']);
        static::assertNull($data['days'][0]['hours'][12]['score']);
        static::assertNull($data['days'][0]['window']);
        static::assertTrue($data['days'][1]['pending']);
        static::assertNull($data['updatedAt']);
    }

    public function testWindowEndingAtMidnightReads2400(): void
    {
        static::mockTime('2026-12-17 06:00:00 UTC');
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $start = new DateTimeImmutable('2026-12-16 23:00:00 UTC'); // 00:00 local
        $fetched = new DateTimeImmutable('2026-12-17 05:00:00 UTC');
        for ($quarter = 0; $quarter < 96; $quarter++) {
            $time = $start->modify(sprintf('+%d minutes', $quarter * 15));
            $late = $quarter >= 84; // 21:00–24:00 local
            $signal = new GridSignal($time, $fetched);
            $signal->recordPrice($late ? 10.0 : 100.0, $fetched);
            $signal->recordRenewableShare($late ? 90.0 : 30.0, $fetched);
            $em->persist($signal);
        }
        $em->flush();

        static::assertSame(['from' => '21:00', 'to' => '24:00'], self::fetch($client)['days'][0]['window']);
    }
}
```

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit tests/Functional/Api/BestTimesApiTest.php --no-coverage`
Expected: FAIL with 404 for `/api/best-times`.

- [ ] **Step 2: Implement the provider**

`src/Grid/BestTimesProvider.php`:

```php
<?php

declare(strict_types=1);

namespace App\Grid;

use App\Api\LocalTime;
use App\Repository\GenerationEstimateRepository;
use App\Repository\GridSignalRepository;
use DateTimeImmutable;

/**
 * Response of GET /api/best-times: today and tomorrow in local hours with score and recommended window.
 * Tomorrow stays "pending" until its day-ahead prices are published.
 */
final readonly class BestTimesProvider
{
    public const string ATTRIBUTION =
        'Börsenstrompreise: Bundesnetzagentur | SMARD.de (CC BY 4.0) via Energy-Charts. '
        . 'Erneuerbaren-Anteil: Energy-Charts / Fraunhofer ISE (CC BY 4.0)';

    public function __construct(
        private GridSignalRepository $signals,
        private GenerationEstimateRepository $estimates,
        private BestTimeCalculator $calculator,
        private LocalTime $time,
    ) {}

    /**
     * @return array{days: list<array<string, mixed>>, updatedAt: ?string, attribution: string}
     */
    public function bestTimes(): array
    {
        $today = $this->time->today();
        $tomorrow = $today->modify('+1 day');
        [$from] = $this->time->dayRange($today);
        [, $to] = $this->time->dayRange($tomorrow);

        $prices = [];
        $shares = [];
        foreach ($this->signals->findBetween($from, $to) as $signal) {
            $prices[$signal->timestamp->getTimestamp()] = $signal->priceEurMwh;
            $shares[$signal->timestamp->getTimestamp()] = $signal->renewableShare;
        }
        $pv = [];
        foreach ($this->estimates->findBetween($from, $to) as $estimate) {
            $pv[$estimate->timestamp->getTimestamp()] = $estimate->estimatedKw;
        }

        $todayHours = self::hours($today, $prices, $shares, $pv);
        $tomorrowHours = self::hours($tomorrow, $prices, $shares, $pv);
        $pvPeak = max([0.0, ...array_map(static fn(array $hour): float => $hour['pvKw'], [...$todayHours, ...$tomorrowHours])]);
        $latest = $this->signals->findLatestFetchedAt();

        return [
            'days' => [
                $this->day($today, $todayHours, $pvPeak, $this->time->now(), false),
                $this->day($tomorrow, $tomorrowHours, $pvPeak, null, true),
            ],
            'updatedAt' => null === $latest ? null : $this->time->format($latest),
            'attribution' => self::ATTRIBUTION,
        ];
    }

    /**
     * @param array<int, float|null> $prices
     * @param array<int, float|null> $shares
     * @param array<int, float|null> $pv
     *
     * @return list<array{start: DateTimeImmutable, price: ?float, renewable: ?float, pvKw: float}>
     */
    private static function hours(DateTimeImmutable $day, array $prices, array $shares, array $pv): array
    {
        return array_map(static fn(DateTimeImmutable $start): array => [
            'start' => $start,
            'price' => BestTimeCalculator::average($prices, $start),
            'renewable' => BestTimeCalculator::average($shares, $start),
            'pvKw' => BestTimeCalculator::average($pv, $start) ?? 0.0,
        ], BestTimeCalculator::hourStarts($day));
    }

    /**
     * @param list<array{start: DateTimeImmutable, price: ?float, renewable: ?float, pvKw: float}> $hours
     *
     * @return array<string, mixed>
     */
    private function day(
        DateTimeImmutable $day,
        array $hours,
        float $pvPeak,
        ?DateTimeImmutable $notBefore,
        bool $mayBePending,
    ): array {
        $hasPrice = [] !== array_filter($hours, static fn(array $hour): bool => null !== $hour['price']);
        if ($mayBePending && !$hasPrice) {
            return ['date' => $day->format('Y-m-d'), 'pending' => true, 'window' => null, 'hours' => []];
        }

        $result = $this->calculator->day($hours, $pvPeak, $notBefore);
        $window = $result['window'];

        return [
            'date' => $day->format('Y-m-d'),
            'pending' => false,
            'window' => null === $window ? null : [
                'from' => $window['from']->setTimezone($this->time->zone)->format('H:i'),
                'to' => $this->endLabel($window['to'], $day),
            ],
            'hours' => array_map(fn(array $hour): array => [
                'start' => $this->time->format($hour['start']),
                'score' => null === $hour['score'] ? null : round($hour['score'], 3),
                'renewableShare' => null === $hour['renewable'] ? null : round($hour['renewable'], 1),
                'priceEurMwh' => null === $hour['price'] ? null : round($hour['price'], 2),
                'pvKw' => round($hour['pvKw'], 1),
            ], $result['hours']),
        ];
    }

    /** A window ending at the next midnight reads "24:00", not "00:00" */
    private function endLabel(DateTimeImmutable $end, DateTimeImmutable $day): string
    {
        [, $dayEnd] = $this->time->dayRange($day);

        return $end->getTimestamp() >= $dayEnd->getTimestamp()
            ? '24:00'
            : $end->setTimezone($this->time->zone)->format('H:i');
    }
}
```

- [ ] **Step 3: Add the route**

In `src/Controller/Api/DashboardController.php` add `use App\Grid\BestTimesProvider;`, the constructor parameter `private BestTimesProvider $bestTimes,` and:

```php
    #[Route('/api/best-times', name: 'api_best_times', methods: ['GET'])]
    #[Cache(maxage: 300, public: true)]
    public function bestTimes(): JsonResponse
    {
        return self::json($this->bestTimes->bestTimes());
    }
```

- [ ] **Step 4: Run the endpoint tests**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit tests/Functional/Api/BestTimesApiTest.php --no-coverage`
Expected: `OK (3 tests, …)`. If the window in the first test differs, check the PV fixture: PV adds at most 0.2 and must not move the window away from the 80 % grid hours. Adjust the assertion only with a written reason in the test comment.

- [ ] **Step 5: Extend the meta response (test first)**

In the meta test of `tests/Functional/Api/DashboardApiTest.php` (the test that requests `/api/meta`) add:

```php
        static::assertSame(
            ['weightRenewable' => 0.5, 'weightPrice' => 0.3, 'weightPv' => 0.2, 'windowHours' => 3],
            $data['assumptions']['bestTimes'],
        );
        static::assertContains('energy-charts', array_column($data['sources'], 'key'));
```

Run it, expect FAIL. Then in `src/Api/MetaProvider.php` add four constructor parameters:

```php
        #[Autowire('%app.best_times.weight_renewable%')]
        private float $bestTimesWeightRenewable,
        #[Autowire('%app.best_times.weight_price%')]
        private float $bestTimesWeightPrice,
        #[Autowire('%app.best_times.weight_pv%')]
        private float $bestTimesWeightPv,
        #[Autowire('%app.best_times.window_hours%')]
        private int $bestTimesWindowHours,
```

a source entry after `satellite`:

```php
                [
                    'key' => 'energy-charts',
                    'name' => 'Börsenstrompreise und Erneuerbaren-Anteil',
                    'publisher' => 'Bundesnetzagentur | SMARD.de und Fraunhofer ISE, über Energy-Charts',
                    'url' => 'https://www.energy-charts.info',
                    'license' => 'CC BY 4.0',
                ],
```

and in `assumptions` after `'consumption'`:

```php
                'bestTimes' => [
                    'weightRenewable' => $this->bestTimesWeightRenewable,
                    'weightPrice' => $this->bestTimesWeightPrice,
                    'weightPv' => $this->bestTimesWeightPv,
                    'windowHours' => $this->bestTimesWindowHours,
                ],
```

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit tests/Functional/Api --no-coverage`
Expected: all pass.

- [ ] **Step 6: Lint and commit**

```bash
vendor/bin/mago format src tests && vendor/bin/mago lint && vendor/bin/mago analyze
git add src/Grid/BestTimesProvider.php src/Controller/Api/DashboardController.php src/Api/MetaProvider.php tests/Functional/Api
git commit -m "feat(api): serve the best times for electricity"
```

---

### Task 6: Monitoring for missing prices

**Files:**
- Modify: `src/Monitoring/DataHealth.php`
- Modify: `tests/Functional/Monitoring/MonitoringTest.php`

**Interfaces:**
- Consumes: `GridSignalRepository::hasPriceBetween` (Task 1), `LocalTime`, parameter `app.best_times.stale_hour`
- Produces: problem text `Die Strompreise für morgen fehlen.` in `DataHealth::problems()` (shown in the stale banner and mailed by `AdminNotifier`)

- [ ] **Step 1: Write the failing test**

In `tests/Functional/Monitoring/MonitoringTest.php` add:

```php
    public function testMissingPricesForTomorrowAfterTheStaleHour(): void
    {
        static::mockTime('2026-12-17 14:30:00 UTC'); // 15:30 local
        static::bootKernel();
        self::save(ImportType::Irradiance, '2026-12-17 14:15 UTC', true);

        static::assertSame(['Die Strompreise für morgen fehlen.'], self::problems());
    }

    public function testNoPriceWarningBeforeTheStaleHour(): void
    {
        static::mockTime('2026-12-17 13:30:00 UTC'); // 14:30 local
        static::bootKernel();
        self::save(ImportType::Irradiance, '2026-12-17 13:15 UTC', true);

        static::assertSame([], self::problems());
    }
```

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit tests/Functional/Monitoring/MonitoringTest.php --no-coverage`
Expected: the first new test FAILS (empty problems).

- [ ] **Step 2: Implement**

In `src/Monitoring/DataHealth.php` add imports `App\Api\LocalTime` and `App\Repository\GridSignalRepository`, constructor parameters

```php
        private GridSignalRepository $gridSignals,
        private LocalTime $time,
        #[Autowire('%app.best_times.stale_hour%')]
        private int $priceStaleHour,
```

and in `problems()` before the `return`:

```php
        [$tomorrowFrom, $tomorrowTo] = $this->time->dayRange($this->time->today()->modify('+1 day'));
        if (
            (int) $this->time->now()->format('G') >= $this->priceStaleHour
            && !$this->gridSignals->hasPriceBetween($tomorrowFrom, $tomorrowTo)
        ) {
            $problems[] = 'Die Strompreise für morgen fehlen.';
        }
```

Update the class docblock: add „missing day-ahead prices for tomorrow in the afternoon“ to the list.

- [ ] **Step 3: Run the whole suite**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit --no-coverage`
Expected: all pass (existing monitoring tests run at 12:00 local, before the stale hour). Tests that check
`dataStatus` without `mockTime()` would fail after 15:00 local: find them with
`grep -rln "dataStatus\|problems()" tests | xargs grep -L mockTime` and add `static::mockTime(self::NOW);` (or a fixed
time before 15:00 local) to each.

- [ ] **Step 4: Lint and commit**

```bash
vendor/bin/mago format src tests && vendor/bin/mago lint && vendor/bin/mago analyze
git add src/Monitoring/DataHealth.php tests/Functional/Monitoring/MonitoringTest.php
git commit -m "feat(api): warn when tomorrow's electricity prices are missing"
```

---

### Task 7: Best times card (frontend)

**Files:**
- Modify: `frontend/src/api/types.ts`
- Modify: `frontend/src/styles/app.css`
- Create: `frontend/src/components/dashboard/BestTimesCard.tsx`
- Modify: `frontend/src/test/fixtures.ts` (fixture `bestTimes`, route `/api/best-times`, `meta.assumptions.bestTimes`)
- Test: `frontend/src/components/dashboard/BestTimesCard.test.tsx`

**Interfaces:**
- Consumes: JSON from Task 5
- Produces:
  - Types `BestTimeHour`, `BestTimeDay`, `BestTimes`; `Meta['assumptions']['bestTimes']`
  - `BestTimesCard({ bestTimes, now }: { bestTimes: BestTimes; now?: Date })`
  - `scoreLevel(score: number | null): number` (0 = no data, 1–5), `windowLabel(window: { from: string; to: string }): string`
  - Fixture export `bestTimes`

- [ ] **Step 1: Add the types**

In `frontend/src/api/types.ts`:

```ts
export interface BestTimeHour {
  start: string;
  score: number | null;
  renewableShare: number | null;
  priceEurMwh: number | null;
  pvKw: number;
}

export interface BestTimeDay {
  date: string;
  pending: boolean;
  window: { from: string; to: string } | null;
  hours: BestTimeHour[];
}

export interface BestTimes {
  days: BestTimeDay[];
  updatedAt: string | null;
  attribution: string;
}
```

and in `Meta['assumptions']` after `consumption`:

```ts
    bestTimes: { weightRenewable: number; weightPrice: number; weightPv: number; windowHours: number };
```

- [ ] **Step 2: Add the fixture**

In `frontend/src/test/fixtures.ts` add (and register `'/api/best-times': bestTimes` in `API`, plus `bestTimes: { weightRenewable: 0.5, weightPrice: 0.3, weightPv: 0.2, windowHours: 3 }` in `meta.assumptions`):

```ts
const bestTimeHours = (day: string, windowFrom: number | null, missing: number[] = []): BestTimeHour[] =>
  Array.from({ length: 24 }, (_, hour) => {
    const good = windowFrom !== null && hour >= windowFrom && hour < windowFrom + 3;
    const empty = missing.includes(hour);
    return {
      start: `${day}T${String(hour).padStart(2, '0')}:00:00+01:00`,
      score: empty ? null : good ? 0.82 : 0.3,
      renewableShare: empty ? null : good ? 80 : 40,
      priceEurMwh: empty ? null : good ? 60 : 120,
      pvKw: good ? 250 : 0,
    };
  });

export const bestTimes: BestTimes = {
  days: [
    { date: '2026-12-17', pending: false, window: { from: '11:00', to: '14:00' }, hours: bestTimeHours('2026-12-17', 11, [2]) },
    { date: '2026-12-18', pending: true, window: null, hours: [] },
  ],
  updatedAt: '2026-12-17T12:00:00+01:00',
  attribution: 'Börsenstrompreise: Bundesnetzagentur | SMARD.de (CC BY 4.0) via Energy-Charts. Erneuerbaren-Anteil: Energy-Charts / Fraunhofer ISE (CC BY 4.0)',
};
```

Add `BestTimeHour` and `BestTimes` to the type import at the top.

- [ ] **Step 3: Write the failing component tests**

`frontend/src/components/dashboard/BestTimesCard.test.tsx`:

```tsx
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { bestTimes } from '../../test/fixtures';
import { BestTimesCard, scoreLevel, windowLabel } from './BestTimesCard';

const NOW = new Date('2026-12-17T09:30:00+01:00');

describe('BestTimesCard', () => {
  it('shows the window as text and in the hour strip', () => {
    render(<BestTimesCard bestTimes={bestTimes} now={NOW} />);

    expect(screen.getByRole('heading', { name: 'Beste Zeit für Strom' })).toBeInTheDocument();
    expect(screen.getByText('11–14 Uhr')).toBeInTheDocument();
    expect(screen.getByRole('img', { name: 'Beste Zeit heute 11 bis 14 Uhr' })).toBeInTheDocument();
    const strip = screen.getByRole('img', { name: 'Beste Zeit heute 11 bis 14 Uhr' });
    expect(strip.querySelectorAll('[data-window="true"]')).toHaveLength(3);
  });

  it('shows pending tomorrow', () => {
    render(<BestTimesCard bestTimes={bestTimes} now={NOW} />);

    expect(screen.getByText('Empfehlung ab etwa 13 Uhr')).toBeInTheDocument();
  });

  it('says when today has no recommendation left', () => {
    const [today, tomorrow] = bestTimes.days;
    render(<BestTimesCard bestTimes={{ ...bestTimes, days: [{ ...today!, window: null }, tomorrow!] }} now={NOW} />);

    expect(screen.getByText('Für heute keine Empfehlung mehr')).toBeInTheDocument();
    expect(screen.getByRole('img', { name: 'Stundenwerte heute' })).toBeInTheDocument();
  });

  it('shows hatched cells without data and dims past hours', () => {
    render(<BestTimesCard bestTimes={bestTimes} now={NOW} />);

    const cells = screen.getByRole('img', { name: 'Beste Zeit heute 11 bis 14 Uhr' }).children;
    expect(cells[2]).toHaveAttribute('data-level', '0');
    expect(cells[2]).toHaveClass('score-none');
    expect(cells[0]).toHaveClass('opacity-40');
    expect(cells[12]).not.toHaveClass('opacity-40');
  });

  it('shows the hourly values in a table on demand', async () => {
    render(<BestTimesCard bestTimes={bestTimes} now={NOW} />);

    await userEvent.click(screen.getByText('Stundenwerte anzeigen'));
    const table = screen.getByRole('table', { name: 'Stundenwerte heute' });
    const row = within(table).getByRole('row', { name: /11:00/ });
    expect(row).toHaveTextContent('80 %');
    expect(row).toHaveTextContent('6,0 ct/kWh');
  });

  it('maps scores to five levels', () => {
    expect(scoreLevel(null)).toBe(0);
    expect(scoreLevel(0)).toBe(1);
    expect(scoreLevel(0.39)).toBe(2);
    expect(scoreLevel(1)).toBe(5);
    expect(windowLabel({ from: '21:00', to: '24:00' })).toBe('21–24 Uhr');
    expect(windowLabel({ from: '09:00', to: '12:00' })).toBe('9–12 Uhr');
  });
});
```

Check that `@testing-library/user-event` is in `frontend/package.json`. If it is missing, use `fireEvent.click` from `@testing-library/react` instead and drop the `async`/`await`.

Run: `cd frontend && npx vitest run src/components/dashboard/BestTimesCard.test.tsx`
Expected: FAIL, module `./BestTimesCard` not found.

- [ ] **Step 4: Add the colour tokens**

Use the `dataviz` skill to check the sequential scale before committing. Start values: five steps of `teal` mixed into the card surface. In `frontend/src/styles/app.css` add to the light-theme block (where `--sg-teal` is defined):

```css
  --sg-score-1: color-mix(in oklab, var(--sg-teal) 12%, var(--sg-surface));
  --sg-score-2: color-mix(in oklab, var(--sg-teal) 32%, var(--sg-surface));
  --sg-score-3: color-mix(in oklab, var(--sg-teal) 52%, var(--sg-surface));
  --sg-score-4: color-mix(in oklab, var(--sg-teal) 74%, var(--sg-surface));
  --sg-score-5: var(--sg-teal);
```

Repeat the same five lines in the dark-theme block (they then resolve against the dark `--sg-teal` and `--sg-surface`). In the `@theme` block next to `--color-teal`:

```css
  --color-score-1: var(--sg-score-1);
  --color-score-2: var(--sg-score-2);
  --color-score-3: var(--sg-score-3);
  --color-score-4: var(--sg-score-4);
  --color-score-5: var(--sg-score-5);
```

and as a component class:

```css
.score-none {
  background: repeating-linear-gradient(45deg, var(--color-track) 0 3px, transparent 3px 6px);
}
```

Check in both themes in the running app (`make` Docker setup, user side): steps are distinguishable, the window outline (`outline-text`) is clearly visible on step 5.

- [ ] **Step 5: Implement the card**

`frontend/src/components/dashboard/BestTimesCard.tsx`:

```tsx
import type { BestTimeDay, BestTimeHour, BestTimes } from '../../api/types';
import { clockTime, formatNumber } from '../../lib/format';

const HOUR_MS = 60 * 60 * 1000;
const LEVELS = 5;
const LEVEL_CLASS = ['score-none', 'bg-score-1', 'bg-score-2', 'bg-score-3', 'bg-score-4', 'bg-score-5'];
const USES = 'E-Auto laden, Waschmaschine, Spülmaschine';

/** Stufe 1–5 aus dem Gesamtwert (0–1), 0 = keine Daten */
export function scoreLevel(score: number | null): number {
  if (score === null) {
    return 0;
  }
  return Math.min(LEVELS, Math.max(1, Math.ceil(score * LEVELS)));
}

/** „11:00“–„14:00“ → „11–14 Uhr“ */
export function windowLabel(window: { from: string; to: string }): string {
  return `${Number(window.from.slice(0, 2))}–${Number(window.to.slice(0, 2))} Uhr`;
}

const percent = (value: number | null): string => (value === null ? '–' : `${formatNumber(value)} %`);
const centsPerKwh = (eurMwh: number | null): string => (eurMwh === null ? '–' : `${formatNumber(eurMwh / 10, 1)} ct/kWh`);
const kw = (value: number): string => `${formatNumber(value)} kW`;

function tooltip(hour: BestTimeHour): string {
  return `${clockTime(hour.start)} Uhr: Erneuerbare ${percent(hour.renewableShare)}, Börsenpreis ${centsPerKwh(hour.priceEurMwh)} (ohne Steuern und Netzentgelte), Solar Schwabmünchen ${kw(hour.pvKw)}`;
}

function HourStrip({ day, label, now }: { day: BestTimeDay; label: string; now: Date }) {
  return (
    <div className="mt-4">
      <div role="img" aria-label={label} className="flex h-10 gap-0.5">
        {day.hours.map((hour) => {
          const level = scoreLevel(hour.score);
          const time = clockTime(hour.start);
          const inWindow = day.window !== null && time >= day.window.from && time < day.window.to;
          const past = new Date(hour.start).getTime() + HOUR_MS <= now.getTime();
          return (
            <div
              key={hour.start}
              title={tooltip(hour)}
              data-level={level}
              data-window={inWindow ? 'true' : undefined}
              className={`flex-1 rounded-sm ${LEVEL_CLASS[level] ?? 'score-none'} ${inWindow ? 'outline-2 -outline-offset-2 outline-text' : ''} ${past ? 'opacity-40' : ''}`}
            />
          );
        })}
      </div>
      <div aria-hidden="true" className="mt-1 flex justify-between text-xs tabular-nums text-muted">
        <span>0</span>
        <span>6</span>
        <span>12</span>
        <span>18</span>
        <span>24</span>
      </div>
    </div>
  );
}

function HourTable({ day, caption }: { day: BestTimeDay; caption: string }) {
  return (
    <table className="mt-2 w-full border-collapse text-sm">
      <caption className="sr-only">{caption}</caption>
      <thead>
        <tr className="text-left text-muted">
          <th scope="col" className="py-1 pr-2 font-semibold">Uhrzeit</th>
          <th scope="col" className="py-1 pr-2 text-right font-semibold">Erneuerbare</th>
          <th scope="col" className="py-1 pr-2 text-right font-semibold">Börsenpreis</th>
          <th scope="col" className="py-1 text-right font-semibold">Solar Schwabmünchen</th>
        </tr>
      </thead>
      <tbody>
        {day.hours.map((hour) => (
          <tr key={hour.start} className="border-t border-line">
            <th scope="row" className="py-1 pr-2 text-left font-normal tabular-nums">{clockTime(hour.start)}</th>
            <td className="py-1 pr-2 text-right tabular-nums">{percent(hour.renewableShare)}</td>
            <td className="py-1 pr-2 text-right tabular-nums">{centsPerKwh(hour.priceEurMwh)}</td>
            <td className="py-1 text-right tabular-nums">{kw(hour.pvKw)}</td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}

function DayColumn({ title, day, now, isToday }: { title: string; day: BestTimeDay; now: Date; isToday: boolean }) {
  const lower = title.toLowerCase();
  const headline = day.pending
    ? 'Empfehlung ab etwa 13 Uhr'
    : day.window
      ? windowLabel(day.window)
      : isToday
        ? 'Für heute keine Empfehlung mehr'
        : 'Keine Empfehlung möglich';
  const stripLabel = day.window ? `Beste Zeit ${lower} ${windowLabel(day.window).replace('–', ' bis ')}` : `Stundenwerte ${lower}`;

  return (
    <div>
      <h3 className="text-sm font-semibold text-muted">{title}</h3>
      <p className="mt-1 font-display text-3xl font-semibold tabular-nums">{headline}</p>
      {day.window ? <p className="mt-1 text-sm text-muted">{USES}</p> : null}
      {day.hours.length > 0 ? (
        <>
          <HourStrip day={day} label={stripLabel} now={now} />
          <details className="mt-3 text-sm">
            <summary className="inline-flex min-h-11 cursor-pointer items-center">Stundenwerte anzeigen</summary>
            <HourTable day={day} caption={`Stundenwerte ${lower}`} />
          </details>
        </>
      ) : null}
    </div>
  );
}

/**
 * „Beste Zeit für Strom“: empfohlenes Zeitfenster für heute und morgen als Text, darunter das Stundenband.
 * Die aufklappbare Tabelle ist die Text-Alternative zum Band (statt einer zusätzlichen versteckten ChartTable).
 */
export function BestTimesCard({ bestTimes, now = new Date() }: { bestTimes: BestTimes; now?: Date }) {
  const [today, tomorrow] = bestTimes.days;

  return (
    <section aria-labelledby="best-times-heading" className="card">
      <h2 id="best-times-heading" className="text-h2 font-semibold">
        Beste Zeit für Strom
      </h2>
      <p className="mt-1 text-sm text-muted">
        Wann das Stromnetz besonders grün und der Börsenstrom günstig ist, ergänzt um die Solarprognose für Schwabmünchen.
      </p>
      <div className="mt-6 grid gap-8 min-[900px]:grid-cols-2">
        {today ? <DayColumn title="Heute" day={today} now={now} isToday /> : null}
        {tomorrow ? <DayColumn title="Morgen" day={tomorrow} now={now} isToday={false} /> : null}
      </div>
    </section>
  );
}
```

`clockTime()` must return the local `HH:MM` of an ISO string (it is used the same way in `DayChart`). If it returns another format, compare via `hour.start.slice(11, 16)` instead, which is the local time already contained in the ISO string from the API.

- [ ] **Step 6: Run the tests and type check**

Run: `cd frontend && npx vitest run src/components/dashboard/BestTimesCard.test.tsx && npx tsc --noEmit`
Expected: all pass, no type errors.

- [ ] **Step 7: Commit**

```bash
git add frontend/src/api/types.ts frontend/src/styles/app.css frontend/src/components/dashboard/BestTimesCard.tsx frontend/src/components/dashboard/BestTimesCard.test.tsx frontend/src/test/fixtures.ts
git commit -m "feat(ui): add the best times card with hour strip"
```

---

### Task 8: Integration, sources and docs

**Files:**
- Modify: `frontend/src/pages/HomePage.tsx`, `frontend/src/pages/HomePage.test.tsx`
- Modify: `frontend/src/components/layout/Footer.tsx`, `frontend/src/components/layout/Footer.test.tsx`
- Modify: `frontend/src/pages/AboutPage.tsx` and its test
- Modify: `docs/DESIGN.md`, `docs/PLAN.md`

**Interfaces:**
- Consumes: `BestTimesCard`, `BestTimes`, fixtures (Task 7); meta `assumptions.bestTimes` (Task 5)

- [ ] **Step 1: Write the failing page tests**

In `frontend/src/pages/HomePage.test.tsx` add:

```tsx
  it('shows the best times card', async () => {
    mockApi();
    render(<HomePage />);
    expect(await screen.findByRole('heading', { name: 'Beste Zeit für Strom' })).toBeInTheDocument();
  });

  it('shows a placeholder when best times fail', async () => {
    mockApi({}, ['/api/best-times']);
    render(<HomePage />);
    expect(await screen.findByText(/Beste Zeit für Strom/)).toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Beste Zeit für Strom' })).not.toBeInTheDocument();
  });
```

(Use the render helper the file already uses, e.g. with a router wrapper, if it has one.)

In `frontend/src/components/layout/Footer.test.tsx` add:

```tsx
  it('names the sources of prices and renewable share', () => {
    render(<Footer />);
    expect(screen.getByRole('link', { name: 'Energy-Charts' })).toHaveAttribute('href', 'https://www.energy-charts.info');
    expect(screen.getByText(/SMARD\.de/)).toBeInTheDocument();
  });
```

In the About page test add an expectation for the text `Erneuerbaren-Anteil im Netz 50 %, Börsenpreis 30 %, Solarprognose 20 %` (rendered with `formatPercent`; adapt the expected string to what `formatPercent` produces, e.g. `50 %`).

Run: `cd frontend && npx vitest run src/pages src/components/layout`
Expected: the new tests FAIL.

- [ ] **Step 2: Implement the page integration**

`frontend/src/pages/HomePage.tsx`: import `BestTimes` type and `BestTimesCard`; add

```tsx
  const bestTimes = useApi<BestTimes>('/api/best-times', POLL_MS);
```

and directly after the `GreenHint` line:

```tsx
      <div className="container-page mt-8">
        {bestTimes.status === 'ok' ? (
          <BestTimesCard bestTimes={bestTimes.data} />
        ) : (
          <Placeholder state={bestTimes.status} label="Beste Zeit für Strom" />
        )}
      </div>
```

`frontend/src/components/layout/Footer.tsx`: new `<li>` after the irradiance entry:

```tsx
            <li>
              Börsenstrompreise: Bundesnetzagentur | SMARD.de, CC BY 4.0; Erneuerbaren-Anteil: Fraunhofer ISE, CC BY 4.0; beides über{' '}
              <a className="underline hover:text-white" href="https://www.energy-charts.info">Energy-Charts</a>
            </li>
```

`frontend/src/pages/AboutPage.tsx`: new `<li>` after the „Jetzt grün laden“ item:

```tsx
          <li>
            „Beste Zeit für Strom“ bewertet jede Stunde nach Erneuerbaren-Anteil im Netz{' '}
            {formatPercent(meta.data.assumptions.bestTimes.weightRenewable)}, Börsenpreis{' '}
            {formatPercent(meta.data.assumptions.bestTimes.weightPrice)}, Solarprognose{' '}
            {formatPercent(meta.data.assumptions.bestTimes.weightPv)} und empfiehlt pro Tag die besten{' '}
            {meta.data.assumptions.bestTimes.windowHours} zusammenhängenden Stunden. Das ist eine Schätzung, keine
            Tarifberatung; der Börsenpreis enthält keine Steuern, Umlagen und Netzentgelte.
          </li>
```

Run: `cd frontend && npx vitest run && npx tsc --noEmit`
Expected: all pass.

- [ ] **Step 3: Update the docs**

`docs/DESIGN.md`:
- In „Seitenaufbau (Startseite)“ after item 4 add: `4b. **Beste Zeit für Strom**: Karte mit „Heute“ und „Morgen“, je Fenster als Text und Stundenband (Stufen `score-1` bis `score-5`, Fenster umrandet, vergangene Stunden abgeschwächt, Stunden ohne Daten schraffiert), Tabelle zum Aufklappen`
- In the token table add rows for `score-1` … `score-5` with the light/dark values chosen in Task 7 (or the `color-mix` formula if kept).

`docs/PLAN.md`: tick the „Beste Zeit für Strom“ checkbox and append „(umgesetzt am <Datum>, Entwurf: `docs/superpowers/specs/2026-12-18-best-times-design.md`)“.

- [ ] **Step 4: Commit**

```bash
git add frontend/src/pages frontend/src/components/layout docs/DESIGN.md docs/PLAN.md
git commit -m "feat(frontend): show the best times on the home page and name the sources"
```

---

### Task 9: Full verification

- [ ] **Step 1: Run every gate the CI runs**

```bash
vendor/bin/mago lint && vendor/bin/mago format --dry-run && vendor/bin/mago analyze
DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' make coverage LOCAL=1
cd frontend && npx tsc --noEmit && npx vitest run --coverage
```

Expected: no new mago warnings, backend line coverage ≥ 80 %, frontend coverage ≥ 80 %, all tests green.

- [ ] **Step 2: Hand over to the user**

The sandbox cannot push and cannot reach Energy-Charts. Tell the user:
- push, wait for the deploy (the migration runs via `/api/internal/migrate`)
- after the next cron run: `SELECT LEFT(message, 200) FROM import_run WHERE type = 'irradiance' ORDER BY started_at DESC LIMIT 1;` should end with `, grid signals updated`
- after 13–14 Uhr local: `/api/best-times` should show tomorrow with `"pending": false`
