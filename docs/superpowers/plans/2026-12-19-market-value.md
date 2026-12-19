# Sonnenstrom am Strommarkt – Umsetzungsplan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Geschätzten Marktwert des Sonnenstroms und negative Strompreise pro Tag berechnen, als `GET /api/market` ausliefern und als Karte unter „Beste Zeit für Strom“ zeigen.

**Architecture:** Ein reiner `MarketDayCalculator` rechnet aus Viertelstunden-Erzeugung (`generation_estimate`) und Day-Ahead-Preis (`grid_signal`) die Kennzahlen eines Tages. Der `MarketDayUpdater` läuft im 15-Minuten-Cron nach dem `GridSignalUpdater` und schreibt heute und zwei Vortage per Upsert in `market_day`. Der `MarketProvider` baut daraus Tages- und Monatswerte für den Endpoint, das Frontend zeigt sie in einer nachgeladenen Recharts-Karte.

**Tech Stack:** Symfony 8, PHP 8.5, Doctrine (MariaDB), PHPUnit 13, Mago; React 19, TypeScript strict, Tailwind 4, Recharts, Vitest.

**Spec:** `docs/superpowers/specs/2026-12-19-market-value-design.md`

## Global Constraints

- UI-Texte und Doku auf Deutsch, Code, Bezeichner und Commits auf Englisch.
- Commits nach Conventional Commits, Scopes aus `CLAUDE.md` (`api`, `estimation`, `frontend`, `ui` …), keine `Co-Authored-By`-Zeile.
- Vor jedem Commit: `vendor/bin/mago lint`, `vendor/bin/mago format`, `vendor/bin/mago analyze`; im Frontend `npx tsc --noEmit`, kein `any`.
- Testabdeckung Backend und Frontend je mindestens 80 %.
- Externe HTTP-Calls in Tests immer mocken (`EstimationTestCase` erledigt das).
- Zeitstempel in der DB sind UTC in zonenlosen `DATETIME`-Spalten; lokale Tage über `App\Api\LocalTime` (Europe/Berlin).
- Wortwahl im UI: „erzeugt“, nie „eingespeist“.
- Öffentliche Endpoints mit `#[Cache(maxage: 300, public: true)]` und `self::json()` (behält `0.0` als Float).
- Konfiguration: `app.market.min_priced_share: 0.95`, `app.market.recompute_days: 2`.

Befehle: Lokal laufen sie über Docker (`make test`, `make lint`, `make analyze`, `make npm-test`, `make typecheck`). Ohne Docker direkt: `bin/phpunit`, `vendor/bin/mago …`, im Ordner `frontend/` `npx vitest --run …` und `npx tsc --noEmit`. Funktionale Tests brauchen die Test-Datenbank.

## Review Focus

1. **Zeitumstellung:** Ein lokaler Tag mit 23 oder 25 Stunden muss 92 bzw. 100 Viertelstunden zählen, nicht 96 → Test in Task 1 (`testDaylightSavingDayCountsAllQuarterHours`).
2. **Heute vor dem ersten Preis bzw. nachts:** Vor Sonnenaufgang ist die Erzeugung 0; `pricedShare` muss 1,0 sein, nicht Division durch null → Test in Task 1 (`testNoGenerationGivesFullPricedShare`).
3. **Tag älter als die 7-Tage-Aufbewahrung von `grid_signal`:** Neuberechnung ohne Preise darf einen fertigen Tag nicht mit Nullen überschreiben → Test in Task 3 (`testDayWithoutPricesIsNotOverwritten`).
4. **Monatsgrenze:** `days` enthält nur den laufenden Monat, der Vormonat erscheint nur in `months` → Test in Task 4 (`testDaysCoverTheCurrentMonthAndMonthsTheLastYear`).
5. **Erster Tag nach dem Go-live (nur ein Monat Daten):** Umschalter „Monat | Jahr“ ist versteckt, Karte zeigt trotzdem Kennzahlen und Tagesbalken → Test in Task 5 (`hides the year toggle with only one month`).

---

### Task 1: MarketDayCalculator

**Files:**
- Create: `src/Market/MarketDayFigures.php`
- Create: `src/Market/MarketDayCalculator.php`
- Test: `tests/Unit/Market/MarketDayCalculatorTest.php`

**Interfaces:**
- Consumes: nichts.
- Produces:
  - `App\Market\MarketDayFigures` (readonly): `float $energyKwh`, `float $valueEur`, `int $negativeQuarterHours`, `float $negativeEnergyKwh`, `float $pricedShare`, `int $pricedQuarterHours`
  - `App\Market\MarketDayCalculator::calculate(array<int, float> $kw, array<int, float|null> $prices): MarketDayFigures` (static, Schlüssel = Unix-Zeitstempel der Viertelstunde)

- [ ] **Step 1: Write the failing test**

`tests/Unit/Market/MarketDayCalculatorTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Market;

use App\Market\MarketDayCalculator;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class MarketDayCalculatorTest extends TestCase
{
    private const int QUARTER = 900;

    private static function at(string $utc): int
    {
        return new DateTimeImmutable($utc . ' UTC')->getTimestamp();
    }

    public function testSumsEnergyAndValue(): void
    {
        $start = self::at('2026-12-19 11:00');
        // 400 kW for 15 minutes = 100 kWh; 100 kWh × 80 €/MWh = 8 €
        $kw = [$start => 400.0, $start + self::QUARTER => 800.0];
        $prices = [$start => 80.0, $start + self::QUARTER => 100.0];

        $figures = MarketDayCalculator::calculate($kw, $prices);

        static::assertEqualsWithDelta(300.0, $figures->energyKwh, 1e-9);
        static::assertEqualsWithDelta(8.0 + 20.0, $figures->valueEur, 1e-9);
        static::assertSame(0, $figures->negativeQuarterHours);
        static::assertSame(0.0, $figures->negativeEnergyKwh);
        static::assertSame(1.0, $figures->pricedShare);
        static::assertSame(2, $figures->pricedQuarterHours);
    }

    public function testNegativePricesLowerTheValue(): void
    {
        $start = self::at('2026-12-19 11:00');
        $kw = [$start => 400.0, $start + self::QUARTER => 400.0];
        $prices = [$start => 80.0, $start + self::QUARTER => -20.0];

        $figures = MarketDayCalculator::calculate($kw, $prices);

        // 100 kWh × 80 €/MWh − 100 kWh × 20 €/MWh
        static::assertEqualsWithDelta(6.0, $figures->valueEur, 1e-9);
        static::assertSame(1, $figures->negativeQuarterHours);
        static::assertEqualsWithDelta(100.0, $figures->negativeEnergyKwh, 1e-9);
    }

    public function testNegativeQuarterHoursCountWithoutGeneration(): void
    {
        $start = self::at('2026-12-19 02:00');
        $figures = MarketDayCalculator::calculate([$start => 0.0], [$start => -1.0, $start + self::QUARTER => -5.0]);

        static::assertSame(2, $figures->negativeQuarterHours);
        static::assertSame(0.0, $figures->negativeEnergyKwh);
    }

    public function testQuarterHoursWithoutPriceDoNotCountTowardsTheValue(): void
    {
        $start = self::at('2026-12-19 11:00');
        $kw = [$start => 400.0, $start + self::QUARTER => 400.0, $start + (2 * self::QUARTER) => 400.0];
        $prices = [$start => 80.0, $start + self::QUARTER => null];

        $figures = MarketDayCalculator::calculate($kw, $prices);

        static::assertEqualsWithDelta(300.0, $figures->energyKwh, 1e-9);
        static::assertEqualsWithDelta(8.0, $figures->valueEur, 1e-9);
        static::assertEqualsWithDelta(1 / 3, $figures->pricedShare, 1e-9);
        static::assertSame(1, $figures->pricedQuarterHours);
    }

    public function testNoGenerationGivesFullPricedShare(): void
    {
        $start = self::at('2026-12-19 03:00');
        $figures = MarketDayCalculator::calculate([$start => 0.0], [$start => 90.0]);

        static::assertSame(0.0, $figures->energyKwh);
        static::assertSame(1.0, $figures->pricedShare);
    }

    public function testNothingAtAll(): void
    {
        $figures = MarketDayCalculator::calculate([], []);

        static::assertSame(0.0, $figures->valueEur);
        static::assertSame(0, $figures->pricedQuarterHours);
        static::assertSame(1.0, $figures->pricedShare);
    }

    public function testDaylightSavingDayCountsAllQuarterHours(): void
    {
        // 25.10.2026 local has 25 hours: 24.10. 22:00 UTC to 25.10. 23:00 UTC
        $from = self::at('2026-10-24 22:00');
        $prices = [];
        for ($timestamp = $from; $timestamp < self::at('2026-10-25 23:00'); $timestamp += self::QUARTER) {
            $prices[$timestamp] = -1.0;
        }

        static::assertSame(100, MarketDayCalculator::calculate([], $prices)->negativeQuarterHours);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `bin/phpunit tests/Unit/Market/MarketDayCalculatorTest.php`
Expected: FAIL, `Class "App\Market\MarketDayCalculator" not found`

- [ ] **Step 3: Write minimal implementation**

`src/Market/MarketDayFigures.php`:

```php
<?php

declare(strict_types=1);

namespace App\Market;

/**
 * Market figures of one local day, see MarketDayCalculator.
 */
final readonly class MarketDayFigures
{
    public function __construct(
        public float $energyKwh,
        public float $valueEur,
        public int $negativeQuarterHours,
        public float $negativeEnergyKwh,
        /** Share of the energy that has a price (0–1); 1.0 without any energy */
        public float $pricedShare,
        public int $pricedQuarterHours,
    ) {}
}
```

`src/Market/MarketDayCalculator.php`:

```php
<?php

declare(strict_types=1);

namespace App\Market;

/**
 * Estimated market value of the town's solar power: energy per quarter hour × day-ahead price. Pure logic, no I/O.
 */
final readonly class MarketDayCalculator
{
    private const float HOURS_PER_QUARTER = 0.25;

    /**
     * @param array<int, float> $kw estimated output per quarter hour, keyed by unix timestamp
     * @param array<int, float|null> $prices day-ahead price in €/MWh per quarter hour, keyed by unix timestamp
     */
    public static function calculate(array $kw, array $prices): MarketDayFigures
    {
        $energy = 0.0;
        $pricedEnergy = 0.0;
        $value = 0.0;
        $negativeEnergy = 0.0;
        foreach ($kw as $timestamp => $power) {
            $kwh = $power * self::HOURS_PER_QUARTER;
            $energy += $kwh;
            $price = $prices[$timestamp] ?? null;
            if (null === $price) {
                continue;
            }
            $pricedEnergy += $kwh;
            $value += ($kwh * $price) / 1000;
            if ($price < 0) {
                $negativeEnergy += $kwh;
            }
        }

        $priced = array_filter($prices, static fn(?float $price): bool => null !== $price);
        $negative = array_filter($priced, static fn(float $price): bool => $price < 0);

        return new MarketDayFigures(
            energyKwh: $energy,
            valueEur: $value,
            negativeQuarterHours: count($negative),
            negativeEnergyKwh: $negativeEnergy,
            pricedShare: $energy > 0 ? $pricedEnergy / $energy : 1.0,
            pricedQuarterHours: count($priced),
        );
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `bin/phpunit tests/Unit/Market/MarketDayCalculatorTest.php`
Expected: PASS (7 tests)

- [ ] **Step 5: Lint, format, analyze, commit**

```bash
vendor/bin/mago format && vendor/bin/mago lint && vendor/bin/mago analyze
git add src/Market tests/Unit/Market
git commit -m "feat(estimation): calculate the market value of a day"
```

---

### Task 2: MarketDay entity, repository, migration, config

**Files:**
- Create: `src/Entity/MarketDay.php`
- Create: `src/Repository/MarketDayRepository.php`
- Create: `src/Migrations/Version20261219100000.php`
- Modify: `config/packages/singoldstrom.yaml` (nach dem Block `app.best_times.*`)
- Test: `tests/Functional/Market/MarketDayRepositoryTest.php`

**Interfaces:**
- Consumes: `MarketDayFigures` aus Task 1.
- Produces:
  - `App\Entity\MarketDay`: `__construct(DateTimeImmutable $date, DateTimeImmutable $computedAt)`, `record(MarketDayFigures $figures, DateTimeImmutable $at): void`, Properties `date`, `energyKwh`, `valueEur`, `negativeQuarterHours`, `negativeEnergyKwh`, `pricedShare`, `computedAt` (alle `public private(set)`)
  - `App\Repository\MarketDayRepository::findFrom(DateTimeImmutable $from): list<MarketDay>` (aufsteigend nach Datum, `date >= from`)
  - `App\Repository\MarketDayRepository::findOneByDate(DateTimeImmutable $date): ?MarketDay`
  - `App\Repository\MarketDayRepository::findLatestComputedAt(): ?DateTimeImmutable`
  - Parameter `%app.market.min_priced_share%` (float), `%app.market.recompute_days%` (int)

- [ ] **Step 1: Write the failing test**

`tests/Functional/Market/MarketDayRepositoryTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Functional\Market;

use App\Entity\MarketDay;
use App\Market\MarketDayFigures;
use App\Repository\MarketDayRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class MarketDayRepositoryTest extends KernelTestCase
{
    private static function local(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('Europe/Berlin'));
    }

    private static function store(string $date, float $valueEur, string $computedAt): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);
        $day = new MarketDay(self::local($date), new DateTimeImmutable($computedAt));
        $day->record(new MarketDayFigures(1000.0, $valueEur, 4, 200.0, 1.0, 96), new DateTimeImmutable($computedAt));
        $em->persist($day);
        $em->flush();
        $em->clear();
    }

    private static function repository(): MarketDayRepository
    {
        $repository = static::getContainer()->get(MarketDayRepository::class);
        static::assertInstanceOf(MarketDayRepository::class, $repository);

        return $repository;
    }

    public function testFindsDaysFromADateInOrder(): void
    {
        static::bootKernel();
        self::store('2026-12-19', 30.0, '2026-12-19 10:00 UTC');
        self::store('2026-11-30', 10.0, '2026-12-01 00:15 UTC');
        self::store('2026-12-01', 20.0, '2026-12-02 00:15 UTC');

        $days = self::repository()->findFrom(self::local('2026-12-01'));

        static::assertSame(['2026-12-01', '2026-12-19'], array_map(
            static fn(MarketDay $day): string => $day->date->format('Y-m-d'),
            $days,
        ));
        static::assertSame(4, $days[0]->negativeQuarterHours);
    }

    public function testFindsOneDayAndTheLatestComputation(): void
    {
        static::bootKernel();
        self::store('2026-12-18', 20.0, '2026-12-19 00:15 UTC');
        self::store('2026-12-19', 30.0, '2026-12-19 10:00 UTC');

        static::assertSame(20.0, self::repository()->findOneByDate(self::local('2026-12-18'))?->valueEur);
        static::assertNull(self::repository()->findOneByDate(self::local('2026-12-17')));
        static::assertSame(
            '2026-12-19 10:00',
            self::repository()->findLatestComputedAt()?->format('Y-m-d H:i'),
        );
    }

    public function testEmptyTable(): void
    {
        static::bootKernel();

        static::assertNull(self::repository()->findLatestComputedAt());
        static::assertSame([], self::repository()->findFrom(self::local('2026-01-01')));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `bin/phpunit tests/Functional/Market/MarketDayRepositoryTest.php`
Expected: FAIL, `Class "App\Entity\MarketDay" not found`

- [ ] **Step 3: Write entity, repository, migration and config**

`src/Entity/MarketDay.php`:

```php
<?php

declare(strict_types=1);

namespace App\Entity;

use App\Market\MarketDayFigures;
use App\Repository\MarketDayRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Estimated market value of the town's solar power for one local calendar day (Europe/Berlin).
 */
#[ORM\Entity(repositoryClass: MarketDayRepository::class)]
#[ORM\Table(name: 'market_day')]
#[ORM\UniqueConstraint(name: 'uniq_market_day_date', columns: ['date'])]
class MarketDay
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $energyKwh = 0.0;

    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $valueEur = 0.0;

    #[ORM\Column(type: Types::INTEGER)]
    public private(set) int $negativeQuarterHours = 0;

    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $negativeEnergyKwh = 0.0;

    /** Share of the energy that has a price, 0–1 */
    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $pricedShare = 1.0;

    public function __construct(
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        public private(set) DateTimeImmutable $date,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public private(set) DateTimeImmutable $computedAt,
    ) {}

    public function record(MarketDayFigures $figures, DateTimeImmutable $at): void
    {
        $this->energyKwh = $figures->energyKwh;
        $this->valueEur = $figures->valueEur;
        $this->negativeQuarterHours = $figures->negativeQuarterHours;
        $this->negativeEnergyKwh = $figures->negativeEnergyKwh;
        $this->pricedShare = $figures->pricedShare;
        $this->computedAt = $at;
    }
}
```

`src/Repository/MarketDayRepository.php`:

```php
<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MarketDay;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Dates are local calendar days: pass the local date (Europe/Berlin), Doctrine stores only Y-m-d.
 *
 * @extends ServiceEntityRepository<MarketDay>
 */
class MarketDayRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MarketDay::class);
    }

    /**
     * @return list<MarketDay> ordered by date, from inclusive
     */
    public function findFrom(DateTimeImmutable $from): array
    {
        /** @var list<MarketDay> */
        return $this
            ->createQueryBuilder('d')
            ->where('d.date >= :from')
            ->setParameter('from', $from, Types::DATE_IMMUTABLE)
            ->orderBy('d.date', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOneByDate(DateTimeImmutable $date): ?MarketDay
    {
        /** @var MarketDay|null */
        return $this
            ->createQueryBuilder('d')
            ->where('d.date = :date')
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findLatestComputedAt(): ?DateTimeImmutable
    {
        /** @var MarketDay|null $latest */
        $latest = $this
            ->createQueryBuilder('d')
            ->orderBy('d.computedAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $latest?->computedAt;
    }
}
```

`src/Migrations/Version20261219100000.php`:

```php
<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Market value of the solar power per day';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');

        $this->addSql('CREATE TABLE market_day (id INT AUTO_INCREMENT NOT NULL, energy_kwh DOUBLE PRECISION NOT NULL, value_eur DOUBLE PRECISION NOT NULL, negative_quarter_hours INT NOT NULL, negative_energy_kwh DOUBLE PRECISION NOT NULL, priced_share DOUBLE PRECISION NOT NULL, date DATE NOT NULL, computed_at DATETIME NOT NULL, UNIQUE INDEX uniq_market_day_date (date), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE market_day');
    }
}
```

`config/packages/singoldstrom.yaml`, direkt nach `app.best_times.retention_days: 7` einfügen:

```yaml

    # Marktwert des Sonnenstroms: Tage, deren Erzeugung zu weniger als diesem Anteil einen Preis hat, gelten als
    # unvollständig
    app.market.min_priced_share: 0.95
    # Neu berechnet werden heute und so viele Vortage (die Satellitenkorrektur überschreibt die letzten 24–48 h)
    app.market.recompute_days: 2
```

- [ ] **Step 4: Run test and schema check**

Run: `bin/phpunit tests/Functional/Market/MarketDayRepositoryTest.php`
Expected: PASS (3 tests)

Run: `bin/console doctrine:migrations:migrate -n && bin/console doctrine:schema:validate`
Expected: `[OK] The database schema is in sync with the mapping files.`

- [ ] **Step 5: Lint, format, analyze, commit**

```bash
vendor/bin/mago format && vendor/bin/mago lint && vendor/bin/mago analyze
git add src/Entity/MarketDay.php src/Repository/MarketDayRepository.php src/Migrations/Version20261219100000.php config/packages/singoldstrom.yaml tests/Functional/Market
git commit -m "feat(estimation): store the market value per day"
```

---

### Task 3: MarketDayUpdater im Cron

**Files:**
- Create: `src/Market/MarketDayUpdater.php`
- Modify: `src/Estimation/IrradianceUpdater.php` (Konstruktor und `update()`, Zeilen 35–85)
- Modify: `tests/Functional/Internal/CronTest.php:272` (Meldung endet jetzt mit dem Marktwert-Teil)
- Test: `tests/Functional/Market/MarketDayUpdaterTest.php`

**Interfaces:**
- Consumes: `MarketDayCalculator::calculate()`, `MarketDay`, `MarketDayRepository::findOneByDate()` (Tasks 1–2); `GenerationEstimateRepository::findBetween()`, `GridSignalRepository::findBetween()`, `LocalTime::now()/today()/dayRange()`.
- Produces: `App\Market\MarketDayUpdater::update(): string` → `'market days updated'` oder `'market days failed: …'`.

- [ ] **Step 1: Write the failing test**

`tests/Functional/Market/MarketDayUpdaterTest.php`. Der Cron (`/api/internal/cron/irradiance`) füllt mit dem Fixture aus `EstimationTestCase` Erzeugung und Preise (120 €/MWh, 10–14 UTC 60 €/MWh für den 17. und 18.12.).

```php
<?php

declare(strict_types=1);

namespace App\Tests\Functional\Market;

use App\Entity\GenerationEstimate;
use App\Entity\GridSignal;
use App\Entity\MarketDay;
use App\Market\MarketDayFigures;
use App\Market\MarketDayUpdater;
use App\Repository\MarketDayRepository;
use App\Tests\Functional\EstimationTestCase;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;

final class MarketDayUpdaterTest extends EstimationTestCase
{
    private static function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    private static function repository(): MarketDayRepository
    {
        $repository = static::getContainer()->get(MarketDayRepository::class);
        static::assertInstanceOf(MarketDayRepository::class, $repository);

        return $repository;
    }

    private static function updater(): MarketDayUpdater
    {
        $updater = static::getContainer()->get(MarketDayUpdater::class);
        static::assertInstanceOf(MarketDayUpdater::class, $updater);

        return $updater;
    }

    private static function local(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('Europe/Berlin'));
    }

    public function testCronStoresTodayUntilNow(): void
    {
        static::mockTime(self::NOW); // 17.12. 12:00 local
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo();

        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseIsSuccessful();

        $today = self::repository()->findOneByDate(self::local('2026-12-17'));
        static::assertInstanceOf(MarketDay::class, $today);
        static::assertGreaterThan(0.0, $today->energyKwh);
        static::assertGreaterThan(0.0, $today->valueEur);
        static::assertSame(0, $today->negativeQuarterHours);
        static::assertSame(1.0, $today->pricedShare);
        // Only quarter hours that have begun: the forecast for the afternoon is not counted
        $expected = 0.0;
        foreach (self::em()->getRepository(GenerationEstimate::class)->findAll() as $estimate) {
            $timestamp = $estimate->timestamp;
            if ($timestamp >= new DateTimeImmutable('2026-12-16 23:00 UTC') && $timestamp < new DateTimeImmutable(self::NOW)) {
                $expected += $estimate->estimatedKw * 0.25;
            }
        }
        static::assertEqualsWithDelta($expected, $today->energyKwh, 1e-6);
        // 16. and 15.12. have no prices in the fixture and are skipped
        static::assertNull(self::repository()->findOneByDate(self::local('2026-12-16')));
    }

    public function testNegativePricesAreCounted(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo();
        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        self::em()
            ->createQuery('UPDATE ' . GridSignal::class . ' s SET s.priceEurMwh = -10 WHERE s.timestamp >= :from AND s.timestamp < :to')
            ->setParameter('from', new DateTimeImmutable('2026-12-17 10:00:00'))
            ->setParameter('to', new DateTimeImmutable('2026-12-17 11:00:00'))
            ->execute();

        static::assertSame('market days updated', self::updater()->update());

        self::em()->clear();
        $today = self::repository()->findOneByDate(self::local('2026-12-17'));
        static::assertInstanceOf(MarketDay::class, $today);
        static::assertSame(4, $today->negativeQuarterHours);
        static::assertGreaterThan(0.0, $today->negativeEnergyKwh);
    }

    public function testRecomputesTheDaysBeforeAndUpdatesInPlace(): void
    {
        static::mockTime('2026-12-18 11:00:00 UTC');
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo();
        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');

        static::assertInstanceOf(MarketDay::class, self::repository()->findOneByDate(self::local('2026-12-17')));
        static::assertInstanceOf(MarketDay::class, self::repository()->findOneByDate(self::local('2026-12-18')));

        self::updater()->update();
        static::assertSame(2, self::repository()->count());
    }

    public function testDayWithoutPricesIsNotOverwritten(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $stored = new MarketDay(self::local('2026-12-16'), new DateTimeImmutable('2026-12-17 00:15 UTC'));
        $stored->record(new MarketDayFigures(5000.0, 450.0, 0, 0.0, 1.0, 96), new DateTimeImmutable('2026-12-17 00:15 UTC'));
        self::em()->persist($stored);
        self::em()->flush();
        self::em()->clear();

        static::assertSame('market days updated', self::updater()->update());

        static::assertSame(450.0, self::repository()->findOneByDate(self::local('2026-12-16'))?->valueEur);
    }
}
```

In `tests/Functional/Internal/CronTest.php:272` die Zeile

```php
        static::assertStringEndsWith(', grid signals updated', (string) $run->message);
```

ersetzen durch

```php
        static::assertStringContainsString(', grid signals updated', (string) $run->message);
        static::assertStringEndsWith(', market days updated', (string) $run->message);
```

- [ ] **Step 2: Run test to verify it fails**

Run: `bin/phpunit tests/Functional/Market/MarketDayUpdaterTest.php tests/Functional/Internal/CronTest.php`
Expected: FAIL, `Class "App\Market\MarketDayUpdater" not found` bzw. `market days updated` fehlt

- [ ] **Step 3: Write the updater and wire it into the cron**

`src/Market/MarketDayUpdater.php`:

```php
<?php

declare(strict_types=1);

namespace App\Market;

use App\Api\LocalTime;
use App\Entity\MarketDay;
use App\Repository\GenerationEstimateRepository;
use App\Repository\GridSignalRepository;
use App\Repository\MarketDayRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Runs inside the 15-minute irradiance cron: recomputes today (until now) and the recompute_days days before, because
 * the satellite correction rewrites the last 24–48 hours. Days without any price are skipped, so a finished day is not
 * overwritten once its prices have left grid_signal.
 */
final readonly class MarketDayUpdater
{
    public function __construct(
        private GenerationEstimateRepository $estimates,
        private GridSignalRepository $signals,
        private MarketDayRepository $days,
        private EntityManagerInterface $entityManager,
        private LocalTime $time,
        #[Autowire('%app.market.recompute_days%')]
        private int $recomputeDays,
    ) {}

    /**
     * @return string suffix for the run message
     */
    public function update(): string
    {
        try {
            $this->recompute();
        } catch (DbalException|RuntimeException $exception) {
            return 'market days failed: ' . $exception->getMessage();
        }

        return 'market days updated';
    }

    private function recompute(): void
    {
        $now = $this->time->now()->setTimezone(new DateTimeZone('UTC'));
        $today = $this->time->today();
        for ($offset = $this->recomputeDays; $offset >= 0; --$offset) {
            $day = $today->modify(sprintf('-%d days', $offset));
            [$from, $to] = $this->time->dayRange($day);
            // Today: only quarter hours that have begun (estimated actual output, no forecast)
            $until = $to > $now ? $now : $to;
            $figures = MarketDayCalculator::calculate($this->output($from, $until), $this->prices($from, $until));
            if (0 === $figures->pricedQuarterHours) {
                continue;
            }

            $marketDay = $this->days->findOneByDate($day);
            if (null === $marketDay) {
                $marketDay = new MarketDay($day, $now);
                $this->entityManager->persist($marketDay);
            }
            $marketDay->record($figures, $now);
        }

        $this->entityManager->flush();
    }

    /**
     * @return array<int, float>
     */
    private function output(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $output = [];
        foreach ($this->estimates->findBetween($from, $to) as $estimate) {
            $output[$estimate->timestamp->getTimestamp()] = $estimate->estimatedKw;
        }

        return $output;
    }

    /**
     * @return array<int, float|null>
     */
    private function prices(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $prices = [];
        foreach ($this->signals->findBetween($from, $to) as $signal) {
            $prices[$signal->timestamp->getTimestamp()] = $signal->priceEurMwh;
        }

        return $prices;
    }
}
```

In `src/Estimation/IrradianceUpdater.php`:

1. `use App\Market\MarketDayUpdater;` zu den Imports.
2. Konstruktor: nach `private GridSignalUpdater $grid,` einfügen:

```php
        private MarketDayUpdater $market,
```

3. In `update()` den Block

```php
        // Grid signals do not depend on the irradiance: fetched even if Open-Meteo failed, and never fail the run
        $grid = $this->grid->updateIfDue();
        $suffix = '' === $grid ? '' : ', ' . $grid;
```

ersetzen durch

```php
        // Grid signals do not depend on the irradiance: fetched even if Open-Meteo failed, and never fail the run
        $grid = $this->grid->updateIfDue();
        $suffix = '' === $grid ? '' : ', ' . $grid;
        // Market value after the grid signals, so new prices count at once; it never fails the run either
        $suffix .= ', ' . $this->market->update();
```

Danach alle Tests suchen, die die Meldung exakt vergleichen: `grep -rn "message" tests/Functional/Internal/CronTest.php tests/Functional/Estimation 2>/dev/null | grep -n "assertSame"`. Jede `assertSame`-Prüfung auf die ganze Meldung um `, market days updated` am Ende ergänzen.

- [ ] **Step 4: Run tests to verify they pass**

Run: `bin/phpunit tests/Functional/Market tests/Functional/Internal tests/Functional/Grid`
Expected: PASS

- [ ] **Step 5: Lint, format, analyze, commit**

```bash
vendor/bin/mago format && vendor/bin/mago lint && vendor/bin/mago analyze
git add src/Market/MarketDayUpdater.php src/Estimation/IrradianceUpdater.php tests/Functional/Market tests/Functional/Internal
git commit -m "feat(estimation): update the market value in the irradiance cron"
```

---

### Task 4: Endpoint `GET /api/market` und Meta

**Files:**
- Create: `src/Market/MarketProvider.php`
- Modify: `src/Controller/Api/DashboardController.php` (Konstruktor, neue Action am Ende)
- Modify: `src/Api/MetaProvider.php` (Konstruktor-Parameter nach `$bestTimesWindowHours`, Array `assumptions` nach `bestTimes`)
- Test: `tests/Functional/Api/MarketApiTest.php`
- Modify: `tests/Functional/Api/DashboardApiTest.php` (Meta-Test um `market` ergänzen)

**Interfaces:**
- Consumes: `MarketDayRepository::findFrom()/findLatestComputedAt()`, `MarketDay`, `MarketDayFigures`, `LocalTime`.
- Produces: JSON wie in der Spec, `GET /api/meta` → `assumptions.market.minPricedShare` (float). `MarketProvider::ATTRIBUTION` (string).

- [ ] **Step 1: Write the failing test**

`tests/Functional/Api/MarketApiTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\MarketDay;
use App\Market\MarketDayFigures;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class MarketApiTest extends WebTestCase
{
    use ClockSensitiveTrait;

    /**
     * @return array<string, mixed>
     */
    private static function fetch(KernelBrowser $client): array
    {
        $client->request('GET', '/api/market');
        static::assertResponseIsSuccessful();

        /** @var array<string, mixed> */
        return json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    private static function store(string $date, float $valueEur, int $negativeQuarterHours = 0, float $pricedShare = 1.0): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);
        $computedAt = new DateTimeImmutable('2026-12-19 09:15 UTC');
        $day = new MarketDay(new DateTimeImmutable($date, new DateTimeZone('Europe/Berlin')), $computedAt);
        $day->record(new MarketDayFigures(10_000.0, $valueEur, $negativeQuarterHours, 1234.56, $pricedShare, 96), $computedAt);
        $em->persist($day);
        $em->flush();
    }

    public function testEmpty(): void
    {
        static::mockTime('2026-12-19 10:00:00 UTC');
        $client = static::createClient();

        $data = self::fetch($client);
        static::assertResponseHeaderSame('Cache-Control', 'max-age=300, public');
        static::assertNull($data['today']);
        static::assertSame([], $data['days']);
        static::assertSame([], $data['months']);
        static::assertNull($data['updatedAt']);
        static::assertStringContainsString('SMARD.de', (string) $data['attribution']);
    }

    public function testTodayIsRunningAndPastDaysAreComplete(): void
    {
        static::mockTime('2026-12-19 10:00:00 UTC');
        $client = static::createClient();
        self::store('2026-12-18', 1020.456, 6);
        self::store('2026-12-19', 452.1);

        $data = self::fetch($client);

        static::assertSame([
            'date' => '2026-12-19',
            'complete' => false,
            'energyKwh' => 10000.0,
            'valueEur' => 452.1,
            'negativeHours' => 0.0,
            'negativeEnergyKwh' => 1234.6,
            'pricedShare' => 1.0,
        ], $data['today']);
        /** @var list<array<string, mixed>> $days */
        $days = $data['days'];
        static::assertSame('2026-12-18', $days[0]['date']);
        static::assertTrue($days[0]['complete']);
        static::assertSame(1020.46, $days[0]['valueEur']);
        static::assertSame(1.5, $days[0]['negativeHours']);
        static::assertSame('2026-12-19T10:15:00+01:00', $data['updatedAt']);
    }

    public function testDayWithMissingPricesIsIncomplete(): void
    {
        static::mockTime('2026-12-19 10:00:00 UTC');
        $client = static::createClient();
        self::store('2026-12-18', 900.0, pricedShare: 0.9);

        /** @var list<array<string, mixed>> $days */
        $days = self::fetch($client)['days'];
        static::assertFalse($days[0]['complete']);
    }

    public function testDaysCoverTheCurrentMonthAndMonthsTheLastYear(): void
    {
        static::mockTime('2026-12-19 10:00:00 UTC');
        $client = static::createClient();
        self::store('2025-12-31', 1.0); // older than 12 months: left out
        self::store('2026-11-30', 100.0, 4);
        self::store('2026-11-29', 50.0);
        self::store('2026-12-01', 200.0);

        $data = self::fetch($client);

        /** @var list<array<string, mixed>> $days */
        $days = $data['days'];
        static::assertSame(['2026-12-01'], array_column($days, 'date'));
        static::assertSame([
            ['month' => '2026-11', 'energyKwh' => 20000.0, 'valueEur' => 150.0, 'negativeHours' => 1.0, 'negativeEnergyKwh' => 2469.1, 'days' => 2],
            ['month' => '2026-12', 'energyKwh' => 10000.0, 'valueEur' => 200.0, 'negativeHours' => 0.0, 'negativeEnergyKwh' => 1234.6, 'days' => 1],
        ], $data['months']);
    }
}
```

In `tests/Functional/Api/DashboardApiTest.php` im bestehenden Meta-Test neben der Prüfung von `bestTimes` ergänzen:

```php
        static::assertSame(['minPricedShare' => 0.95], $data['assumptions']['market']);
```

(Die Variable heißt im bestehenden Test womöglich anders; den Zugriff an die dortige Struktur anpassen, die Prüfung bleibt gleich.)

- [ ] **Step 2: Run test to verify it fails**

Run: `bin/phpunit tests/Functional/Api/MarketApiTest.php`
Expected: FAIL, HTTP 404 für `/api/market`

- [ ] **Step 3: Write provider, action and meta**

`src/Market/MarketProvider.php`:

```php
<?php

declare(strict_types=1);

namespace App\Market;

use App\Api\LocalTime;
use App\Entity\MarketDay;
use App\Repository\MarketDayRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Response of GET /api/market: today so far, every day of the current month and the last 12 months.
 */
final readonly class MarketProvider
{
    public const string ATTRIBUTION = 'Börsenstrompreise: Bundesnetzagentur | SMARD.de (CC BY 4.0) via Energy-Charts';

    public function __construct(
        private MarketDayRepository $days,
        private LocalTime $time,
        #[Autowire('%app.market.min_priced_share%')]
        private float $minPricedShare,
    ) {}

    /**
     * @return array{today: ?array<string, mixed>, days: list<array<string, mixed>>, months: list<array<string, mixed>>, updatedAt: ?string, attribution: string}
     */
    public function market(): array
    {
        $today = $this->time->today();
        $monthStart = $today->modify('first day of this month');
        $todayKey = $today->format('Y-m-d');

        $todayEntry = null;
        $days = [];
        /** @var array<string, array{month: string, energyKwh: float, valueEur: float, negativeQuarterHours: int, negativeEnergyKwh: float, days: int}> $months */
        $months = [];
        foreach ($this->days->findFrom($monthStart->modify('-11 months')) as $day) {
            $key = $day->date->format('Y-m-d');
            $entry = $this->day($day, $key < $todayKey);
            if ($key === $todayKey) {
                $todayEntry = $entry;
            }
            if ($key >= $monthStart->format('Y-m-d')) {
                $days[] = $entry;
            }

            $month = $day->date->format('Y-m');
            $months[$month] ??= ['month' => $month, 'energyKwh' => 0.0, 'valueEur' => 0.0, 'negativeQuarterHours' => 0, 'negativeEnergyKwh' => 0.0, 'days' => 0];
            $months[$month]['energyKwh'] += $day->energyKwh;
            $months[$month]['valueEur'] += $day->valueEur;
            $months[$month]['negativeQuarterHours'] += $day->negativeQuarterHours;
            $months[$month]['negativeEnergyKwh'] += $day->negativeEnergyKwh;
            ++$months[$month]['days'];
        }

        $latest = $this->days->findLatestComputedAt();

        return [
            'today' => $todayEntry,
            'days' => $days,
            'months' => array_values(array_map(static fn(array $month): array => [
                'month' => $month['month'],
                'energyKwh' => round($month['energyKwh'], 1),
                'valueEur' => round($month['valueEur'], 2),
                'negativeHours' => $month['negativeQuarterHours'] / 4.0,
                'negativeEnergyKwh' => round($month['negativeEnergyKwh'], 1),
                'days' => $month['days'],
            ], $months)),
            'updatedAt' => null === $latest ? null : $this->time->format($latest),
            'attribution' => self::ATTRIBUTION,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function day(MarketDay $day, bool $past): array
    {
        return [
            'date' => $day->date->format('Y-m-d'),
            'complete' => $past && $day->pricedShare >= $this->minPricedShare,
            'energyKwh' => round($day->energyKwh, 1),
            'valueEur' => round($day->valueEur, 2),
            'negativeHours' => $day->negativeQuarterHours / 4.0,
            'negativeEnergyKwh' => round($day->negativeEnergyKwh, 1),
            'pricedShare' => round($day->pricedShare, 3),
        ];
    }
}
```

`/ 4.0` statt `/ 4`: So bleibt der Wert ein Float, und JSON liefert `1.0` statt `1`.

`src/Controller/Api/DashboardController.php`:
- `use App\Market\MarketProvider;` zu den Imports
- Konstruktor nach `private BestTimesProvider $bestTimes,`: `private MarketProvider $market,`
- Neue Action am Ende der Klasse:

```php
    #[Route('/api/market', name: 'api_market', methods: ['GET'])]
    #[Cache(maxage: 300, public: true)]
    public function market(): JsonResponse
    {
        return self::json($this->market->market());
    }
```

`src/Api/MetaProvider.php`:
- Konstruktor nach `private int $bestTimesWindowHours,`:

```php
        #[Autowire('%app.market.min_priced_share%')]
        private float $marketMinPricedShare,
```

- Im Array `assumptions` nach dem Block `'bestTimes' => [...]`:

```php
                'market' => [
                    'minPricedShare' => $this->marketMinPricedShare,
                ],
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `bin/phpunit tests/Functional/Api`
Expected: PASS

- [ ] **Step 5: Lint, format, analyze, commit**

```bash
vendor/bin/mago format && vendor/bin/mago lint && vendor/bin/mago analyze
git add src/Market/MarketProvider.php src/Controller/Api/DashboardController.php src/Api/MetaProvider.php tests/Functional/Api
git commit -m "feat(api): add the market value endpoint"
```

---

### Task 5: Frontend-Karte „Sonnenstrom am Strommarkt“

**Files:**
- Modify: `frontend/src/api/types.ts` (neue Typen, `Meta.assumptions.market`)
- Modify: `frontend/src/lib/format.ts` (`formatEuro`, `formatDuration`)
- Modify: `frontend/src/lib/format.test.ts`
- Modify: `frontend/src/test/fixtures.ts` (`market`, `meta.assumptions.market`, `API['/api/market']`)
- Create: `frontend/src/components/dashboard/MarketCard.tsx`
- Create: `frontend/src/components/dashboard/MarketCard.test.tsx`
- Modify: `frontend/src/pages/HomePage.tsx`
- Modify: `frontend/src/pages/HomePage.test.tsx`

**Interfaces:**
- Consumes: `GET /api/market` (Task 4), `useThemeColors()` (`sun`, `bar`, `line`, `muted`, `text`, `surface`), `ChartTable`, `Placeholder`.
- Produces: `MarketCard({ market }: { market: Market })`, Typen `MarketDay`, `MarketMonth`, `Market`; `formatEuro(value: number): string`, `formatDuration(hours: number): string`.

- [ ] **Step 1: Types, format helpers and fixtures**

`frontend/src/api/types.ts`, am Ende anfügen:

```ts
export interface MarketDay {
  date: string;
  complete: boolean;
  energyKwh: number;
  valueEur: number;
  negativeHours: number;
  negativeEnergyKwh: number;
  pricedShare: number;
}

export interface MarketMonth {
  month: string;
  energyKwh: number;
  valueEur: number;
  negativeHours: number;
  negativeEnergyKwh: number;
  days: number;
}

export interface Market {
  today: MarketDay | null;
  days: MarketDay[];
  months: MarketMonth[];
  updatedAt: string | null;
  attribution: string;
}
```

In `Meta.assumptions` nach `bestTimes: …;` ergänzen:

```ts
    market: { minPricedShare: number };
```

Test zuerst, `frontend/src/lib/format.test.ts` ergänzen:

```ts
describe('formatEuro', () => {
  it('rounds to whole euros', () => {
    expect(formatEuro(452.1)).toBe('452 €');
    expect(formatEuro(12345.6)).toBe('12.346 €');
  });
});

describe('formatDuration', () => {
  it('names hours and minutes', () => {
    expect(formatDuration(4)).toBe('4 Stunden');
    expect(formatDuration(1)).toBe('1 Stunde');
    expect(formatDuration(1.25)).toBe('1 Stunde 15 Minuten');
    expect(formatDuration(0.75)).toBe('45 Minuten');
    expect(formatDuration(0)).toBe('0 Stunden');
  });
});
```

(`formatEuro` und `formatDuration` in den Import der Datei aufnehmen.)

Run: `cd frontend && npx vitest --run src/lib/format.test.ts` → FAIL (`formatEuro` fehlt).

`frontend/src/lib/format.ts`, anfügen:

```ts
/** Euro ohne Nachkommastellen: „12.346 €“ */
export function formatEuro(value: number): string {
  return `${formatNumber(value)} €`;
}

/** Dauer aus Viertelstunden: „4 Stunden“, „1 Stunde 15 Minuten“, „45 Minuten“ */
export function formatDuration(hours: number): string {
  const whole = Math.floor(hours);
  const minutes = Math.round((hours - whole) * 60);
  const hourText = `${whole} ${whole === 1 ? 'Stunde' : 'Stunden'}`;
  if (minutes === 0) {
    return hourText;
  }
  return whole === 0 ? `${minutes} Minuten` : `${hourText} ${minutes} Minuten`;
}
```

Run: `cd frontend && npx vitest --run src/lib/format.test.ts` → PASS.

`frontend/src/test/fixtures.ts`: `Market` in den Typ-Import aufnehmen, in `meta.assumptions` nach `bestTimes` die Zeile `market: { minPricedShare: 0.95 },` einfügen und vor `export const API` anfügen:

```ts
const marketDay = (date: string, valueEur: number, negativeHours = 0, complete = true): MarketDay => ({
  date,
  complete,
  energyKwh: 10_000,
  valueEur,
  negativeHours,
  negativeEnergyKwh: negativeHours > 0 ? 6200 : 0,
  pricedShare: complete ? 1 : 0.9,
});

export const market: Market = {
  today: marketDay('2026-12-17', 452.1, 4, false),
  days: [marketDay('2026-12-15', 980), marketDay('2026-12-16', 700, 0, false), marketDay('2026-12-17', 452.1, 4, false)],
  months: [{ month: '2026-12', energyKwh: 30_000, valueEur: 2132.1, negativeHours: 4, negativeEnergyKwh: 6200, days: 3 }],
  updatedAt: '2026-12-17T12:00:00+01:00',
  attribution: 'Börsenstrompreise: Bundesnetzagentur | SMARD.de (CC BY 4.0) via Energy-Charts',
};
```

(`MarketDay` ebenfalls importieren.) Im Objekt `API` die Zeile `'/api/market': market,` ergänzen.

- [ ] **Step 2: Write the failing component test**

`frontend/src/components/dashboard/MarketCard.test.tsx`:

```tsx
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { market } from '../../test/fixtures';
import { MarketCard } from './MarketCard';

describe('MarketCard', () => {
  it('shows the value so far and the negative prices of today', () => {
    render(<MarketCard market={market} />);

    expect(screen.getByRole('heading', { name: 'Sonnenstrom am Strommarkt' })).toBeInTheDocument();
    expect(screen.getByTestId('market-value')).toHaveTextContent('≈ 452 €');
    expect(screen.getByText('bei 10,0 MWh geschätzter Erzeugung')).toBeInTheDocument();
    expect(screen.getByTestId('market-negative')).toHaveTextContent('4 Stunden');
    expect(screen.getByText('dabei 6,2 MWh erzeugt')).toBeInTheDocument();
    expect(screen.getByText(/Nicht die tatsächliche Vergütung/)).toBeInTheDocument();
  });

  it('says so when today has no negative prices', () => {
    render(<MarketCard market={{ ...market, today: { ...market.today!, negativeHours: 0, negativeEnergyKwh: 0 } }} />);

    expect(screen.getByText('Heute keine negativen Preise')).toBeInTheDocument();
  });

  it('labels the daily bars and marks today as running', () => {
    render(<MarketCard market={market} />);

    expect(screen.getByRole('img', { name: /Marktwert pro Tag im Dezember 2026/ })).toBeInTheDocument();
    expect(screen.getByRole('cell', { name: '17.12. (läuft noch)' })).toBeInTheDocument();
    expect(screen.getByRole('cell', { name: '16.12. (unvollständig)' })).toBeInTheDocument();
  });

  it('hides the year toggle with only one month', () => {
    render(<MarketCard market={market} />);

    expect(screen.queryByRole('button', { name: 'Jahr' })).not.toBeInTheDocument();
  });

  it('switches to months when there are at least two', async () => {
    const months = [{ ...market.months[0]!, month: '2026-11', valueEur: 5000 }, market.months[0]!];
    render(<MarketCard market={{ ...market, months }} />);

    await userEvent.click(screen.getByRole('button', { name: 'Jahr' }));
    expect(screen.getByRole('button', { name: 'Jahr' })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByRole('img', { name: /Marktwert pro Monat/ })).toBeInTheDocument();
    expect(screen.getByRole('cell', { name: 'November 2026' })).toBeInTheDocument();
  });

  it('copes without today', () => {
    render(<MarketCard market={{ ...market, today: null }} />);

    expect(screen.getByTestId('market-value')).toHaveTextContent('–');
  });

  it('explains negative prices on request', async () => {
    render(<MarketCard market={market} />);

    await userEvent.click(screen.getByText('Was bedeuten negative Strompreise?'));
    expect(screen.getByText(/Mittag/)).toBeVisible();
  });
});
```

Run: `cd frontend && npx vitest --run src/components/dashboard/MarketCard.test.tsx`
Expected: FAIL, `Failed to resolve import "./MarketCard"`

- [ ] **Step 3: Write the component**

Farben: Wie beim Ausbau-Chart (`docs/DESIGN.md`, Punkt 5) sind abgeschlossene Tage `bar`, der laufende Tag `sun`; unvollständige Tage schraffiert mit `line`. Keine neuen Tokens. Vorher mit dem dataviz-Skill prüfen, dass `bar` und `sun` auf `surface` in hell und dunkel genug Kontrast haben (≥ 3:1 für Grafikelemente); falls nicht, Token in `frontend/src/styles/app.css` und `docs/DESIGN.md` anpassen.

`frontend/src/components/dashboard/MarketCard.tsx`:

```tsx
import { useState } from 'react';
import { Bar, BarChart, CartesianGrid, Cell, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import type { Market, MarketDay, MarketMonth } from '../../api/types';
import { useThemeColors } from '../../hooks/useThemeColors';
import { formatDuration, formatEnergy, formatEuro, formatNumber } from '../../lib/format';
import { ChartTable } from './ChartTable';

type Mode = 'month' | 'year';

interface Row {
  key: string;
  label: string;
  tableLabel: string;
  valueEur: number;
  energyKwh: number;
  negativeHours: number;
  state: 'complete' | 'running' | 'incomplete';
}

const monthName = (isoMonth: string): string =>
  new Date(`${isoMonth}-01T12:00:00`).toLocaleDateString('de-DE', { month: 'long', year: 'numeric' });

const centsPerKwh = (row: Row): string => (row.energyKwh > 0 ? `${formatNumber((row.valueEur / row.energyKwh) * 100, 1)} ct/kWh` : '–');

function dayRow(day: MarketDay, today: string): Row {
  const label = `${day.date.slice(8, 10)}.${day.date.slice(5, 7)}.`;
  const state = day.date === today ? 'running' : day.complete ? 'complete' : 'incomplete';
  const suffix = state === 'running' ? ' (läuft noch)' : state === 'incomplete' ? ' (unvollständig)' : '';
  return { key: day.date, label: String(Number(day.date.slice(8, 10))), tableLabel: `${label}${suffix}`, valueEur: day.valueEur, energyKwh: day.energyKwh, negativeHours: day.negativeHours, state };
}

function monthRow(month: MarketMonth, current: string): Row {
  return {
    key: month.month,
    label: new Date(`${month.month}-01T12:00:00`).toLocaleDateString('de-DE', { month: 'short' }),
    tableLabel: monthName(month.month),
    valueEur: month.valueEur,
    energyKwh: month.energyKwh,
    negativeHours: month.negativeHours,
    state: month.month === current ? 'running' : 'complete',
  };
}

function Figures({ today }: { today: MarketDay | null }) {
  return (
    <div className="mt-6 grid gap-6 min-[900px]:grid-cols-2">
      <div>
        <h3 className="text-sm font-semibold text-muted">Marktwert heute bisher</h3>
        <p data-testid="market-value" className="mt-1 font-display text-3xl font-semibold tabular-nums">
          {today ? `≈ ${formatEuro(today.valueEur)}` : '–'}
        </p>
        {today ? <p className="mt-1 text-sm text-muted">bei {formatEnergy(today.energyKwh)} geschätzter Erzeugung</p> : null}
      </div>
      <div>
        <h3 className="text-sm font-semibold text-muted">Negative Preise heute</h3>
        {today && today.negativeHours > 0 ? (
          <>
            <p data-testid="market-negative" className="mt-1 font-display text-3xl font-semibold tabular-nums">
              {formatDuration(today.negativeHours)}
            </p>
            <p className="mt-1 text-sm text-muted">dabei {formatEnergy(today.negativeEnergyKwh)} erzeugt</p>
          </>
        ) : (
          <p data-testid="market-negative" className="mt-1 font-display text-3xl font-semibold">
            Heute keine negativen Preise
          </p>
        )}
      </div>
    </div>
  );
}

/**
 * „Sonnenstrom am Strommarkt“: geschätzter Marktwert und negative Preise heute, darunter der Marktwert pro Tag im
 * laufenden Monat (Balken `bar`, heute `sun` wie beim Ausbau, unvollständige Tage schraffiert) und ab zwei Monaten
 * Daten pro Monat.
 */
export function MarketCard({ market }: { market: Market }) {
  const colors = useThemeColors();
  const [mode, setMode] = useState<Mode>('month');
  const today = market.today?.date ?? market.days[market.days.length - 1]?.date ?? '';
  const showYear = market.months.length >= 2;
  const active: Mode = showYear ? mode : 'month';
  const rows = active === 'month' ? market.days.map((day) => dayRow(day, today)) : market.months.map((month) => monthRow(month, today.slice(0, 7)));
  const total = rows.reduce((sum, row) => sum + row.valueEur, 0);
  const label =
    active === 'month'
      ? `Marktwert pro Tag im ${today ? monthName(today.slice(0, 7)) : 'laufenden Monat'}, bisher ${formatEuro(total)}.`
      : `Marktwert pro Monat in den letzten zwölf Monaten, zusammen ${formatEuro(total)}.`;
  const fill = (row: Row): string => (row.state === 'running' ? colors.sun : row.state === 'incomplete' ? 'url(#market-hatch)' : colors.bar);

  return (
    <section aria-labelledby="market-heading" className="card">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 id="market-heading" className="text-h2 font-semibold">
          Sonnenstrom am Strommarkt
        </h2>
        {showYear ? (
          <div role="group" aria-label="Zeitraum" className="flex gap-1 rounded-full bg-track p-1">
            {(['month', 'year'] as const).map((item) => (
              <button
                key={item}
                type="button"
                aria-pressed={active === item}
                onClick={() => setMode(item)}
                className={`min-h-11 rounded-full px-4 text-sm font-semibold ${active === item ? 'bg-btn text-btn-text' : 'text-muted hover:text-text'}`}
              >
                {item === 'month' ? 'Monat' : 'Jahr'}
              </button>
            ))}
          </div>
        ) : null}
      </div>
      <p className="mt-1 text-sm text-muted">Was der Solarstrom aus Schwabmünchen am Day-Ahead-Markt der Strombörse wert ist.</p>

      <Figures today={market.today} />

      <div role="img" aria-label={label} className="mt-6 h-56 w-full">
        <ResponsiveContainer width="100%" height="100%" initialDimension={{ width: 560, height: 224 }}>
          <BarChart data={rows} margin={{ top: 8, right: 0, bottom: 0, left: -8 }} barCategoryGap={2}>
            <defs>
              <pattern id="market-hatch" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
                <rect width="6" height="6" fill={colors.bar} opacity={0.35} />
                <line x1="0" y1="0" x2="0" y2="6" stroke={colors.bar} strokeWidth="3" />
              </pattern>
            </defs>
            <CartesianGrid vertical={false} stroke={colors.line} strokeDasharray="2 4" />
            <XAxis dataKey="label" tick={{ fill: colors.muted, fontSize: 12 }} axisLine={false} tickLine={false} interval="preserveStartEnd" />
            <YAxis tick={{ fill: colors.muted, fontSize: 12 }} tickFormatter={(value: number) => formatNumber(value)} axisLine={false} tickLine={false} width={60} />
            <Tooltip
              cursor={{ fill: colors.line, opacity: 0.4 }}
              formatter={(value, _name, item) => {
                const row = item.payload as Row;
                return [`${formatEuro(Number(value))}, ${formatEnergy(row.energyKwh)}, Ø ${centsPerKwh(row)}`, 'Marktwert'];
              }}
              labelFormatter={(_label, payload) => (payload[0]?.payload as Row | undefined)?.tableLabel ?? ''}
              contentStyle={{ background: colors.surface, borderColor: colors.line, borderRadius: 14, color: colors.text }}
            />
            <Bar dataKey="valueEur" radius={[4, 4, 0, 0]} isAnimationActive={false} name="Marktwert">
              {rows.map((row) => (
                <Cell key={row.key} fill={fill(row)} />
              ))}
            </Bar>
          </BarChart>
        </ResponsiveContainer>
      </div>
      <p className="mt-3 text-sm text-muted">
        Euro pro {active === 'month' ? 'Tag' : 'Monat'}. Hellgrün: läuft noch. Schraffiert: Börsenpreise fehlen teilweise.
      </p>
      <ChartTable
        caption={active === 'month' ? 'Marktwert pro Tag' : 'Marktwert pro Monat'}
        head={[active === 'month' ? 'Tag' : 'Monat', 'Marktwert', 'Erzeugung', 'Durchschnittserlös', 'Negative Preise']}
        rows={rows.map((row) => [row.tableLabel, formatEuro(row.valueEur), formatEnergy(row.energyKwh), centsPerKwh(row), formatDuration(row.negativeHours)])}
      />

      <details className="mt-4 text-sm">
        <summary className="inline-flex min-h-11 cursor-pointer items-center">Was bedeuten negative Strompreise?</summary>
        <p className="mt-2 max-w-prose">
          An sonnigen und windigen Tagen wird um die Mittagszeit oft mehr Strom erzeugt, als gerade gebraucht wird. Dann
          fällt der Börsenpreis, manchmal unter null: Wer Strom abnimmt, bekommt Geld dafür. Speicher, E-Autos und
          Wärmepumpen, die genau dann laden, glätten diese Spitze. Viele Anlagenbetreiber erhalten je nach Anlage
          trotzdem ihre EEG-Vergütung, deshalb ist der Marktwert hier nicht ihr Einkommen.
        </p>
      </details>
      <p className="mt-4 text-xs text-muted">
        Schätzung: erzeugte Energie × Day-Ahead-Börsenpreis. Nicht die tatsächliche Vergütung der Anlagenbetreiber.
      </p>
    </section>
  );
}
```

Hinweis zu Typen: `item.payload` und `payload[0]?.payload` sind in Recharts als `any` typisiert; die Casts auf `Row` sind nötig. Meldet `tsc` an diesen Stellen etwas, die Signatur aus der vorhandenen `DayChart.tsx` übernehmen (dort steht ein Tooltip-Formatter mit Payload-Zugriff).

- [ ] **Step 4: Run tests and typecheck**

Run: `cd frontend && npx vitest --run src/components/dashboard/MarketCard.test.tsx src/lib/format.test.ts && npx tsc --noEmit`
Expected: PASS, keine TS-Fehler

- [ ] **Step 5: Wire into the home page**

`frontend/src/pages/HomePage.tsx`:
- `Market` in den Typ-Import aufnehmen.
- Bei den Lazy-Imports ergänzen:

```tsx
const MarketCard = lazy(() => import('../components/dashboard/MarketCard').then((module) => ({ default: module.MarketCard })));
```

- In `HomePage()` nach `const bestTimes = …`:

```tsx
  const market = useApi<Market>('/api/market', POLL_MS);
```

- Direkt nach dem `<div className="container-page mt-8">…BestTimesCard…</div>` einfügen:

```tsx
      <div className="container-page mt-8">
        {market.status === 'ok' ? (
          <Suspense fallback={<Placeholder state="loading" label="Sonnenstrom am Strommarkt" />}>
            <MarketCard market={market.data} />
          </Suspense>
        ) : (
          <Placeholder state={market.status} label="Sonnenstrom am Strommarkt" />
        )}
      </div>
```

`frontend/src/pages/HomePage.test.tsx`, im ersten Test nach der Prüfung auf `Ausbau`:

```tsx
    expect(await screen.findByRole('heading', { name: 'Sonnenstrom am Strommarkt' })).toBeInTheDocument();
```

Run: `cd frontend && npx vitest --run --coverage && npx tsc --noEmit`
Expected: PASS, Coverage ≥ 80 %

- [ ] **Step 6: Commit**

```bash
git add frontend/src
git commit -m "feat(ui): show the market value of the solar power"
```

---

### Task 6: `/ueber`, Design-Doku, Plan abhaken

**Files:**
- Modify: `frontend/src/pages/AboutPage.tsx` (Liste der Annahmen, nach dem Punkt „Beste Zeit für Strom“, Zeile ~73)
- Modify: `frontend/src/pages/AboutPage.test.tsx`
- Modify: `docs/DESIGN.md` (Seitenaufbau, nach Punkt 4b)
- Modify: `docs/PLAN.md` (Phase 6, „Strom und Markt“)

**Interfaces:**
- Consumes: `meta.assumptions.market.minPricedShare` (Task 4/5), `formatPercent`.
- Produces: nichts.

- [ ] **Step 1: Write the failing test**

In `frontend/src/pages/AboutPage.test.tsx` im Test, der die Annahmen prüft, ergänzen:

```tsx
    expect(await screen.findByText(/Marktwert des Sonnenstroms/)).toHaveTextContent('95 %');
```

Run: `cd frontend && npx vitest --run src/pages/AboutPage.test.tsx` → FAIL

- [ ] **Step 2: Add the section**

In `frontend/src/pages/AboutPage.tsx` nach dem `</li>` des Punkts „Beste Zeit für Strom“:

```tsx
          <li>
            Der Marktwert des Sonnenstroms ist die geschätzte Erzeugung jeder Viertelstunde mal dem Day-Ahead-Börsenpreis
            (Gebotszone Deutschland/Luxemburg). Negative Preise mindern den Wert. Hat weniger als{' '}
            {formatPercent(meta.data.assumptions.market.minPricedShare)} der Erzeugung eines Tages einen Preis, gilt der Tag
            als unvollständig. Das ist nicht die Vergütung der Anlagenbetreiber: Viele erhalten eine feste EEG-Vergütung,
            und ein Teil des Stroms wird selbst verbraucht.
          </li>
```

Run: `cd frontend && npx vitest --run src/pages/AboutPage.test.tsx` → PASS

- [ ] **Step 3: Update the docs**

`docs/DESIGN.md`, nach der Zeile `4b. **Beste Zeit für Strom**: …`:

```markdown
4c. **Sonnenstrom am Strommarkt**: Karte mit „Marktwert heute bisher“ und „Negative Preise heute“ als große Zahlen, darunter Balken pro Tag im laufenden Monat (`bar`, heute `sun`, unvollständige Tage schraffiert in `bar`), ab zwei Monaten Daten Umschalter „Monat | Jahr“; Erklärtext zu negativen Preisen zum Aufklappen, Hinweis „Schätzung, nicht die Vergütung der Betreiber“
```

`docs/PLAN.md`, in Phase 6 den Punkt „Strom und Markt“ aufteilen: Die Unterpunkte **Marktwert des Sonnenstroms** und **Negative Strompreise** mit „(umgesetzt am <Datum>, Entwurf: `docs/superpowers/specs/2026-12-19-market-value-design.md`)“ ergänzen. Den Hauptpunkt offen lassen (`- [ ]`), weil die Stromampel noch fehlt.

- [ ] **Step 4: Full check**

Run: `make check` (bzw. ohne Docker: `vendor/bin/mago lint && vendor/bin/mago format --check && vendor/bin/mago analyze && bin/phpunit && cd frontend && npx vitest --run --coverage && npx tsc --noEmit`)
Expected: alles grün, beide Coverage-Gates ≥ 80 %

- [ ] **Step 5: Commit**

```bash
git add frontend/src/pages docs/DESIGN.md docs/PLAN.md
git commit -m "feat(ui): explain the market value on the about page"
```
