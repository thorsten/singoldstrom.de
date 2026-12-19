# „Neu diese Woche“-Ticker Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** After every MaStR import, count units that went into or out of operation (PV, balcony, storage) and show one aggregated sentence above the buildout chart.

**Architecture:** A pure `UnitChangeCounter` compares the stored units with the incoming records before the `EntitySynchronizer` runs and returns a `UnitChanges` value object, stored as nullable JSON on `ImportRun`. `ChangesProvider` turns the latest successful run into the `latestChanges` field of `GET /api/buildout`, applying the small-group threshold server-side. The frontend builds the sentence in a pure function and renders it inside the „Ausbau“ card.

**Tech Stack:** Symfony 8, PHP 8.5, Doctrine ORM/DBAL 4, PHPUnit 13, Mago; React 19, TypeScript strict, Vitest, Testing Library.

**Spec:** `docs/superpowers/specs/2026-12-19-new-this-week-design.md`

## Global Constraints

- UI and docs German, code, identifiers and commits English.
- Commits: Conventional Commits, scopes from `CLAUDE.md` (`api`, `import`, `mastr`, `frontend`, `ui`, …); no `Co-Authored-By`, no „Generated with“.
- Never name single units; groups with fewer than `app.mastr.ticker_min_group` = 3 units carry no kWp/kWh (value `null` in the API).
- Zugang = operating now (`UnitStatus::counts()`), not operating or missing before. Abgang = operating before, not operating or missing now.
- `changes` stays `null` for the first import and for failed runs.
- Coverage ≥ 80 % backend and frontend; no `any` in TypeScript.
- Before each commit: `vendor/bin/mago lint`, `vendor/bin/mago format`, `vendor/bin/mago analyze`; frontend `npx tsc --noEmit`.

## Test environment

- Docker (user's machine): `make test`, `make npm-test`, `make typecheck`, `make lint`, `make fix`, `make analyze`.
- Sandbox (no Docker): backend tests run against SQLite, set only for the call:
  `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit <path>`.
  Mago runs directly: `vendor/bin/mago lint` etc.
  The project's `frontend/node_modules` is built for macOS; for Vitest/tsc copy the frontend to `/tmp/fe`
  (`tar --exclude=node_modules -cf - -C frontend . | tar -xf - -C /tmp/fe && (cd /tmp/fe && npm ci)`),
  sync changed files with `cp` before each run and run `npx vitest run …` / `npx tsc --noEmit` there. Delete `/tmp/fe` at the end.
  Never leave `.env*.local` or helper files in the project.

## Review Focus

1. A unit that disappeared earlier and shows up again as operating → counts as Zugang (test in Task 1).
2. A failed import between two successful ones → the next run compares against the last **successful** run, not the failed one (test in Task 3).
3. A unit switching to `temporarily_decommissioned` → Abgang; back to `operating` → Zugang (test in Task 1).
4. Float noise from summing (e.g. `0.1 + 0.2`) → API rounds to one decimal (test in Task 4).
5. Corrupt or old-format JSON in `import_run.changes` → no sentence, no HTTP 500 (tests in Task 2 and Task 4).

---

### Task 1: `UnitChanges` and `UnitChangeCounter`

**Files:**
- Create: `src/Import/UnitChanges.php`
- Create: `src/Import/UnitChangeCounter.php`
- Test: `tests/Unit/Import/UnitChangesTest.php`
- Test: `tests/Unit/Import/UnitChangeCounterTest.php`

**Interfaces:**
- Produces:
  - `App\Import\UnitChanges` (final readonly) with public properties `DateTimeImmutable $comparedTo, int $pvAdded, float $pvAddedKwp, int $balconyAdded, float $balconyAddedKwp, int $pvRemoved, float $pvRemovedKwp, int $storageAdded, float $storageAddedKwh, int $storageRemoved, float $storageRemovedKwh`
  - `UnitChanges::toArray(): array<string, int|float|string>`
  - `UnitChanges::fromArray(array $data): self` — throws `InvalidArgumentException`
  - `App\Import\UnitChangeCounter::count(DateTimeImmutable $comparedTo, array<string, PvUnit> $pvBefore, array<string, PvUnitRecord> $pvAfter, array<string, StorageUnit> $storageBefore, array<string, StorageUnitRecord> $storageAfter): UnitChanges`

- [ ] **Step 1: Write the failing tests**

`tests/Unit/Import/UnitChangesTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Import;

use App\Import\UnitChanges;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UnitChangesTest extends TestCase
{
    private static function changes(): UnitChanges
    {
        return new UnitChanges(
            comparedTo: new DateTimeImmutable('2026-12-10T03:00:00+00:00'),
            pvAdded: 12,
            pvAddedKwp: 84.2,
            balconyAdded: 5,
            balconyAddedKwp: 4.0,
            pvRemoved: 2,
            pvRemovedKwp: 9.5,
            storageAdded: 7,
            storageAddedKwh: 63.0,
            storageRemoved: 0,
            storageRemovedKwh: 0.0,
        );
    }

    public function testRoundTrip(): void
    {
        $data = self::changes()->toArray();
        static::assertSame('2026-12-10T03:00:00+00:00', $data['comparedTo']);

        // JSON may turn 4.0 into 4: fromArray must accept ints for float fields
        $decoded = json_decode(json_encode($data, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        static::assertIsArray($decoded);
        static::assertEquals(self::changes(), UnitChanges::fromArray($decoded));
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>}>
     */
    public static function brokenData(): iterable
    {
        $valid = self::changes()->toArray();

        yield 'empty' => [[]];
        yield 'missing field' => [array_diff_key($valid, ['pvAdded' => true])];
        yield 'string count' => [['pvAdded' => '12'] + $valid];
        yield 'float count' => [['pvAdded' => 1.5] + $valid];
        yield 'string capacity' => [['pvAddedKwp' => 'viel'] + $valid];
        yield 'bad date' => [['comparedTo' => 'gestern'] + $valid];
        yield 'date not a string' => [['comparedTo' => 20261210] + $valid];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    #[DataProvider('brokenData')]
    public function testRejectsBrokenData(array $data): void
    {
        $this->expectException(InvalidArgumentException::class);
        UnitChanges::fromArray($data);
    }
}
```

`tests/Unit/Import/UnitChangeCounterTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Import;

use App\Entity\PvUnit;
use App\Entity\StorageUnit;
use App\Import\UnitChangeCounter;
use App\Mastr\PvUnitRecord;
use App\Mastr\StorageUnitRecord;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class UnitChangeCounterTest extends TestCase
{
    private const string COMPARED_TO = '2026-12-10T03:00:00+00:00';

    private static function pvRecord(string $number, float $kwp, string $status = 'operating', string $location = 'building'): PvUnitRecord
    {
        return PvUnitRecord::fromArray([
            'mastrNumber' => $number,
            'grossKwp' => $kwp,
            'status' => $status,
            'location' => $location,
        ]);
    }

    private static function pvUnit(string $number, float $kwp, string $status = 'operating', string $location = 'building'): PvUnit
    {
        return PvUnit::fromRecord(self::pvRecord($number, $kwp, $status, $location), new DateTimeImmutable(self::COMPARED_TO));
    }

    private static function storageRecord(string $number, float $kwh, string $status = 'operating'): StorageUnitRecord
    {
        return StorageUnitRecord::fromArray(['mastrNumber' => $number, 'usableKwh' => $kwh, 'status' => $status]);
    }

    private static function storageUnit(string $number, float $kwh, string $status = 'operating'): StorageUnit
    {
        return StorageUnit::fromRecord(self::storageRecord($number, $kwh, $status), new DateTimeImmutable(self::COMPARED_TO));
    }

    /**
     * @param array<string, PvUnit> $pvBefore
     * @param array<string, PvUnitRecord> $pvAfter
     * @param array<string, StorageUnit> $storageBefore
     * @param array<string, StorageUnitRecord> $storageAfter
     */
    private static function count(array $pvBefore, array $pvAfter, array $storageBefore = [], array $storageAfter = []): \App\Import\UnitChanges
    {
        return new UnitChangeCounter()->count(
            new DateTimeImmutable(self::COMPARED_TO),
            $pvBefore,
            $pvAfter,
            $storageBefore,
            $storageAfter,
        );
    }

    public function testNewOperatingNumberIsAdded(): void
    {
        $changes = self::count([], ['A' => self::pvRecord('A', 9.8)]);

        static::assertSame(1, $changes->pvAdded);
        static::assertSame(9.8, $changes->pvAddedKwp);
        static::assertSame(0, $changes->pvRemoved);
        static::assertSame(self::COMPARED_TO, $changes->comparedTo->format(DATE_ATOM));
    }

    public function testNewPlannedNumberIsNotAdded(): void
    {
        $changes = self::count([], ['A' => self::pvRecord('A', 20.0, 'planned')]);

        static::assertSame(0, $changes->pvAdded);
        static::assertSame(0.0, $changes->pvAddedKwp);
    }

    public function testPlannedToOperatingIsAdded(): void
    {
        $changes = self::count(
            ['A' => self::pvUnit('A', 20.0, 'planned')],
            ['A' => self::pvRecord('A', 20.0)],
        );

        static::assertSame(1, $changes->pvAdded);
        static::assertSame(20.0, $changes->pvAddedKwp);
    }

    public function testOperatingToDecommissionedIsRemovedWithOldCapacity(): void
    {
        $changes = self::count(
            ['A' => self::pvUnit('A', 6.2)],
            ['A' => self::pvRecord('A', 0.0, 'decommissioned')],
        );

        static::assertSame(1, $changes->pvRemoved);
        static::assertSame(6.2, $changes->pvRemovedKwp);
        static::assertSame(0, $changes->pvAdded);
    }

    public function testTemporarilyDecommissionedCountsAsRemovedAndBackAsAdded(): void
    {
        $out = self::count(['A' => self::pvUnit('A', 5.0)], ['A' => self::pvRecord('A', 5.0, 'temporarily_decommissioned')]);
        static::assertSame(1, $out->pvRemoved);

        $back = self::count(['A' => self::pvUnit('A', 5.0, 'temporarily_decommissioned')], ['A' => self::pvRecord('A', 5.0)]);
        static::assertSame(1, $back->pvAdded);
    }

    public function testMissingNumberIsRemovedOnlyIfItWasOperating(): void
    {
        $changes = self::count(
            ['A' => self::pvUnit('A', 6.2), 'B' => self::pvUnit('B', 4.5, 'decommissioned')],
            [],
        );

        static::assertSame(1, $changes->pvRemoved);
        static::assertSame(6.2, $changes->pvRemovedKwp);
    }

    public function testNumberThatReappearsAsOperatingIsAdded(): void
    {
        // Missing in the previous import (removed then), back now
        $changes = self::count(['B' => self::pvUnit('B', 1.0)], ['A' => self::pvRecord('A', 3.0), 'B' => self::pvRecord('B', 1.0)]);

        static::assertSame(1, $changes->pvAdded);
        static::assertSame(3.0, $changes->pvAddedKwp);
    }

    public function testCapacityChangeOfOperatingUnitIsIgnored(): void
    {
        $changes = self::count(['A' => self::pvUnit('A', 10.0)], ['A' => self::pvRecord('A', 12.0)]);

        static::assertSame(0, $changes->pvAdded);
        static::assertSame(0, $changes->pvRemoved);
    }

    public function testBalconyIsSubsetOfAdded(): void
    {
        $changes = self::count([], [
            'A' => self::pvRecord('A', 0.8, location: 'balcony'),
            'B' => self::pvRecord('B', 0.6, location: 'balcony'),
            'C' => self::pvRecord('C', 9.0),
        ]);

        static::assertSame(3, $changes->pvAdded);
        static::assertEqualsWithDelta(10.4, $changes->pvAddedKwp, 0.0001);
        static::assertSame(2, $changes->balconyAdded);
        static::assertEqualsWithDelta(1.4, $changes->balconyAddedKwp, 0.0001);
    }

    public function testStorageAddedAndRemoved(): void
    {
        $changes = self::count(
            [],
            [],
            ['S1' => self::storageUnit('S1', 9.6), 'S2' => self::storageUnit('S2', 15.0)],
            [
                'S1' => self::storageRecord('S1', 9.6, 'decommissioned'),
                'S2' => self::storageRecord('S2', 15.0),
                'S3' => self::storageRecord('S3', 5.0),
            ],
        );

        static::assertSame(1, $changes->storageAdded);
        static::assertSame(5.0, $changes->storageAddedKwh);
        static::assertSame(1, $changes->storageRemoved);
        static::assertSame(9.6, $changes->storageRemovedKwh);
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Unit/Import`
Expected: FAIL / errors with `Class "App\Import\UnitChanges" not found`.

- [ ] **Step 3: Write `UnitChanges`**

`src/Import/UnitChanges.php`:

```php
<?php

declare(strict_types=1);

namespace App\Import;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Aggregated additions and removals of one MaStR import compared with the previous successful one.
 * Never contains single units.
 */
final readonly class UnitChanges
{
    private const array COUNTS = ['pvAdded', 'balconyAdded', 'pvRemoved', 'storageAdded', 'storageRemoved'];
    private const array CAPACITIES = [
        'pvAddedKwp',
        'balconyAddedKwp',
        'pvRemovedKwp',
        'storageAddedKwh',
        'storageRemovedKwh',
    ];

    public function __construct(
        public DateTimeImmutable $comparedTo,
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

    /**
     * @return array<string, int|float|string>
     */
    public function toArray(): array
    {
        return [
            'comparedTo' => $this->comparedTo->format(DATE_ATOM),
            'pvAdded' => $this->pvAdded,
            'pvAddedKwp' => $this->pvAddedKwp,
            'balconyAdded' => $this->balconyAdded,
            'balconyAddedKwp' => $this->balconyAddedKwp,
            'pvRemoved' => $this->pvRemoved,
            'pvRemovedKwp' => $this->pvRemovedKwp,
            'storageAdded' => $this->storageAdded,
            'storageAddedKwh' => $this->storageAddedKwh,
            'storageRemoved' => $this->storageRemoved,
            'storageRemovedKwh' => $this->storageRemovedKwh,
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @throws InvalidArgumentException
     */
    public static function fromArray(array $data): self
    {
        $date = $data['comparedTo'] ?? null;
        $comparedTo = is_string($date) ? DateTimeImmutable::createFromFormat(DATE_ATOM, $date) : false;
        if (false === $comparedTo) {
            throw new InvalidArgumentException('Field "comparedTo" must be an ATOM timestamp.');
        }

        $counts = [];
        foreach (self::COUNTS as $key) {
            $value = $data[$key] ?? null;
            if (!is_int($value)) {
                throw new InvalidArgumentException(sprintf('Field "%s" must be an integer.', $key));
            }
            $counts[$key] = $value;
        }

        $capacities = [];
        foreach (self::CAPACITIES as $key) {
            $value = $data[$key] ?? null;
            if (!is_int($value) && !is_float($value)) {
                throw new InvalidArgumentException(sprintf('Field "%s" must be a number.', $key));
            }
            $capacities[$key] = (float) $value;
        }

        return new self(
            comparedTo: $comparedTo,
            pvAdded: $counts['pvAdded'],
            pvAddedKwp: $capacities['pvAddedKwp'],
            balconyAdded: $counts['balconyAdded'],
            balconyAddedKwp: $capacities['balconyAddedKwp'],
            pvRemoved: $counts['pvRemoved'],
            pvRemovedKwp: $capacities['pvRemovedKwp'],
            storageAdded: $counts['storageAdded'],
            storageAddedKwh: $capacities['storageAddedKwh'],
            storageRemoved: $counts['storageRemoved'],
            storageRemovedKwh: $capacities['storageRemovedKwh'],
        );
    }
}
```

- [ ] **Step 4: Write `UnitChangeCounter`**

`src/Import/UnitChangeCounter.php`:

```php
<?php

declare(strict_types=1);

namespace App\Import;

use App\Entity\PvUnit;
use App\Entity\StorageUnit;
use App\Enum\PvLocation;
use App\Mastr\PvUnitRecord;
use App\Mastr\StorageUnitRecord;
use DateTimeImmutable;

/**
 * Compares the stored units with the incoming snapshot. A unit is added when it is operating now and was not
 * operating (or missing) before, and removed when it was operating before and is not operating (or missing) now.
 */
final readonly class UnitChangeCounter
{
    /**
     * @param array<string, PvUnit> $pvBefore
     * @param array<string, PvUnitRecord> $pvAfter
     * @param array<string, StorageUnit> $storageBefore
     * @param array<string, StorageUnitRecord> $storageAfter
     */
    public function count(
        DateTimeImmutable $comparedTo,
        array $pvBefore,
        array $pvAfter,
        array $storageBefore,
        array $storageAfter,
    ): UnitChanges {
        [$pvAdded, $pvRemoved] = self::diff(
            array_map(static fn(PvUnit $unit): array => [
                'operating' => $unit->status->counts(),
                'capacity' => $unit->grossKwp,
                'balcony' => PvLocation::Balcony === $unit->location,
            ], $pvBefore),
            array_map(static fn(PvUnitRecord $record): array => [
                'operating' => $record->status->counts(),
                'capacity' => $record->grossKwp,
                'balcony' => PvLocation::Balcony === $record->location,
            ], $pvAfter),
        );
        [$storageAdded, $storageRemoved] = self::diff(
            array_map(static fn(StorageUnit $unit): array => [
                'operating' => $unit->status->counts(),
                'capacity' => $unit->usableKwh,
                'balcony' => false,
            ], $storageBefore),
            array_map(static fn(StorageUnitRecord $record): array => [
                'operating' => $record->status->counts(),
                'capacity' => $record->usableKwh,
                'balcony' => false,
            ], $storageAfter),
        );
        $balcony = array_values(array_filter($pvAdded, static fn(array $unit): bool => $unit['balcony']));

        return new UnitChanges(
            comparedTo: $comparedTo,
            pvAdded: count($pvAdded),
            pvAddedKwp: self::sum($pvAdded),
            balconyAdded: count($balcony),
            balconyAddedKwp: self::sum($balcony),
            pvRemoved: count($pvRemoved),
            pvRemovedKwp: self::sum($pvRemoved),
            storageAdded: count($storageAdded),
            storageAddedKwh: self::sum($storageAdded),
            storageRemoved: count($storageRemoved),
            storageRemovedKwh: self::sum($storageRemoved),
        );
    }

    /**
     * @param array<string, array{operating: bool, capacity: float, balcony: bool}> $before
     * @param array<string, array{operating: bool, capacity: float, balcony: bool}> $after
     *
     * @return array{list<array{operating: bool, capacity: float, balcony: bool}>, list<array{operating: bool, capacity: float, balcony: bool}>}
     */
    private static function diff(array $before, array $after): array
    {
        $added = [];
        foreach ($after as $number => $unit) {
            if ($unit['operating'] && !($before[$number]['operating'] ?? false)) {
                $added[] = $unit;
            }
        }
        $removed = [];
        foreach ($before as $number => $unit) {
            if ($unit['operating'] && !($after[$number]['operating'] ?? false)) {
                $removed[] = $unit;
            }
        }

        return [$added, $removed];
    }

    /**
     * @param list<array{operating: bool, capacity: float, balcony: bool}> $units
     */
    private static function sum(array $units): float
    {
        return (float) array_sum(array_column($units, 'capacity'));
    }
}
```

- [ ] **Step 5: Run tests to verify they pass**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Unit/Import`
Expected: PASS (all tests of `UnitChangesTest` and `UnitChangeCounterTest`).

- [ ] **Step 6: Mago**

Run: `vendor/bin/mago format && vendor/bin/mago lint && vendor/bin/mago analyze`
Expected: no issues. Fix any reported issue in the two new files (e.g. replace the FQCN `\App\Import\UnitChanges` in the test with a `use` import if Mago asks).

- [ ] **Step 7: Commit**

```bash
git add src/Import/UnitChanges.php src/Import/UnitChangeCounter.php tests/Unit/Import
git commit -m "feat(import): count units added and removed between mastr imports"
```

---

### Task 2: Store the changes on `ImportRun`

**Files:**
- Modify: `src/Entity/ImportRun.php`
- Create: `src/Migrations/Version20261219200000.php`
- Test: `tests/Unit/Entity/ImportRunTest.php`

**Interfaces:**
- Consumes: `UnitChanges::toArray()`, `UnitChanges::fromArray()` (Task 1)
- Produces:
  - `ImportRun::succeed(int $rowCount, DateTimeImmutable $finishedAt, ?string $message = null, ?UnitChanges $changes = null): void`
  - `ImportRun::changes(): ?UnitChanges` — `null` when not set or not readable

- [ ] **Step 1: Write the failing tests**

Append to `tests/Unit/Entity/ImportRunTest.php` (add `use App\Import\UnitChanges;` and `use ReflectionProperty;` at the top):

```php
    private static function changes(): UnitChanges
    {
        return new UnitChanges(new DateTimeImmutable('2026-12-10T03:00:00+00:00'), 2, 20.6, 1, 0.6, 1, 6.2, 1, 5.0, 1, 9.6);
    }

    public function testChangesAreStoredOnSuccess(): void
    {
        $run = new ImportRun(ImportType::Mastr, new DateTimeImmutable('2026-12-17 03:00'));
        static::assertNull($run->changes());

        $run->succeed(10, new DateTimeImmutable('2026-12-17 03:01'), 'ok', self::changes());

        static::assertEquals(self::changes(), $run->changes());
    }

    public function testSucceedWithoutChangesKeepsNull(): void
    {
        $run = new ImportRun(ImportType::Mastr, new DateTimeImmutable('2026-12-17 03:00'));
        $run->succeed(10, new DateTimeImmutable('2026-12-17 03:01'));

        static::assertNull($run->changes());
    }

    public function testBrokenStoredChangesReadAsNull(): void
    {
        $run = new ImportRun(ImportType::Mastr, new DateTimeImmutable('2026-12-17 03:00'));
        new ReflectionProperty(ImportRun::class, 'changes')->setValue($run, ['pvAdded' => 'kaputt']);

        static::assertNull($run->changes());
    }
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Unit/Entity/ImportRunTest.php`
Expected: FAIL with `Call to undefined method App\Entity\ImportRun::changes()`.

- [ ] **Step 3: Extend `ImportRun`**

In `src/Entity/ImportRun.php` add the imports `use App\Import\UnitChanges;` and `use InvalidArgumentException;`, the column after `$message`, and change `succeed()`:

```php
    /** @var array<array-key, mixed>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $changes = null;
```

```php
    public function succeed(
        int $rowCount,
        DateTimeImmutable $finishedAt,
        ?string $message = null,
        ?UnitChanges $changes = null,
    ): void {
        $this->status = ImportStatus::Success;
        $this->rowCount = $rowCount;
        $this->finishedAt = $finishedAt;
        $this->message = $message;
        $this->changes = $changes?->toArray();
    }

    /** Additions and removals compared with the previous successful import; null if unknown */
    public function changes(): ?UnitChanges
    {
        if (null === $this->changes) {
            return null;
        }

        try {
            return UnitChanges::fromArray($this->changes);
        } catch (InvalidArgumentException) {
            return null;
        }
    }
```

- [ ] **Step 4: Write the migration**

`src/Migrations/Version20261219200000.php`:

```php
<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Units added and removed per import run';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');

        $this->addSql('ALTER TABLE import_run ADD changes JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE import_run DROP changes');
    }
}
```

- [ ] **Step 5: Run tests to verify they pass**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Unit/Entity/ImportRunTest.php`
Expected: PASS (4 tests).

On the user's machine additionally (MariaDB): `make db-reset` and `docker compose exec php bin/console doctrine:schema:validate` → mapping and database in sync. In the sandbox this check is not possible; say so in the report.

- [ ] **Step 6: Mago**

Run: `vendor/bin/mago format && vendor/bin/mago lint && vendor/bin/mago analyze`
Expected: no issues.

- [ ] **Step 7: Commit**

```bash
git add src/Entity/ImportRun.php src/Migrations/Version20261219200000.php tests/Unit/Entity/ImportRunTest.php
git commit -m "feat(import): store unit changes on the import run"
```

---

### Task 3: Count changes in `MastrImporter`

**Files:**
- Modify: `src/Import/MastrImporter.php`
- Test: `tests/Functional/Internal/MastrImportTest.php`

**Interfaces:**
- Consumes: `UnitChangeCounter::count()` (Task 1), `ImportRun::succeed(..., ?UnitChanges $changes)`, `ImportRun::changes()` (Task 2)
- Produces: every successful MaStR run after the first carries `changes()`; failed runs and the first run return `null`.

Fixture facts (`tests/Fixtures/mastr/mastr-schwabmuenchen.json`): PV `SEE900000000001` 9.86 operating, `…02` 14.4 operating, `…03` 749.5 operating (ground), `…04` 0.8 operating balcony, `…05` 20.0 planned, `…06` 6.2 operating, `…09` 4.5 decommissioned; storage `SEE900000000101` 9.6 kWh, `…102` 15.0 kWh, `…103` 0.0 kWh, all operating. Operating PV total 780.76 kWp.

- [ ] **Step 1: Write the failing tests**

Add to `tests/Functional/Internal/MastrImportTest.php` (import `App\Import\UnitChanges` is not needed; use `ImportRun`):

```php
    /**
     * @return list<ImportRun>
     */
    private static function runs(): array
    {
        $em = self::em();
        $em->clear();

        return $em->getRepository(ImportRun::class)->findBy([], ['id' => 'ASC']);
    }

    /**
     * Second snapshot: …05 planned → operating (20.0), new balcony …10 (0.6), …06 disappears (6.2),
     * storage …101 decommissioned (9.6), new storage …104 (5.0)
     *
     * @return array<string, mixed>
     */
    private static function changedPayload(): array
    {
        $payload = self::payload();
        static::assertIsArray($payload['pvUnits']);
        static::assertIsArray($payload['storageUnits']);
        $pv = [];
        foreach ($payload['pvUnits'] as $unit) {
            static::assertIsArray($unit);
            if ('SEE900000000006' === $unit['mastrNumber']) {
                continue;
            }
            if ('SEE900000000005' === $unit['mastrNumber']) {
                $unit['status'] = 'operating';
            }
            $pv[] = $unit;
        }
        $pv[] = ['mastrNumber' => 'SEE900000000010', 'grossKwp' => 0.6, 'status' => 'operating', 'location' => 'balcony'];
        $storage = [];
        foreach ($payload['storageUnits'] as $unit) {
            static::assertIsArray($unit);
            if ('SEE900000000101' === $unit['mastrNumber']) {
                $unit['status'] = 'decommissioned';
            }
            $storage[] = $unit;
        }
        $storage[] = ['mastrNumber' => 'SEE900000000104', 'usableKwh' => 5.0, 'status' => 'operating'];
        $payload['pvUnits'] = $pv;
        $payload['storageUnits'] = $storage;

        return $payload;
    }

    public function testFirstImportHasNoChanges(): void
    {
        $client = static::createClient();
        self::post($client, self::payload());

        static::assertNull(self::runs()[0]->changes());
    }

    public function testSecondImportCountsChanges(): void
    {
        $client = static::createClient();
        self::post($client, self::payload());
        self::post($client, self::changedPayload());
        static::assertResponseIsSuccessful();

        [$first, $second] = self::runs();
        $changes = $second->changes();
        static::assertNotNull($changes);
        static::assertSame($first->startedAt->getTimestamp(), $changes->comparedTo->getTimestamp());
        static::assertSame(2, $changes->pvAdded);
        static::assertEqualsWithDelta(20.6, $changes->pvAddedKwp, 0.0001);
        static::assertSame(1, $changes->balconyAdded);
        static::assertEqualsWithDelta(0.6, $changes->balconyAddedKwp, 0.0001);
        static::assertSame(1, $changes->pvRemoved);
        static::assertEqualsWithDelta(6.2, $changes->pvRemovedKwp, 0.0001);
        static::assertSame(1, $changes->storageAdded);
        static::assertEqualsWithDelta(5.0, $changes->storageAddedKwh, 0.0001);
        static::assertSame(1, $changes->storageRemoved);
        static::assertEqualsWithDelta(9.6, $changes->storageRemovedKwh, 0.0001);
    }

    public function testFailedRunHasNoChangesAndIsSkippedAsBaseline(): void
    {
        $client = static::createClient();
        self::post($client, self::payload());

        // Drop the 749.5 kWp unit → plausibility check fails
        $rejected = self::payload();
        static::assertIsArray($rejected['pvUnits']);
        $rejected['pvUnits'] = array_values(array_filter(
            $rejected['pvUnits'],
            static fn(array $unit): bool => 'SEE900000000003' !== $unit['mastrNumber'],
        ));
        self::post($client, $rejected);
        static::assertResponseStatusCodeSame(422);

        self::post($client, self::changedPayload());
        static::assertResponseIsSuccessful();

        [$first, $failed, $third] = self::runs();
        static::assertNull($failed->changes());
        $changes = $third->changes();
        static::assertNotNull($changes);
        static::assertSame($first->startedAt->getTimestamp(), $changes->comparedTo->getTimestamp());
        static::assertSame(2, $changes->pvAdded);
    }
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Functional/Internal/MastrImportTest.php`
Expected: `testSecondImportCountsChanges` and `testFailedRunHasNoChangesAndIsSkippedAsBaseline` FAIL (`changes()` is null); `testFirstImportHasNoChanges` passes already.

- [ ] **Step 3: Wire the counter into `MastrImporter`**

In `src/Import/MastrImporter.php`:

1. Add the constructor parameter `private UnitChangeCounter $counter,` after `$synchronizer`.
2. In `import()`, replace the `try` body with:

```php
        try {
            [$pvRecords, $storageRecords] = $this->parse($payload);
            $newKwp = array_sum(array_map(static fn(PvUnitRecord $record): float => $record->status->counts()
                ? $record->grossKwp
                : 0.0, $pvRecords));
            $previous = $this->importRuns->findLatestSuccessful(ImportType::Mastr);
            if (!$skipPlausibilityCheck) {
                $this->checkPlausibility($previous, $newKwp);
            }

            $changes = $this->store($pvRecords, $storageRecords, $previous);

            $run->succeed(
                count($pvRecords) + count($storageRecords),
                $this->clock->now(),
                sprintf(
                    '%d PV units (%.1f kWp operating), %d storage units',
                    count($pvRecords),
                    $newKwp,
                    count($storageRecords),
                ),
                $changes,
            );
        } catch (ImportRejectedException $exception) {
```

3. Change `checkPlausibility()` to take the previous run instead of querying it:

```php
    private function checkPlausibility(?ImportRun $lastSuccess, float $newKwp): void
    {
        $currentKwp = $this->pvUnits->sumOperatingKwp();
        if (null === $lastSuccess || $currentKwp <= 0.0) {
            return;
        }
```

(rest of the method unchanged).

4. Replace `store()`:

```php
    /**
     * @param list<PvUnitRecord> $pvRecords
     * @param list<StorageUnitRecord> $storageRecords
     */
    private function store(array $pvRecords, array $storageRecords, ?ImportRun $previous): ?UnitChanges
    {
        $now = $this->clock->now();

        return $this->entityManager->wrapInTransaction(function () use (
            $pvRecords,
            $storageRecords,
            $previous,
            $now,
        ): ?UnitChanges {
            $pvBefore = $this->pvUnits->findAllIndexedByNumber();
            $pvAfter = array_column(
                array_map(static fn(PvUnitRecord $r): array => [$r->mastrNumber, $r], $pvRecords),
                1,
                0,
            );
            $storageBefore = $this->storageUnits->findAllIndexedByNumber();
            $storageAfter = array_column(
                array_map(static fn(StorageUnitRecord $r): array => [$r->mastrNumber, $r], $storageRecords),
                1,
                0,
            );

            // Count before syncing: the synchronizer changes the stored units
            $changes = null === $previous
                ? null
                : $this->counter->count($previous->startedAt, $pvBefore, $pvAfter, $storageBefore, $storageAfter);

            $this->synchronizer->sync(
                $pvBefore,
                $pvAfter,
                static fn(PvUnitRecord $record): PvUnit => PvUnit::fromRecord($record, $now),
                static function (PvUnit $unit, PvUnitRecord $record) use ($now): void {
                    $unit->apply($record, $now);
                },
            );
            $this->synchronizer->sync(
                $storageBefore,
                $storageAfter,
                static fn(StorageUnitRecord $record): StorageUnit => StorageUnit::fromRecord($record, $now),
                static function (StorageUnit $unit, StorageUnitRecord $record) use ($now): void {
                    $unit->apply($record, $now);
                },
            );

            return $changes;
        });
    }
```

Important: the `UnitChangeCounter` must read `$pvBefore` **before** `sync()` calls `apply()` on the same entity objects, otherwise the old status is lost. The code above does that.

- [ ] **Step 4: Run tests to verify they pass**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Functional/Internal/MastrImportTest.php tests/Unit/Import`
Expected: PASS.

- [ ] **Step 5: Run the whole backend suite**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit`
Expected: OK, no failures (other tests import the fixture once and must stay green).

- [ ] **Step 6: Mago**

Run: `vendor/bin/mago format && vendor/bin/mago lint && vendor/bin/mago analyze`
Expected: no issues. If Mago complains about the return type of `wrapInTransaction`, add `/** @var ?UnitChanges */` above the `return` or assign the result to a typed local variable first.

- [ ] **Step 7: Commit**

```bash
git add src/Import/MastrImporter.php tests/Functional/Internal/MastrImportTest.php
git commit -m "feat(import): record unit changes on every mastr import"
```

---

### Task 4: `latestChanges` in `GET /api/buildout`

**Files:**
- Create: `src/Api/ChangesProvider.php`
- Modify: `src/Controller/Api/DashboardController.php:69-74`
- Modify: `config/packages/singoldstrom.yaml` (after `app.mastr.min_kwp_for_coordinates`)
- Test: `tests/Unit/Api/ChangesProviderTest.php`
- Test: `tests/Functional/Api/DashboardApiTest.php`

**Interfaces:**
- Consumes: `ImportRunRepository::findLatestSuccessful(ImportType::Mastr)`, `ImportRun::changes()`, `UnitChanges` (Tasks 1–2), `LocalTime::$zone`
- Produces: JSON field `latestChanges` with exactly this shape (or `null`):

```json
{
  "importedAt": "2026-12-17",
  "comparedTo": "2026-12-10",
  "minGroup": 3,
  "pv": { "added": 12, "addedKwp": 84.2, "removed": 2, "removedKwp": null },
  "balcony": { "added": 5, "addedKwp": 4.1 },
  "storage": { "added": 7, "addedKwh": 63.0, "removed": 0, "removedKwh": null }
}
```

- [ ] **Step 1: Write the failing unit test**

`tests/Unit/Api/ChangesProviderTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\ChangesProvider;
use App\Import\UnitChanges;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class ChangesProviderTest extends TestCase
{
    private static function changes(int $pvAdded = 12, int $pvRemoved = 2, int $storageAdded = 0): UnitChanges
    {
        return new UnitChanges(
            comparedTo: new DateTimeImmutable('2026-12-09T23:30:00+00:00'),
            pvAdded: $pvAdded,
            pvAddedKwp: 0.1 + 0.2 + 84.0,
            balconyAdded: 3,
            balconyAddedKwp: 2.44,
            pvRemoved: $pvRemoved,
            pvRemovedKwp: 9.5,
            storageAdded: $storageAdded,
            storageAddedKwh: 7.0,
            storageRemoved: 0,
            storageRemovedKwh: 0.0,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(UnitChanges $changes): array
    {
        return ChangesProvider::present(
            $changes,
            new DateTimeImmutable('2026-12-16T23:30:00+00:00'),
            new DateTimeZone('Europe/Berlin'),
            3,
        );
    }

    public function testShape(): void
    {
        static::assertSame([
            'importedAt' => '2026-12-17',
            'comparedTo' => '2026-12-10',
            'minGroup' => 3,
            'pv' => ['added' => 12, 'addedKwp' => 84.3, 'removed' => 2, 'removedKwp' => null],
            'balcony' => ['added' => 3, 'addedKwp' => 2.4],
            'storage' => ['added' => 0, 'addedKwh' => null, 'removed' => 0, 'removedKwh' => null],
        ], self::present(self::changes()));
    }

    public function testThreshold(): void
    {
        foreach ([0 => null, 1 => null, 2 => null, 3 => 7.0] as $count => $expected) {
            $data = self::present(self::changes(storageAdded: $count));
            static::assertIsArray($data['storage']);
            static::assertSame($expected, $data['storage']['addedKwh'], sprintf('%d storage units', $count));
        }
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Unit/Api/ChangesProviderTest.php`
Expected: FAIL with `Class "App\Api\ChangesProvider" not found`.

- [ ] **Step 3: Add the config parameter**

In `config/packages/singoldstrom.yaml`, below `app.mastr.min_kwp_for_coordinates: 30.0`:

```yaml
    # „Neu seit dem letzten Import“: Gruppen mit weniger Anlagen zeigen keine Leistung (keine Einzelanlagen erkennbar)
    app.mastr.ticker_min_group: 3
```

- [ ] **Step 4: Write `ChangesProvider`**

`src/Api/ChangesProvider.php`:

```php
<?php

declare(strict_types=1);

namespace App\Api;

use App\Enum\ImportType;
use App\Import\UnitChanges;
use App\Repository\ImportRunRepository;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Additions and removals of the latest successful MaStR import for the „Neu seit dem letzten Import“ sentence.
 * Groups smaller than the threshold carry no capacity, so no single unit can be recognised.
 *
 * @phpstan-type Changes array{importedAt: string, comparedTo: string, minGroup: int, pv: array{added: int, addedKwp: ?float, removed: int, removedKwp: ?float}, balcony: array{added: int, addedKwp: ?float}, storage: array{added: int, addedKwh: ?float, removed: int, removedKwh: ?float}}
 */
final readonly class ChangesProvider
{
    public function __construct(
        private ImportRunRepository $importRuns,
        private LocalTime $time,
        #[Autowire('%app.mastr.ticker_min_group%')]
        private int $minGroup,
    ) {}

    /**
     * @return Changes|null
     */
    public function latest(): ?array
    {
        $run = $this->importRuns->findLatestSuccessful(ImportType::Mastr);
        $changes = $run?->changes();
        if (null === $run || null === $changes) {
            return null;
        }

        return self::present($changes, $run->startedAt, $this->time->zone, $this->minGroup);
    }

    /**
     * @return Changes
     */
    public static function present(
        UnitChanges $changes,
        DateTimeImmutable $importedAt,
        DateTimeZone $zone,
        int $minGroup,
    ): array {
        $capacity = static fn(int $count, float $value): ?float => $count > 0 && $count >= $minGroup
            ? round($value, 1)
            : null;

        return [
            'importedAt' => $importedAt->setTimezone($zone)->format('Y-m-d'),
            'comparedTo' => $changes->comparedTo->setTimezone($zone)->format('Y-m-d'),
            'minGroup' => $minGroup,
            'pv' => [
                'added' => $changes->pvAdded,
                'addedKwp' => $capacity($changes->pvAdded, $changes->pvAddedKwp),
                'removed' => $changes->pvRemoved,
                'removedKwp' => $capacity($changes->pvRemoved, $changes->pvRemovedKwp),
            ],
            'balcony' => [
                'added' => $changes->balconyAdded,
                'addedKwp' => $capacity($changes->balconyAdded, $changes->balconyAddedKwp),
            ],
            'storage' => [
                'added' => $changes->storageAdded,
                'addedKwh' => $capacity($changes->storageAdded, $changes->storageAddedKwh),
                'removed' => $changes->storageRemoved,
                'removedKwh' => $capacity($changes->storageRemoved, $changes->storageRemovedKwh),
            ],
        ];
    }
}
```

If Mago rejects the `@phpstan-type` alias, inline the array shape in both `@return` tags.

- [ ] **Step 5: Run unit test to verify it passes**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Unit/Api/ChangesProviderTest.php`
Expected: PASS.

- [ ] **Step 6: Write the failing functional tests**

In `tests/Functional/Api/DashboardApiTest.php`:

1. Change the empty-database assertion (currently `static::assertSame('{"years":[]}', …)`) to:

```php
        static::assertSame('{"years":[],"latestChanges":null}', $client->getResponse()->getContent());
```

2. In `testBuildout()` (the test that calls `$this->world(false)` and reads `/api/buildout`), add after the existing assertions:

```php
        // Only one import so far: nothing to compare with
        static::assertNull($this->get('/api/buildout')['latestChanges']);
```

3. Add a new test (add `use App\Import\MastrImporter;` if not imported):

```php
    public function testBuildoutLatestChanges(): void
    {
        $this->world(false);
        $payload = json_decode(
            (string) file_get_contents(__DIR__ . '/../../Fixtures/mastr/mastr-schwabmuenchen.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        static::assertIsArray($payload);
        static::assertIsArray($payload['pvUnits']);
        foreach (['SEE900000000011', 'SEE900000000012', 'SEE900000000013'] as $number) {
            $payload['pvUnits'][] = ['mastrNumber' => $number, 'grossKwp' => 0.8, 'status' => 'operating', 'location' => 'balcony'];
        }
        $importer = static::getContainer()->get(MastrImporter::class);
        static::assertInstanceOf(MastrImporter::class, $importer);
        $importer->import($payload);

        $changes = $this->get('/api/buildout')['latestChanges'];
        static::assertIsArray($changes);
        static::assertSame(3, $changes['minGroup']);
        static::assertSame(['added' => 3, 'addedKwp' => 2.4, 'removed' => 0, 'removedKwp' => null], $changes['pv']);
        static::assertSame(['added' => 3, 'addedKwp' => 2.4], $changes['balcony']);
        static::assertSame(['added' => 0, 'addedKwh' => null, 'removed' => 0, 'removedKwh' => null], $changes['storage']);
        static::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $changes['comparedTo']);
    }
```

- [ ] **Step 7: Run to verify they fail**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Functional/Api/DashboardApiTest.php`
Expected: FAIL (`latestChanges` key missing).

- [ ] **Step 8: Wire into the controller**

In `src/Controller/Api/DashboardController.php` import `App\Api\ChangesProvider`, add `private ChangesProvider $changes,` to the constructor and change `buildout()`:

```php
    public function buildout(): JsonResponse
    {
        return self::json(['years' => $this->buildout->years(), 'latestChanges' => $this->changes->latest()]);
    }
```

- [ ] **Step 9: Run tests to verify they pass**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit`
Expected: OK, whole suite green.

- [ ] **Step 10: Mago**

Run: `vendor/bin/mago format && vendor/bin/mago lint && vendor/bin/mago analyze`
Expected: no issues.

- [ ] **Step 11: Commit**

```bash
git add src/Api/ChangesProvider.php src/Controller/Api/DashboardController.php config/packages/singoldstrom.yaml tests/Unit/Api/ChangesProviderTest.php tests/Functional/Api/DashboardApiTest.php
git commit -m "feat(api): add the latest unit changes to the buildout endpoint"
```

---

### Task 5: Sentence builder in the frontend

**Files:**
- Modify: `frontend/src/api/types.ts` (interface `Buildout`, around line 73)
- Modify: `frontend/src/test/fixtures.ts` (const `buildout`, around line 42)
- Create: `frontend/src/components/dashboard/newThisWeekText.ts`
- Test: `frontend/src/components/dashboard/newThisWeekText.test.ts`

**Interfaces:**
- Consumes: JSON shape from Task 4
- Produces:
  - `export interface LatestChanges` in `frontend/src/api/types.ts`
  - `Buildout.latestChanges: LatestChanges | null`
  - `export function newThisWeekText(changes: LatestChanges | null): string | null`
  - `export const latestChanges: LatestChanges` in `frontend/src/test/fixtures.ts`

- [ ] **Step 1: Add the types**

In `frontend/src/api/types.ts`, before `export interface Buildout`:

```ts
export interface LatestChanges {
  /** Datum des letzten erfolgreichen MaStR-Imports (YYYY-MM-DD) */
  importedAt: string;
  /** Datum des Imports davor, mit dem verglichen wurde (YYYY-MM-DD) */
  comparedTo: string;
  /** Gruppen mit weniger Anlagen haben keine Leistung (null) */
  minGroup: number;
  pv: { added: number; addedKwp: number | null; removed: number; removedKwp: number | null };
  balcony: { added: number; addedKwp: number | null };
  storage: { added: number; addedKwh: number | null; removed: number; removedKwh: number | null };
}
```

and change `Buildout` to:

```ts
export interface Buildout {
  years: BuildoutYear[];
  latestChanges: LatestChanges | null;
}
```

- [ ] **Step 2: Add the fixture**

In `frontend/src/test/fixtures.ts` add `LatestChanges` to the type import from `../api/types`, add above `export const buildout`:

```ts
export const latestChanges: LatestChanges = {
  importedAt: '2026-12-17',
  comparedTo: '2026-12-10',
  minGroup: 3,
  pv: { added: 12, addedKwp: 84.2, removed: 2, removedKwp: null },
  balcony: { added: 5, addedKwp: 4.1 },
  storage: { added: 7, addedKwh: 63, removed: 0, removedKwh: null },
};
```

and add `latestChanges,` as a property of the `buildout` object (after `years: …`).

- [ ] **Step 3: Write the failing test**

`frontend/src/components/dashboard/newThisWeekText.test.ts`:

```ts
import { describe, expect, it } from 'vitest';
import type { LatestChanges } from '../../api/types';
import { latestChanges } from '../../test/fixtures';
import { newThisWeekText } from './newThisWeekText';

const none: LatestChanges = {
  ...latestChanges,
  pv: { added: 0, addedKwp: null, removed: 0, removedKwp: null },
  balcony: { added: 0, addedKwp: null },
  storage: { added: 0, addedKwh: null, removed: 0, removedKwh: null },
};

describe('newThisWeekText', () => {
  it('returns null without changes', () => {
    expect(newThisWeekText(null)).toBeNull();
  });

  it('builds the full sentence', () => {
    expect(newThisWeekText(latestChanges)).toBe(
      'Seit dem 10.12.2026: 12 neue Anlagen mit zusammen 84 kWp, davon 5 Balkonkraftwerke. Dazu 7 neue Speicher mit 63 kWh. 2 Anlagen außer Betrieb.',
    );
  });

  it('says so when nothing changed', () => {
    expect(newThisWeekText(none)).toBe('Seit dem 10.12.2026 keine neuen Anlagen im Register.');
  });

  it('uses the singular', () => {
    expect(
      newThisWeekText({
        ...none,
        pv: { added: 1, addedKwp: null, removed: 1, removedKwp: null },
        balcony: { added: 1, addedKwp: null },
        storage: { added: 1, addedKwh: null, removed: 1, removedKwh: null },
      }),
    ).toBe('Seit dem 10.12.2026: 1 neue Anlage, davon 1 Balkonkraftwerk. Dazu 1 neuer Speicher. 1 Anlage außer Betrieb. 1 Speicher außer Betrieb.');
  });

  it('leaves out capacities the API withheld', () => {
    expect(newThisWeekText({ ...none, pv: { added: 2, addedKwp: null, removed: 0, removedKwp: null } })).toBe(
      'Seit dem 10.12.2026: 2 neue Anlagen.',
    );
  });

  it('starts with storage when no solar unit was added', () => {
    expect(newThisWeekText({ ...none, storage: { added: 3, addedKwh: 21, removed: 0, removedKwh: null } })).toBe(
      'Seit dem 10.12.2026: 3 neue Speicher mit 21 kWh.',
    );
  });

  it('shows removals with capacity for large groups', () => {
    expect(
      newThisWeekText({
        ...none,
        pv: { added: 0, addedKwp: null, removed: 4, removedKwp: 31.5 },
        storage: { added: 0, addedKwh: null, removed: 3, removedKwh: 30 },
      }),
    ).toBe('Seit dem 10.12.2026: 4 Anlagen mit 32 kWp außer Betrieb. 3 Speicher mit 30 kWh außer Betrieb.');
  });

  it('formats large numbers the German way', () => {
    expect(newThisWeekText({ ...none, pv: { added: 1250, addedKwp: 1234.5, removed: 0, removedKwp: null } })).toBe(
      'Seit dem 10.12.2026: 1.250 neue Anlagen mit zusammen 1,2 MWp.',
    );
  });
});
```

- [ ] **Step 4: Run test to verify it fails**

Run (sandbox, in `/tmp/fe` after syncing): `npx vitest run src/components/dashboard/newThisWeekText.test.ts`
Docker: `make npm-test`
Expected: FAIL with `Failed to resolve import "./newThisWeekText"`.

- [ ] **Step 5: Write the implementation**

`frontend/src/components/dashboard/newThisWeekText.ts`:

```ts
import type { LatestChanges } from '../../api/types';
import { formatDate, formatEnergy, formatNumber, formatPeak } from '../../lib/format';

function units(count: number, singular: string, plural: string): string {
  return `${formatNumber(count)} ${count === 1 ? singular : plural}`;
}

/** „Seit dem 10.12.2026: 12 neue Anlagen mit zusammen 84 kWp, …“; null, wenn es nichts zu vergleichen gibt */
export function newThisWeekText(changes: LatestChanges | null): string | null {
  if (changes === null) {
    return null;
  }
  const { pv, balcony, storage } = changes;
  const since = formatDate(changes.comparedTo);
  const parts: string[] = [];

  if (pv.added > 0) {
    let text = units(pv.added, 'neue Anlage', 'neue Anlagen');
    if (pv.addedKwp !== null) {
      text += ` mit zusammen ${formatPeak(pv.addedKwp)}`;
    }
    if (balcony.added > 0) {
      text += `, davon ${units(balcony.added, 'Balkonkraftwerk', 'Balkonkraftwerke')}`;
    }
    parts.push(`${text}.`);
  }
  if (storage.added > 0) {
    let text = units(storage.added, 'neuer Speicher', 'neue Speicher');
    if (storage.addedKwh !== null) {
      text += ` mit ${formatEnergy(storage.addedKwh)}`;
    }
    parts.push(pv.added > 0 ? `Dazu ${text}.` : `${text}.`);
  }
  if (pv.removed > 0) {
    const capacity = pv.removedKwp === null ? '' : ` mit ${formatPeak(pv.removedKwp)}`;
    parts.push(`${units(pv.removed, 'Anlage', 'Anlagen')}${capacity} außer Betrieb.`);
  }
  if (storage.removed > 0) {
    const capacity = storage.removedKwh === null ? '' : ` mit ${formatEnergy(storage.removedKwh)}`;
    parts.push(`${units(storage.removed, 'Speicher', 'Speicher')}${capacity} außer Betrieb.`);
  }

  return parts.length === 0 ? `Seit dem ${since} keine neuen Anlagen im Register.` : `Seit dem ${since}: ${parts.join(' ')}`;
}
```

- [ ] **Step 6: Run tests and typecheck**

Run (sandbox `/tmp/fe`): `npx vitest run && npx tsc --noEmit`
Docker: `make npm-test && make typecheck`
Expected: all tests PASS, no type errors.

- [ ] **Step 7: Commit**

```bash
git add frontend/src/api/types.ts frontend/src/test/fixtures.ts frontend/src/components/dashboard/newThisWeekText.ts frontend/src/components/dashboard/newThisWeekText.test.ts
git commit -m "feat(frontend): build the new this week sentence"
```

---

### Task 6: Show the sentence in the „Ausbau“ card

**Files:**
- Create: `frontend/src/components/dashboard/NewThisWeek.tsx`
- Test: `frontend/src/components/dashboard/NewThisWeek.test.tsx`
- Modify: `frontend/src/components/dashboard/BuildoutChart.tsx:26` (props) and `:42-46` (below the header `div`)
- Modify: `frontend/src/pages/HomePage.tsx:74`
- Test: `frontend/src/pages/HomePage.test.tsx`

**Interfaces:**
- Consumes: `newThisWeekText()`, `LatestChanges`, fixture `latestChanges` (Task 5)
- Produces: `export function NewThisWeek({ changes }: { changes: LatestChanges | null })`; `BuildoutChart` prop `latestChanges?: LatestChanges | null`

- [ ] **Step 1: Write the failing tests**

`frontend/src/components/dashboard/NewThisWeek.test.tsx`:

```tsx
import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { latestChanges } from '../../test/fixtures';
import { NewThisWeek } from './NewThisWeek';

describe('NewThisWeek', () => {
  it('renders the sentence', () => {
    render(<NewThisWeek changes={latestChanges} />);
    expect(screen.getByTestId('new-this-week')).toHaveTextContent('Seit dem 10.12.2026: 12 neue Anlagen');
  });

  it('renders nothing without changes', () => {
    const { container } = render(<NewThisWeek changes={null} />);
    expect(container).toBeEmptyDOMElement();
  });
});
```

In `frontend/src/pages/HomePage.test.tsx`, inside `renders the dashboard from the API`, after the `Ausbau` heading assertion:

```tsx
    expect(screen.getByTestId('new-this-week')).toHaveTextContent('davon 5 Balkonkraftwerke');
```

- [ ] **Step 2: Run tests to verify they fail**

Run (sandbox `/tmp/fe`): `npx vitest run src/components/dashboard/NewThisWeek.test.tsx src/pages/HomePage.test.tsx`
Expected: FAIL (`./NewThisWeek` not found; `new-this-week` not in the page).

- [ ] **Step 3: Write the component**

`frontend/src/components/dashboard/NewThisWeek.tsx`:

```tsx
import type { LatestChanges } from '../../api/types';
import { newThisWeekText } from './newThisWeekText';

/** Ein Satz zu Zu- und Abgängen seit dem vorigen MaStR-Import, nur zusammengefasst */
export function NewThisWeek({ changes }: { changes: LatestChanges | null }) {
  const text = newThisWeekText(changes);
  if (text === null) {
    return null;
  }

  return (
    <p className="mb-4 text-sm text-muted" data-testid="new-this-week">
      {text}
    </p>
  );
}
```

- [ ] **Step 4: Use it in `BuildoutChart`**

In `frontend/src/components/dashboard/BuildoutChart.tsx`:

- add imports `import type { LatestChanges } from '../../api/types';` (merge with the existing `BuildoutYear` type import if there is one) and `import { NewThisWeek } from './NewThisWeek';`
- change the signature to:

```tsx
export function BuildoutChart({
  years,
  currentYear,
  fromYear = 2005,
  latestChanges = null,
}: {
  years: BuildoutYear[];
  currentYear: number;
  fromYear?: number;
  latestChanges?: LatestChanges | null;
}) {
```

- directly after the closing `</div>` of the header block (`<div className="mb-4 flex flex-wrap items-center justify-between gap-3">` … `</div>`, which holds the `Ausbau` heading and the mode buttons), insert:

```tsx
      <NewThisWeek changes={latestChanges} />
```

- [ ] **Step 5: Pass the data from `HomePage`**

In `frontend/src/pages/HomePage.tsx` change line 74 to:

```tsx
            <BuildoutChart years={buildout.data.years} currentYear={summary.data.year} latestChanges={buildout.data.latestChanges} />
```

- [ ] **Step 6: Run tests, coverage and typecheck**

Run (sandbox `/tmp/fe`): `npx vitest run --coverage && npx tsc --noEmit`
Docker: `make npm-coverage && make typecheck`
Expected: all tests PASS, coverage ≥ 80 % in every category, no type errors.

- [ ] **Step 7: Visual check**

On the user's machine: `make up`, `make db-reset`, `make fixtures`, then import the MaStR data a second time with a changed file (or `make mastr-import` twice after a real extract) and open http://localhost:8080 in light and dark mode at 320 px and desktop width. The sentence sits below the „Ausbau“ heading, wraps without horizontal scrolling and uses the muted text color. In the sandbox this check is not possible; say so in the report.

- [ ] **Step 8: Commit**

```bash
git add frontend/src/components/dashboard/NewThisWeek.tsx frontend/src/components/dashboard/NewThisWeek.test.tsx frontend/src/components/dashboard/BuildoutChart.tsx frontend/src/pages/HomePage.tsx frontend/src/pages/HomePage.test.tsx
git commit -m "feat(ui): show the new this week sentence above the buildout chart"
```

---

### Task 7: Explain it on `/ueber` and tick the plan

**Files:**
- Modify: `frontend/src/pages/AboutPage.tsx:119-123` (section „Grenzen“)
- Test: `frontend/src/pages/AboutPage.test.tsx`
- Modify: `docs/PLAN.md:276`

- [ ] **Step 1: Write the failing test**

Add to the first `it(...)` in `frontend/src/pages/AboutPage.test.tsx` that renders the page (after the page is loaded):

```tsx
    expect(screen.getByText(/vergleicht zwei wöchentliche Abzüge des Marktstammdatenregisters/)).toBeInTheDocument();
```

- [ ] **Step 2: Run to verify it fails**

Run (sandbox `/tmp/fe`): `npx vitest run src/pages/AboutPage.test.tsx`
Expected: FAIL (`Unable to find an element with the text`).

- [ ] **Step 3: Add the paragraph**

In `frontend/src/pages/AboutPage.tsx`, inside the „Grenzen“ section, after the existing `<p>…</p>`:

```tsx
      <p>
        „Neu seit dem letzten Import“ vergleicht zwei wöchentliche Abzüge des Marktstammdatenregisters. Neu ist eine Anlage, sobald
        sie dort als in Betrieb geführt wird, auch wenn sie schon länger läuft: Viele Anlagen werden erst Wochen oder Monate nach
        der Inbetriebnahme eingetragen. Gruppen mit weniger als drei Anlagen nennen wir ohne Leistung, damit keine einzelne Anlage
        erkennbar ist.
      </p>
```

- [ ] **Step 4: Run tests**

Run (sandbox `/tmp/fe`): `npx vitest run && npx tsc --noEmit`
Expected: PASS.

- [ ] **Step 5: Tick the plan**

In `docs/PLAN.md` line 276 change `- [ ] **„Neu diese Woche“-Ticker:**` to `- [x] **„Neu diese Woche“-Ticker:**` and append to the end of that line: ` (umgesetzt am 19.12.2026, Entwurf: `docs/superpowers/specs/2026-12-19-new-this-week-design.md`)`.

- [ ] **Step 6: Commit**

```bash
git add frontend/src/pages/AboutPage.tsx frontend/src/pages/AboutPage.test.tsx docs/PLAN.md
git commit -m "docs: explain the new this week sentence and close the plan item"
```

---

### Final check

- [ ] `DATABASE_URL="sqlite:////tmp/singold_test.db" php -d pcov.enabled=1 bin/phpunit --coverage-text` (if pcov is available) or `make coverage` → ≥ 80 %.
- [ ] `vendor/bin/mago lint && vendor/bin/mago format --check && vendor/bin/mago analyze` → clean.
- [ ] Frontend `npx vitest run --coverage && npx tsc --noEmit` → green, ≥ 80 %.
- [ ] `git status` clean, no `/tmp` helpers or `.env*.local` in the project; delete `/tmp/fe` and `/tmp/singold_test.db`.
- [ ] Report to the user what could not be checked in the sandbox (MariaDB migration / `doctrine:schema:validate`, visual check).
