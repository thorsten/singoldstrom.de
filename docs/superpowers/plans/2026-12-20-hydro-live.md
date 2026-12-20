# Wasserkraft live – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Estimate the current output of the hydropower units in Schwabmünchen from the river gauges Türkheim (Wertach) and Langerringen (Singold) and show it as its own figure next to the sun.

**Architecture:** The 15-minute irradiance cron calls a new `RiverFlowUpdater` at most once an hour; it scrapes the HND discharge tables into a new `river_flow` table. A pure `HydroModel` turns flow into power (`netKw × min(1, Q ÷ Q_design)`); `HydroProvider` serves `GET /api/hydro` and a live value for `/api/mix`. `Q_design` per gauge is calibrated once with `app:hydro:calibrate` from GKD daily means and lives in the config. The frontend adds a card, a line in the day chart and a sentence in the city mix; no existing PV figure changes.

**Tech Stack:** Symfony 8, PHP 8.5, Doctrine DBAL/ORM, MariaDB; React 19, TypeScript strict, Tailwind 4, Recharts, Vitest; PHPUnit 13, Mago.

**Spec:** `docs/superpowers/specs/2026-12-20-hydro-live-design.md`

## Global Constraints

- UI and docs in German; code, identifiers and commits in English. Conventional Commits, allowed scopes only (`api`, `import`, `mastr`, `charging`, `estimation`, `frontend`, `ui`, `docker`, `deploy`, `deps`), no `Co-Authored-By`.
- No cookies, no tracking, no third-party scripts. The browser only talks to singoldstrom.de.
- No new Composer or npm packages.
- No `any` in the frontend.
- The API gives only the sum over all units, never a value per unit. The config holds MaStR numbers and gauge keys, no operator names.
- All assumptions live in `config/packages/singoldstrom.yaml` and appear on `/methodik` and in `/api/meta`.
- External HTTP calls are always mocked in tests. Fixtures in `tests/Fixtures/hnd/` and `tests/Fixtures/gkd/`.
- Migrations are written for MariaDB. Last used version: `Version20261220200000`. This plan uses `Version20261220300000`; run `ls src/Migrations` before creating it and take the next free number if it is taken.
- Timestamps are stored as UTC wall time in zone-less `DATETIME` columns; local days are Europe/Berlin via `App\Api\LocalTime`.
- Power is computed from the **net** capacity (`HydroUnit::$netKw`), like the city mix.
- Existing PV figures (self-sufficiency, records, review, scenario, CO₂, best times, widget, kiosk, `/api/now`) must not change.
- No user-agent with contact details for HND requests.
- Coverage stays at 80 % or more in backend and frontend.
- The source appears in the footer and in `/api/meta`.

## Checks in the sandbox

The sandbox has no Docker and shares the project directory with the Mac. Run these instead of the git hooks and commit with `--no-verify` (the hooks cannot run here: `tsc` needs Linux `node_modules`, commitlint is not installed). If `vendor/bin/mago` does not run here either, say so in the report.

```bash
# Backend
vendor/bin/mago lint && vendor/bin/mago fmt --check && vendor/bin/mago analyze
rm -f /tmp/singold_test.db; DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit; rm -f /tmp/singold_test.db

# Frontend (Linux copy in a fresh temp dir; never write node_modules or helpers into the project)
D=$(mktemp -d /tmp/singold-fe-XXXX); rsync -a --exclude node_modules --exclude coverage frontend/ $D/ \
  && (cd $D && npm ci && npx tsc --noEmit -p . && npx vitest run --coverage)
```

Not checkable here and to be named in the final report: `doctrine:schema:validate` against MariaDB, the Vite build, commitlint. With Docker (on the Mac) use `make precommit` and `make check` instead.

## Review Focus

1. **HND delivers a row without a number** (empty cell, `--`, a dash) or a value with a thousands dot. Such rows are skipped, the rest is stored; a page with no valid row at all fails the run. Tests in Task 3.
2. **One gauge is down while the other answers.** The good gauge is stored, the run is failed, and the power is `null` rather than a sum that is too small. Tests in Tasks 4 and 6.
3. **HND keeps answering, but the newest value is hours old** (gauge outage with a healthy page). The power must become `null` after `app.hydro.max_age_minutes`, although the import run is green. Test in Task 6.
4. **The last Sunday in October: local times 02:00–02:45 appear twice.** Both rows map to one UTC instant; the upsert must not fail on the unique key. Test in Task 3 (client) and Task 2 (repository, same timestamp twice).
5. **A new hydropower unit appears in the MaStR, or a configured unit is decommissioned.** The new one does not count and is reported on `/status`; the decommissioned one is ignored without an error. Tests in Tasks 6 and 8.

---

### Task 1: Config, `ImportType::Hydro` and `HydroConfig`

**Files:**
- Modify: `config/packages/singoldstrom.yaml` (new block after `app.heat_pump.*`, test overrides in `when@test`)
- Modify: `src/Enum/ImportType.php`
- Create: `src/Hydro/HydroConfig.php`
- Test: `tests/Unit/Hydro/HydroConfigTest.php`

**Interfaces:**
- Produces: `App\Hydro\HydroConfig` with public readonly properties `fullLoadHours: int`, `fullLoadHoursSource: string`, `calibrationYears: int`, `maxAgeMinutes: int`, `license: string`, and methods `gaugeKeys(): list<string>`, `url(string $gauge): string`, `designFlow(string $gauge): ?float`, `gaugeOf(string $mastrNumber): ?string`, `gauges(): list<array{key: string, name: string, river: string, designFlowM3s: ?float}>`, `assumptions(): array{fullLoadHours: int, source: string, calibrationYears: int, maxAgeMinutes: int, gauges: list<array{key: string, name: string, river: string, designFlowM3s: ?float}>}`.
- Produces: `App\Enum\ImportType::Hydro` with value `'hydro'`.

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Hydro;

use App\Hydro\HydroConfig;
use PHPUnit\Framework\TestCase;

final class HydroConfigTest extends TestCase
{
    private static function config(): HydroConfig
    {
        return new HydroConfig(
            [
                'tuerkheim' => ['name' => 'Türkheim', 'river' => 'Wertach', 'url' => 'https://hnd.test/t', 'design_flow' => 12],
                'langerringen' => ['name' => 'Langerringen', 'river' => 'Singold', 'url' => 'https://hnd.test/l', 'design_flow' => null],
            ],
            ['SEE1' => 'tuerkheim', 'SEE2' => 'langerringen', 'SEE3' => 'nowhere'],
            4132,
            'Quelle',
            10,
            180,
            'CC BY 4.0',
        );
    }

    public function testGaugesAndAssignments(): void
    {
        $config = self::config();

        static::assertSame(['tuerkheim', 'langerringen'], $config->gaugeKeys());
        static::assertSame('https://hnd.test/t', $config->url('tuerkheim'));
        static::assertSame(12.0, $config->designFlow('tuerkheim'));
        static::assertNull($config->designFlow('langerringen'));
        static::assertNull($config->designFlow('unknown'));
        static::assertSame('tuerkheim', $config->gaugeOf('SEE1'));
        // A unit pointing at a gauge that is not configured counts as unassigned
        static::assertNull($config->gaugeOf('SEE3'));
        static::assertNull($config->gaugeOf('SEE9'));
    }

    public function testAssumptionsForTheApi(): void
    {
        static::assertSame(
            [
                'fullLoadHours' => 4132,
                'source' => 'Quelle',
                'calibrationYears' => 10,
                'maxAgeMinutes' => 180,
                'gauges' => [
                    ['key' => 'tuerkheim', 'name' => 'Türkheim', 'river' => 'Wertach', 'designFlowM3s' => 12.0],
                    ['key' => 'langerringen', 'name' => 'Langerringen', 'river' => 'Singold', 'designFlowM3s' => null],
                ],
            ],
            self::config()->assumptions(),
        );
    }
}
```

- [ ] **Step 2: Run it to see it fail**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Unit/Hydro/HydroConfigTest.php`
Expected: FAIL, class `App\Hydro\HydroConfig` not found.

- [ ] **Step 3: Add the config**

In `config/packages/singoldstrom.yaml`, directly after the `app.heat_pump.*` lines:

```yaml
    # Wasserkraft live (Schätzung aus Abflusspegeln): Leistung je Anlage = Nennleistung netto × min(1, Q ÷ Q_Ausbau).
    # Volllaststunden aus dem Energienutzungsplan: 21.361 MWh/a ÷ 5.170 kW (Entscheidung des Betreibers, 20.12.2026)
    app.hydro.full_load_hours: 4132
    app.hydro.full_load_hours_source: 'Energienutzungsplan (bifa, 27.03.2025), Tabelle 29: 21.361 MWh/a bei 5.170 kW'
    # Abfluss höchstens so oft abrufen (läuft im 15-Minuten-Cron der Einstrahlung mit)
    app.hydro.interval_minutes: 60
    # Älterer Abfluss gilt nicht mehr als „jetzt“
    app.hydro.max_age_minutes: 180
    # Kalibrierung über die letzten vollen Kalenderjahre der GKD-Tageswerte (app:hydro:calibrate)
    app.hydro.calibration_years: 10
    # Zeilen in river_flow, die älter sind, werden gelöscht
    app.hydro.retention_days: 400
    # Lizenz der Pegeldaten: laut GKD-Download CC BY 4.0; Nutzungsbedingungen des HND vom Betreiber gegenzulesen
    app.hydro.license: 'CC BY 4.0'
    # design_flow (Ausbauabfluss in m³/s) kommt aus app:hydro:calibrate; ohne Wert gibt es keine Schätzung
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
    # MaStR-Nummer => Pegel (Zuordnung vom Betreiber am 20.12.2026 bestätigt). Keine Betreibernamen
    app.hydro.units:
        SEE989743813804: tuerkheim
        SEE907913889855: langerringen
        SEE969245981102: langerringen
        SEE993568080037: langerringen
        SEE924626544192: langerringen
        SEE982604872385: langerringen
    # Statusseite, Abfluss: Gelb bzw. Rot ab diesem Alter des letzten erfolgreichen Abrufs
    app.status.hydro_warn_minutes: 180
    app.status.hydro_error_minutes: 720
```

In the `when@test` block at the end of the same file add (the MaStR test fixture has the hydropower units `SEE900000000201` with 150 kW and `SEE900000000202` with 11 kW; the second one stays unassigned on purpose):

```yaml
        app.hydro.gauges:
            tuerkheim: { name: 'Türkheim', river: 'Wertach', url: 'https://hnd.test/tuerkheim', design_flow: 10.0 }
            langerringen: { name: 'Langerringen', river: 'Singold', url: 'https://hnd.test/langerringen', design_flow: 1.0 }
        app.hydro.units:
            SEE900000000201: tuerkheim
```

- [ ] **Step 4: Add the enum case**

In `src/Enum/ImportType.php` add after `ReferenceYear`:

```php
    case Hydro = 'hydro';
```

- [ ] **Step 5: Write `src/Hydro/HydroConfig.php`**

```php
<?php

declare(strict_types=1);

namespace App\Hydro;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Gauges, the assignment of MaStR units to gauges and the assumptions of the hydropower estimate (config).
 *
 * @phpstan-type Gauge array{key: string, name: string, river: string, designFlowM3s: ?float}
 */
final readonly class HydroConfig
{
    /**
     * @param array<string, array{name: string, river: string, url: string, design_flow: float|int|null}> $gauges
     * @param array<string, string> $units MaStR number => gauge key
     */
    public function __construct(
        #[Autowire('%app.hydro.gauges%')]
        private array $gauges,
        #[Autowire('%app.hydro.units%')]
        private array $units,
        #[Autowire('%app.hydro.full_load_hours%')]
        public int $fullLoadHours,
        #[Autowire('%app.hydro.full_load_hours_source%')]
        public string $fullLoadHoursSource,
        #[Autowire('%app.hydro.calibration_years%')]
        public int $calibrationYears,
        #[Autowire('%app.hydro.max_age_minutes%')]
        public int $maxAgeMinutes,
        #[Autowire('%app.hydro.license%')]
        public string $license,
    ) {}

    /**
     * @return list<string>
     */
    public function gaugeKeys(): array
    {
        return array_keys($this->gauges);
    }

    public function url(string $gauge): string
    {
        return $this->gauges[$gauge]['url'];
    }

    public function designFlow(string $gauge): ?float
    {
        $value = $this->gauges[$gauge]['design_flow'] ?? null;

        return null === $value || $value <= 0 ? null : (float) $value;
    }

    /**
     * @return string|null null if the unit is not assigned or points at a gauge that is not configured
     */
    public function gaugeOf(string $mastrNumber): ?string
    {
        $gauge = $this->units[$mastrNumber] ?? null;

        return null !== $gauge && isset($this->gauges[$gauge]) ? $gauge : null;
    }

    /**
     * @return list<Gauge>
     */
    public function gauges(): array
    {
        $gauges = [];
        foreach ($this->gauges as $key => $gauge) {
            $gauges[] = [
                'key' => $key,
                'name' => $gauge['name'],
                'river' => $gauge['river'],
                'designFlowM3s' => $this->designFlow($key),
            ];
        }

        return $gauges;
    }

    /**
     * @return array{fullLoadHours: int, source: string, calibrationYears: int, maxAgeMinutes: int, gauges: list<Gauge>}
     */
    public function assumptions(): array
    {
        return [
            'fullLoadHours' => $this->fullLoadHours,
            'source' => $this->fullLoadHoursSource,
            'calibrationYears' => $this->calibrationYears,
            'maxAgeMinutes' => $this->maxAgeMinutes,
            'gauges' => $this->gauges(),
        ];
    }
}
```

- [ ] **Step 6: Run the test and the whole suite**

Run: `rm -f /tmp/singold_test.db; DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit`
Expected: PASS (the container still builds with the new parameters).

- [ ] **Step 7: Commit**

```bash
git add config/packages/singoldstrom.yaml src/Enum/ImportType.php src/Hydro/HydroConfig.php tests/Unit/Hydro/HydroConfigTest.php
git commit -m "feat(estimation): add the config for the hydropower estimate"
```

---

### Task 2: Table `river_flow` and `RiverFlowRepository`

**Files:**
- Create: `src/Entity/RiverFlow.php`
- Create: `src/Repository/RiverFlowRepository.php`
- Create: `src/Migrations/Version20261220300000.php`
- Test: `tests/Functional/Hydro/RiverFlowRepositoryTest.php`
- Check: `tests/Unit/Migrations/MigrationsTest.php` (read it first; if it lists migrations or tables, extend it in the same way as for `weather_hour`)

**Interfaces:**
- Produces: `App\Repository\RiverFlowRepository` with
  - `upsert(string $gauge, array $flows): int` (`$flows`: unix timestamp UTC => m³/s; returns rows written; an existing timestamp is overwritten),
  - `latest(string $gauge): ?array{at: DateTimeImmutable, flowM3s: float}`,
  - `between(string $gauge, DateTimeImmutable $fromUtc, DateTimeImmutable $toUtc): array<int, float>` (unix timestamp => m³/s for `[from, to)`, ascending),
  - `purgeBefore(DateTimeImmutable $before): int`.

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Functional\Hydro;

use App\Repository\RiverFlowRepository;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class RiverFlowRepositoryTest extends KernelTestCase
{
    private static function repository(): RiverFlowRepository
    {
        static::bootKernel();
        $repository = static::getContainer()->get(RiverFlowRepository::class);
        static::assertInstanceOf(RiverFlowRepository::class, $repository);

        return $repository;
    }

    public function testUpsertOverwritesAndKeepsGaugesApart(): void
    {
        $repository = self::repository();
        $t0 = new DateTimeImmutable('2026-12-17 10:00 UTC')->getTimestamp();

        static::assertNull($repository->latest('tuerkheim'));
        static::assertSame(0, $repository->upsert('tuerkheim', []));
        static::assertSame(2, $repository->upsert('tuerkheim', [$t0 => 8.0, $t0 + 900 => 8.5]));
        static::assertSame(1, $repository->upsert('langerringen', [$t0 => 0.9]));
        // HND corrects raw values later: the same instant again overwrites instead of violating the unique key
        static::assertSame(2, $repository->upsert('tuerkheim', [$t0 + 900 => 9.0, $t0 + 1800 => 9.5]));

        static::assertSame(
            [$t0 => 8.0, $t0 + 900 => 9.0, $t0 + 1800 => 9.5],
            $repository->between('tuerkheim', new DateTimeImmutable('@' . $t0), new DateTimeImmutable('@' . ($t0 + 2700))),
        );
        // The end is exclusive
        static::assertSame(
            [$t0 => 8.0],
            $repository->between('tuerkheim', new DateTimeImmutable('@' . $t0), new DateTimeImmutable('@' . ($t0 + 900))),
        );
        $latest = $repository->latest('tuerkheim');
        static::assertNotNull($latest);
        static::assertSame($t0 + 1800, $latest['at']->getTimestamp());
        static::assertSame(9.5, $latest['flowM3s']);
        static::assertSame(0.9, $repository->latest('langerringen')['flowM3s'] ?? null);
    }

    public function testPurgeRemovesOnlyOlderRows(): void
    {
        $repository = self::repository();
        $old = new DateTimeImmutable('2025-01-01 00:00 UTC')->getTimestamp();
        $new = new DateTimeImmutable('2026-12-17 10:00 UTC')->getTimestamp();
        $repository->upsert('tuerkheim', [$old => 1.0, $new => 2.0]);

        static::assertSame(1, $repository->purgeBefore(new DateTimeImmutable('2026-01-01 00:00 UTC')));
        static::assertSame([$new => 2.0], $repository->between(
            'tuerkheim',
            new DateTimeImmutable('2024-01-01 UTC'),
            new DateTimeImmutable('2027-01-01 UTC'),
        ));
    }
}
```

- [ ] **Step 2: Run it to see it fail**

Run: `rm -f /tmp/singold_test.db; DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Functional/Hydro/RiverFlowRepositoryTest.php`
Expected: FAIL, class `App\Repository\RiverFlowRepository` not found.

- [ ] **Step 3: Write the entity `src/Entity/RiverFlow.php`**

```php
<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\RiverFlowRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Discharge of a river gauge (HND Bayern) for the hydropower estimate. Written via DBAL by
 * RiverFlowRepository::upsert().
 */
#[ORM\Entity(repositoryClass: RiverFlowRepository::class)]
#[ORM\Table(name: 'river_flow')]
#[ORM\UniqueConstraint(name: 'uniq_river_flow_gauge_measured_at', columns: ['gauge', 'measured_at'])]
class RiverFlow
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    /** Key of the gauge in app.hydro.gauges */
    #[ORM\Column(length: 32)]
    public private(set) string $gauge;

    /** Time of the measurement, UTC */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public private(set) DateTimeImmutable $measuredAt;

    #[ORM\Column(name: 'flow_m3s', type: Types::FLOAT)]
    public private(set) float $flowM3s = 0.0;

    public function __construct(string $gauge, DateTimeImmutable $measuredAt, float $flowM3s)
    {
        $this->gauge = $gauge;
        $this->measuredAt = $measuredAt;
        $this->flowM3s = $flowM3s;
    }
}
```

- [ ] **Step 4: Write `src/Repository/RiverFlowRepository.php`**

```php
<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\RiverFlow;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Discharge per gauge, read and written through DBAL (UTC).
 *
 * @extends ServiceEntityRepository<RiverFlow>
 */
class RiverFlowRepository extends ServiceEntityRepository
{
    private const string FORMAT = 'Y-m-d H:i:s';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RiverFlow::class);
    }

    /**
     * Inserts or overwrites values: HND may correct raw values later.
     *
     * @param array<int, float> $flows unix timestamp (UTC) => m³/s
     *
     * @return int rows written
     */
    public function upsert(string $gauge, array $flows): int
    {
        if ([] === $flows) {
            return 0;
        }
        $connection = $this->getEntityManager()->getConnection();
        $existing = array_flip(array_map(
            static fn(mixed $value): string => (string) $value,
            $connection->fetchFirstColumn(
                'SELECT measured_at FROM river_flow WHERE gauge = ? AND measured_at BETWEEN ? AND ?',
                [$gauge, gmdate(self::FORMAT, min(array_keys($flows))), gmdate(self::FORMAT, max(array_keys($flows)))],
            ),
        ));

        return $connection->transactional(static function (Connection $connection) use ($gauge, $flows, $existing): int {
            foreach ($flows as $timestamp => $flow) {
                $at = gmdate(self::FORMAT, $timestamp);
                if (isset($existing[$at])) {
                    $connection->update('river_flow', ['flow_m3s' => $flow], ['gauge' => $gauge, 'measured_at' => $at]);
                    continue;
                }
                $connection->insert('river_flow', ['gauge' => $gauge, 'measured_at' => $at, 'flow_m3s' => $flow]);
            }

            return count($flows);
        });
    }

    /**
     * @return array{at: DateTimeImmutable, flowM3s: float}|null
     */
    public function latest(string $gauge): ?array
    {
        $row = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAssociative(
                'SELECT measured_at, flow_m3s FROM river_flow WHERE gauge = ? ORDER BY measured_at DESC LIMIT 1',
                [$gauge],
            );
        if (false === $row || !is_numeric($row['flow_m3s'])) {
            return null;
        }

        return [
            'at' => new DateTimeImmutable((string) $row['measured_at'], new DateTimeZone('UTC')),
            'flowM3s' => (float) $row['flow_m3s'],
        ];
    }

    /**
     * @return array<int, float> unix timestamp => m³/s for [from, to), ascending
     */
    public function between(string $gauge, DateTimeImmutable $fromUtc, DateTimeImmutable $toUtc): array
    {
        $utc = new DateTimeZone('UTC');
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllKeyValue(
                'SELECT measured_at, flow_m3s FROM river_flow WHERE gauge = ? AND measured_at >= ? AND measured_at < ? ORDER BY measured_at',
                [$gauge, $fromUtc->setTimezone($utc)->format(self::FORMAT), $toUtc->setTimezone($utc)->format(self::FORMAT)],
            );
        $result = [];
        foreach ($rows as $at => $flow) {
            if (!is_numeric($flow)) {
                continue;
            }
            $result[new DateTimeImmutable((string) $at, $utc)->getTimestamp()] = (float) $flow;
        }

        return $result;
    }

    public function purgeBefore(DateTimeImmutable $before): int
    {
        return (int) $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement('DELETE FROM river_flow WHERE measured_at < ?', [
                $before->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT),
            ]);
    }
}
```

- [ ] **Step 5: Write the migration `src/Migrations/Version20261220300000.php`**

Run `ls src/Migrations` first. If `Version20261220300000.php` exists, use the next free number and say so in the report.

```php
<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220300000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Discharge of the river gauges for the hydropower estimate';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');

        $this->addSql('CREATE TABLE river_flow (id INT AUTO_INCREMENT NOT NULL, gauge VARCHAR(32) NOT NULL, measured_at DATETIME NOT NULL, flow_m3s DOUBLE PRECISION NOT NULL, UNIQUE INDEX uniq_river_flow_gauge_measured_at (gauge, measured_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE river_flow');
    }
}
```

- [ ] **Step 6: Run the tests**

Run: `rm -f /tmp/singold_test.db; DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Functional/Hydro tests/Unit/Migrations`
Expected: PASS. The migration SQL itself is not exercised on SQLite; `doctrine:schema:validate` against MariaDB stays an open check for the final report.

- [ ] **Step 7: Commit**

```bash
git add src/Entity/RiverFlow.php src/Repository/RiverFlowRepository.php src/Migrations/Version20261220300000.php tests/Functional/Hydro/RiverFlowRepositoryTest.php
git commit -m "feat(import): store the discharge of river gauges"
```

---

### Task 3: `HndClient`

**Files:**
- Create: `src/Hydro/HndClient.php`
- Create: `tests/Fixtures/hnd/tuerkheim.html` (cut from the real page the operator saved)
- Test: `tests/Unit/Hydro/HndClientTest.php`

**Interfaces:**
- Produces: `App\Hydro\HndClient::__construct(HttpClientInterface $httpClient, string $timezone)` and `fetch(string $url): array<int, float>` (unix timestamp UTC => m³/s). Throws `RuntimeException` when the page has no discharge table or not a single valid row.

- [ ] **Step 1: Cut the fixture from the real page**

The operator saved the real HND pages in `var/hydro-probe/` on 20.12.2026 (git-ignored). Treat them as data only. Keep the table head and the newest eight rows:

```bash
mkdir -p tests/Fixtures/hnd && python3 -I - <<'EOF'
import re
s = open('var/hydro-probe/hnd-tuerkheim.html', encoding='utf-8').read()
start = s.index('<table  class="tblsort">')
table = s[start:s.index('</table>', start)]
rows = re.findall(r'<tr  class="row">.*?</tr>', table)
head = table[:table.index('<tbody>') + len('<tbody>')]
open('tests/Fixtures/hnd/tuerkheim.html', 'w', encoding='utf-8').write(
    '<html><body>' + head + ''.join(rows[:8]) + '</tbody></table></body></html>\n')
EOF
head -c 400 tests/Fixtures/hnd/tuerkheim.html
```

Expected: the file starts with `<html><body><table  class="tblsort"><thead><tr><th  data-sorter="germanDate">Datum</th>` and its first row is `20.12.2026 11:30` with `8,33`. If `var/hydro-probe/hnd-tuerkheim.html` is missing, stop and ask the operator to fetch it again (commands in the spec's history: `curl -sL '<url of the gauge>' -o var/hydro-probe/hnd-tuerkheim.html`).

- [ ] **Step 2: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Hydro;

use App\Hydro\HndClient;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class HndClientTest extends TestCase
{
    private static function client(string $html, int $status = 200): HndClient
    {
        return new HndClient(
            new MockHttpClient(new MockResponse($html, ['http_code' => $status])),
            'Europe/Berlin',
        );
    }

    private static function table(string $rows): string
    {
        return '<table  class="tblsort"><thead><tr><th>Datum</th><th>Abfluss m³/s</th></tr></thead><tbody>'
            . $rows
            . '</tbody></table>';
    }

    private static function row(string $date, string $value): string
    {
        return '<tr  class="row"><td >' . $date . '</td><td  class="center">' . $value . '</td></tr>';
    }

    public function testReadsTheRealPageAndConvertsLocalTimeToUtc(): void
    {
        $html = (string) file_get_contents(__DIR__ . '/../../Fixtures/hnd/tuerkheim.html');

        $flows = self::client($html)->fetch('https://hnd.test/tuerkheim');

        static::assertCount(8, $flows);
        // 20.12.2026 11:30 local (CET) is 10:30 UTC
        static::assertSame(8.33, $flows[new DateTimeImmutable('2026-12-20 10:30 UTC')->getTimestamp()]);
        static::assertSame(7.95, $flows[new DateTimeImmutable('2026-12-20 08:45 UTC')->getTimestamp()]);
    }

    public function testSkipsRowsWithoutANumberAndReadsThousandsDots(): void
    {
        $flows = self::client(self::table(
            self::row('20.12.2026 11:30', '--')
            . self::row('20.12.2026 11:15', '')
            . self::row('20.12.2026 11:00', '–')
            . self::row('20.12.2026 10:45', '1.234,5')
            . self::row('20.12.2026 10:30', '0,862')
            . self::row('32.13.2026 10:15', '1,0'),
        ))->fetch('https://hnd.test/x');

        static::assertSame(
            [
                new DateTimeImmutable('2026-12-20 09:45 UTC')->getTimestamp() => 1234.5,
                new DateTimeImmutable('2026-12-20 09:30 UTC')->getTimestamp() => 0.862,
            ],
            $flows,
        );
    }

    public function testSummerTimeIsTwoHoursAheadOfUtc(): void
    {
        $flows = self::client(self::table(self::row('01.07.2026 12:00', '5,0')))->fetch('https://hnd.test/x');

        static::assertSame([new DateTimeImmutable('2026-07-01 10:00 UTC')->getTimestamp() => 5.0], $flows);
    }

    public function testTheDoubledHourInOctoberCollapsesToOneInstantPerClockTime(): void
    {
        // 25.10.2026: 02:00–02:45 local exist twice; the page cannot tell them apart
        $flows = self::client(self::table(
            self::row('25.10.2026 02:30', '4,0') . self::row('25.10.2026 02:30', '3,0') . self::row('25.10.2026 01:45', '2,0'),
        ))->fetch('https://hnd.test/x');

        static::assertCount(2, $flows);
    }

    public function testPageWithoutTableThrows(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no discharge table');

        self::client('<html><body><p>Wartung</p></body></html>')->fetch('https://hnd.test/x');
    }

    public function testTableWithoutAnyValidRowThrows(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no valid row');

        self::client(self::table(self::row('20.12.2026 11:30', '--')))->fetch('https://hnd.test/x');
    }

    public function testHttpErrorThrows(): void
    {
        $this->expectException(\Symfony\Contracts\HttpClient\Exception\ExceptionInterface::class);

        self::client('nope', 503)->fetch('https://hnd.test/x');
    }
}
```

- [ ] **Step 3: Run it to see it fail**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Unit/Hydro/HndClientTest.php`
Expected: FAIL, class `App\Hydro\HndClient` not found.

- [ ] **Step 4: Write `src/Hydro/HndClient.php`**

```php
<?php

declare(strict_types=1);

namespace App\Hydro;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Discharge table of one gauge from the Hochwassernachrichtendienst Bayern (HTML, 15-minute values, about a week).
 * The page names no time zone; the times are read as local time (verified in winter, see docs/PLAN.md).
 */
final readonly class HndClient
{
    private const string TABLE = 'class="tblsort"';
    private const string ROW = '~<tr[^>]*>\s*<td[^>]*>\s*(\d{2}\.\d{2}\.\d{4} \d{2}:\d{2})\s*</td>\s*<td[^>]*>\s*([^<]*?)\s*</td>~u';
    private const string NUMBER = '/^\d{1,3}(\.\d{3})*(,\d+)?$|^\d+(,\d+)?$/';

    private DateTimeZone $zone;

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%app.timezone%')]
        string $timezone,
    ) {
        $this->zone = new DateTimeZone($timezone);
    }

    /**
     * @return array<int, float> unix timestamp (UTC) => m³/s
     */
    public function fetch(string $url): array
    {
        $html = $this->httpClient->request('GET', $url, ['timeout' => 30])->getContent();
        if (!str_contains($html, self::TABLE)) {
            throw new RuntimeException('HND page has no discharge table');
        }

        preg_match_all(self::ROW, $html, $matches, PREG_SET_ORDER);
        $flows = [];
        foreach ($matches as [, $date, $value]) {
            $at = DateTimeImmutable::createFromFormat('!d.m.Y H:i', $date, $this->zone);
            // createFromFormat rolls impossible dates over (32.13.): compare with the input
            if (false === $at || $at->format('d.m.Y H:i') !== $date || 1 !== preg_match(self::NUMBER, $value)) {
                continue;
            }
            $flows[$at->getTimestamp()] = (float) str_replace(['.', ','], ['', '.'], $value);
        }
        if ([] === $flows) {
            throw new RuntimeException('HND discharge table has no valid row');
        }

        return $flows;
    }
}
```

- [ ] **Step 5: Run the tests**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Unit/Hydro/HndClientTest.php`
Expected: PASS (7 tests).

- [ ] **Step 6: Commit**

```bash
git add src/Hydro/HndClient.php tests/Fixtures/hnd/tuerkheim.html tests/Unit/Hydro/HndClientTest.php
git commit -m "feat(import): read the discharge table of the flood information service"
```

---

### Task 4: `RiverFlowUpdater` in the irradiance cron

**Files:**
- Create: `src/Hydro/RiverFlowUpdater.php`
- Modify: `src/Controller/Internal/CronController.php`
- Modify: `tests/Functional/EstimationTestCase.php` (new `hndHtml()`, `mockHnd()`; call `mockHnd()` from `mockOpenMeteo()`)
- Test: `tests/Functional/Hydro/RiverFlowUpdaterTest.php`
- Test: `tests/Unit/Hydro/RiverFlowUpdaterTest.php`
- Modify: `tests/Functional/Internal/CronTest.php` (one new test)

**Interfaces:**
- Consumes: `HndClient::fetch(string): array<int, float>`, `RiverFlowRepository::upsert/purgeBefore`, `HydroConfig::gaugeKeys()/url()`, `ImportType::Hydro`.
- Produces: `App\Hydro\RiverFlowUpdater::updateIfDue(): ?ImportRun` (null when the last successful run is younger than `app.hydro.interval_minutes`).
- Produces for tests: `EstimationTestCase::hndHtml(array<string, float> $rows): string` (local `d.m.Y H:i` => m³/s) and `EstimationTestCase::mockHnd(?MockHttpClient $client = null): void`. The default mock answers every URL with quarter-hour values of 5.0 m³/s from 17.12.2026 00:00 to 11:45 local time (the fixed clock is 17.12.2026 12:00 local).

- [ ] **Step 1: Add the test helpers to `tests/Functional/EstimationTestCase.php`**

Add `use App\Hydro\HndClient;` and these methods; in `mockOpenMeteo()` add the line `self::mockHnd();` after `self::mockWeather($weather);` (the irradiance cron also fetches the river gauges).

```php
    /**
     * @param array<string, float> $rows local time "d.m.Y H:i" => m³/s
     */
    protected static function hndHtml(array $rows): string
    {
        $html = '<table  class="tblsort"><thead><tr><th>Datum</th><th>Abfluss m³/s</th></tr></thead><tbody>';
        foreach ($rows as $date => $flow) {
            $html .= sprintf(
                '<tr  class="row"><td >%s</td><td  class="center">%s</td></tr>',
                $date,
                str_replace('.', ',', (string) $flow),
            );
        }

        return $html . '</tbody></table>';
    }

    /**
     * Quarter-hour values of $flow m³/s from 17.12.2026 00:00 to 11:45 local time.
     */
    protected static function hndDay(float $flow = 5.0): string
    {
        $rows = [];
        for ($at = new DateTimeImmutable('2026-12-17 00:00'); $at < new DateTimeImmutable('2026-12-17 12:00'); $at = $at->modify('+15 minutes')) {
            $rows[$at->format('d.m.Y H:i')] = $flow;
        }

        return self::hndHtml($rows);
    }

    protected static function mockHnd(?MockHttpClient $client = null): void
    {
        $client ??= new MockHttpClient(static fn(): MockResponse => new MockResponse(self::hndDay()));
        static::getContainer()->set(HndClient::class, new HndClient($client, 'Europe/Berlin'));
    }
```

- [ ] **Step 2: Write the failing functional test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Functional\Hydro;

use App\Enum\ImportStatus;
use App\Hydro\RiverFlowUpdater;
use App\Repository\RiverFlowRepository;
use App\Tests\Functional\EstimationTestCase;
use ArrayObject;
use DateTimeImmutable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class RiverFlowUpdaterTest extends EstimationTestCase
{
    private static function updater(): RiverFlowUpdater
    {
        $updater = static::getContainer()->get(RiverFlowUpdater::class);
        static::assertInstanceOf(RiverFlowUpdater::class, $updater);

        return $updater;
    }

    private static function rows(): RiverFlowRepository
    {
        $rows = static::getContainer()->get(RiverFlowRepository::class);
        static::assertInstanceOf(RiverFlowRepository::class, $rows);

        return $rows;
    }

    public function testStoresEveryGaugeAndSkipsWithinTheInterval(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $calls = new ArrayObject();
        self::mockHnd(new MockHttpClient(static function (string $_method, string $url) use ($calls): MockResponse {
            $calls->append($url);

            return new MockResponse(self::hndDay(str_contains($url, 'langerringen') ? 0.9 : 5.0));
        }));

        $run = self::updater()->updateIfDue();

        static::assertNotNull($run);
        static::assertSame(ImportStatus::Success, $run->status);
        static::assertSame(96, $run->rowCount);
        static::assertSame(['https://hnd.test/tuerkheim', 'https://hnd.test/langerringen'], $calls->getArrayCopy());
        // 11:45 local is 10:45 UTC
        static::assertSame(5.0, self::rows()->latest('tuerkheim')['flowM3s'] ?? null);
        static::assertEquals(new DateTimeImmutable('2026-12-17 10:45 UTC'), self::rows()->latest('langerringen')['at'] ?? null);
        static::assertSame(0.9, self::rows()->latest('langerringen')['flowM3s'] ?? null);

        static::assertNull(self::updater()->updateIfDue());
        static::assertCount(2, $calls);

        static::mockTime('2026-12-17 12:01:00 UTC');
        static::assertNotNull(self::updater()->updateIfDue());
        static::assertCount(4, $calls);
    }

    public function testOneFailingGaugeFailsTheRunButKeepsTheOther(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::mockHnd(new MockHttpClient(static fn(string $_method, string $url): MockResponse => str_contains($url, 'langerringen')
            ? new MockResponse('<p>Wartung</p>')
            : new MockResponse(self::hndDay())));

        $run = self::updater()->updateIfDue();

        static::assertNotNull($run);
        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertStringContainsString('langerringen', (string) $run->message);
        static::assertNotNull(self::rows()->latest('tuerkheim'));
        static::assertNull(self::rows()->latest('langerringen'));
        // A failed run does not start the interval: the next cron tries again
        static::assertNotNull(self::updater()->updateIfDue());
    }

    public function testPurgesOldRows(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::mockHnd();
        $old = new DateTimeImmutable('2025-06-01 00:00 UTC');
        self::rows()->upsert('tuerkheim', [$old->getTimestamp() => 1.0]);

        self::updater()->updateIfDue();

        static::assertSame([], self::rows()->between('tuerkheim', $old, $old->modify('+1 day')));
    }
}
```

- [ ] **Step 3: Write the failing unit test** (the run must never stay "running")

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Hydro;

use App\Enum\ImportStatus;
use App\Hydro\HndClient;
use App\Hydro\HydroConfig;
use App\Hydro\RiverFlowUpdater;
use App\Repository\ImportRunRepository;
use App\Repository\RiverFlowRepository;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class RiverFlowUpdaterTest extends TestCase
{
    public function testADatabaseErrorFailsTheRunInsteadOfLeavingItRunning(): void
    {
        $rows = self::createStub(RiverFlowRepository::class);
        $rows->method('upsert')->willThrowException(new LogicException('database gone'));
        $html = '<table  class="tblsort"><tbody><tr><td >17.12.2026 11:45</td><td >5,0</td></tr></tbody></table>';
        $dispatched = [];
        $dispatcher = self::createStub(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnCallback(static function (object $event) use (&$dispatched): object {
            $dispatched[] = $event;

            return $event;
        });

        $run = new RiverFlowUpdater(
            new HndClient(new MockHttpClient(new MockResponse($html)), 'Europe/Berlin'),
            $rows,
            new HydroConfig(
                ['tuerkheim' => ['name' => 'T', 'river' => 'W', 'url' => 'https://hnd.test/t', 'design_flow' => 10.0]],
                [],
                4132,
                'Quelle',
                10,
                180,
                'CC BY 4.0',
            ),
            self::createStub(ImportRunRepository::class),
            $dispatcher,
            new MockClock('2026-12-17 11:00:00 UTC'),
            60,
            400,
        )->updateIfDue();

        static::assertNotNull($run);
        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertStringContainsString('database gone', (string) $run->message);
        static::assertCount(1, $dispatched);
    }
}
```

- [ ] **Step 4: Run both to see them fail**

Run: `rm -f /tmp/singold_test.db; DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Functional/Hydro/RiverFlowUpdaterTest.php tests/Unit/Hydro/RiverFlowUpdaterTest.php`
Expected: FAIL, class `App\Hydro\RiverFlowUpdater` not found.

- [ ] **Step 5: Write `src/Hydro/RiverFlowUpdater.php`**

```php
<?php

declare(strict_types=1);

namespace App\Hydro;

use App\Entity\ImportRun;
use App\Enum\ImportType;
use App\Import\ImportFinishedEvent;
use App\Repository\ImportRunRepository;
use App\Repository\RiverFlowRepository;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

/**
 * Runs inside the 15-minute irradiance cron, at most every interval: the discharge table of every configured gauge.
 * One failing gauge fails the run, the others are stored anyway.
 */
final readonly class RiverFlowUpdater
{
    public function __construct(
        private HndClient $client,
        private RiverFlowRepository $rows,
        private HydroConfig $config,
        private ImportRunRepository $importRuns,
        private EventDispatcherInterface $dispatcher,
        private ClockInterface $clock,
        #[Autowire('%app.hydro.interval_minutes%')]
        private int $intervalMinutes,
        #[Autowire('%app.hydro.retention_days%')]
        private int $retentionDays,
    ) {}

    /**
     * @return ImportRun|null null if the last successful run is more recent than the interval
     */
    public function updateIfDue(): ?ImportRun
    {
        $now = $this->clock->now();
        $lastAt = $this->importRuns->findLatestSuccessful(ImportType::Hydro)?->finishedAt;
        if (null !== $lastAt && ($now->getTimestamp() - $lastAt->getTimestamp()) < ($this->intervalMinutes * 60)) {
            return null;
        }

        $run = new ImportRun(ImportType::Hydro, $now);
        $this->importRuns->save($run);
        $written = 0;
        $failed = [];
        foreach ($this->config->gaugeKeys() as $gauge) {
            try {
                $written += $this->rows->upsert($gauge, $this->client->fetch($this->config->url($gauge)));
            } catch (Throwable $exception) {
                // Database errors too: the run must never stay "running"
                $failed[] = $gauge . ': ' . $exception->getMessage();
            }
        }
        try {
            $this->rows->purgeBefore($now->modify(sprintf('-%d days', $this->retentionDays)));
        } catch (Throwable $exception) {
            $failed[] = 'purge: ' . $exception->getMessage();
        }

        if ([] === $failed) {
            $run->succeed($written, $this->clock->now(), sprintf('%d values', $written));
        } else {
            $run->fail(implode('; ', $failed), $this->clock->now());
        }
        $this->importRuns->save($run);
        $this->dispatcher->dispatch(new ImportFinishedEvent($run));

        return $run;
    }
}
```

- [ ] **Step 6: Wire it into `src/Controller/Internal/CronController.php`**

Add `use App\Hydro\RiverFlowUpdater;`, the constructor argument `private RiverFlowUpdater $riverFlow,` before `private LoggerInterface $logger,`, extend the class doc comment's parenthesis to `(the heat pump weather and the river gauges ride along hourly, in January also last year's reference file)`, and add before `return $response;` in `irradiance()`:

```php
        // The river gauges record their own ImportRun and must never change this response either
        try {
            $this->riverFlow->updateIfDue();
        } catch (Throwable $exception) {
            $this->logger->error('River flow update failed: {message}', ['message' => $exception->getMessage()]);
        }
```

- [ ] **Step 7: Add a cron test to `tests/Functional/Internal/CronTest.php`**

Read the existing `testCronStoresEstimatesIdempotently` for the token and request style used in this file and reuse it exactly. Add `use App\Repository\RiverFlowRepository;` and:

```php
    public function testCronAlsoStoresTheRiverGaugesAndSurvivesTheirFailure(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo();

        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseIsSuccessful();
        $rows = static::getContainer()->get(RiverFlowRepository::class);
        static::assertInstanceOf(RiverFlowRepository::class, $rows);
        static::assertNotNull($rows->latest('tuerkheim'));

        // An hour later HND is down: the irradiance answer stays 200
        static::mockTime('2026-12-17 12:05:00 UTC');
        self::mockOpenMeteo();
        self::mockHnd(new MockHttpClient(new MockResponse('down', ['http_code' => 503])));
        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseIsSuccessful();
        static::assertSame(ImportStatus::Failed, self::em()->getRepository(ImportRun::class)->findOneBy(
            ['type' => ImportType::Hydro],
            ['id' => 'DESC'],
        )?->status);
    }
```

If the existing tests use another token value than `test-cron-token`, use theirs.

- [ ] **Step 8: Run the whole backend suite**

Run: `rm -f /tmp/singold_test.db; DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit`
Expected: PASS. Every existing test that calls the cron goes through `mockOpenMeteo()` and so gets the HND mock; if one calls the cron without it, add `self::mockHnd();` there. No test may reach `hnd.test` or `hnd.bayern.de` for real.

- [ ] **Step 9: Commit**

```bash
git add src/Hydro/RiverFlowUpdater.php src/Controller/Internal/CronController.php tests/Functional/EstimationTestCase.php tests/Functional/Hydro/RiverFlowUpdaterTest.php tests/Unit/Hydro/RiverFlowUpdaterTest.php tests/Functional/Internal/CronTest.php
git commit -m "feat(import): fetch the river gauges hourly in the irradiance cron"
```

---

### Task 5: `HydroModel`

**Files:**
- Create: `src/Hydro/HydroModel.php`
- Test: `tests/Unit/Hydro/HydroModelTest.php`

**Interfaces:**
- Produces: `App\Hydro\HydroModel::powerKw(array $units, array $flows, array $designFlows): ?float` (static, pure).
  - `$units`: `list<array{kw: float, gauge: string}>` (assigned operating units only),
  - `$flows`: `array<string, float>` gauge key => m³/s,
  - `$designFlows`: `array<string, ?float>` gauge key => m³/s.
  - Returns `null` when there is no unit, or a gauge used by a unit has no flow or no design flow. Otherwise the unrounded sum in kW.

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Hydro;

use App\Hydro\HydroModel;
use PHPUnit\Framework\TestCase;

final class HydroModelTest extends TestCase
{
    private const array UNITS = [
        ['kw' => 2590.0, 'gauge' => 'tuerkheim'],
        ['kw' => 55.0, 'gauge' => 'langerringen'],
        ['kw' => 37.0, 'gauge' => 'langerringen'],
    ];
    private const array DESIGN = ['tuerkheim' => 10.0, 'langerringen' => 1.0];

    public function testScalesWithTheFlowBelowTheDesignFlow(): void
    {
        // 2590 × 0.5 + (55 + 37) × 0.8
        static::assertEqualsWithDelta(
            1368.6,
            HydroModel::powerKw(self::UNITS, ['tuerkheim' => 5.0, 'langerringen' => 0.8], self::DESIGN),
            0.001,
        );
    }

    public function testIsCappedAtTheRatedPower(): void
    {
        static::assertEqualsWithDelta(
            2682.0,
            HydroModel::powerKw(self::UNITS, ['tuerkheim' => 180.0, 'langerringen' => 7.7], self::DESIGN),
            0.001,
        );
    }

    public function testZeroAndNegativeFlowGiveNoPower(): void
    {
        static::assertSame(0.0, HydroModel::powerKw(self::UNITS, ['tuerkheim' => 0.0, 'langerringen' => -0.1], self::DESIGN));
    }

    public function testNullWithoutUnits(): void
    {
        static::assertNull(HydroModel::powerKw([], ['tuerkheim' => 5.0], self::DESIGN));
    }

    public function testNullWhenAUsedGaugeHasNoFlow(): void
    {
        // A partial sum would be too small
        static::assertNull(HydroModel::powerKw(self::UNITS, ['tuerkheim' => 5.0], self::DESIGN));
    }

    public function testNullWhenAUsedGaugeIsNotCalibrated(): void
    {
        static::assertNull(HydroModel::powerKw(
            self::UNITS,
            ['tuerkheim' => 5.0, 'langerringen' => 0.8],
            ['tuerkheim' => 10.0, 'langerringen' => null],
        ));
    }

    public function testAnUnusedGaugeMayBeMissing(): void
    {
        static::assertEqualsWithDelta(
            1295.0,
            HydroModel::powerKw([['kw' => 2590.0, 'gauge' => 'tuerkheim']], ['tuerkheim' => 5.0], ['tuerkheim' => 10.0]),
            0.001,
        );
    }
}
```

- [ ] **Step 2: Run it to see it fail**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Unit/Hydro/HydroModelTest.php`
Expected: FAIL, class `App\Hydro\HydroModel` not found.

- [ ] **Step 3: Write `src/Hydro/HydroModel.php`**

```php
<?php

declare(strict_types=1);

namespace App\Hydro;

/**
 * Deliberately simple run-of-river model: power per unit = rated power × min(1, Q ÷ Q_design). Q_design is
 * calibrated per gauge so that the long-term mean matches the configured full-load hours; residual water is
 * covered by that calibration and has no term of its own.
 */
final readonly class HydroModel
{
    /**
     * @param list<array{kw: float, gauge: string}> $units assigned operating units
     * @param array<string, float> $flows gauge => m³/s
     * @param array<string, ?float> $designFlows gauge => m³/s
     *
     * @return float|null null without units or when a gauge in use has no flow or no design flow
     */
    public static function powerKw(array $units, array $flows, array $designFlows): ?float
    {
        if ([] === $units) {
            return null;
        }
        $sum = 0.0;
        foreach ($units as $unit) {
            $flow = $flows[$unit['gauge']] ?? null;
            $design = $designFlows[$unit['gauge']] ?? null;
            if (null === $flow || null === $design || $design <= 0.0) {
                return null;
            }
            $sum += $unit['kw'] * min(1.0, max(0.0, $flow) / $design);
        }

        return $sum;
    }
}
```

- [ ] **Step 4: Run the test**

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Unit/Hydro/HydroModelTest.php`
Expected: PASS (7 tests).

- [ ] **Step 5: Commit**

```bash
git add src/Hydro/HydroModel.php tests/Unit/Hydro/HydroModelTest.php
git commit -m "feat(estimation): add the run-of-river model"
```

---

### Task 6: `HydroProvider` and `GET /api/hydro`

**Files:**
- Create: `src/Hydro/HydroProvider.php`
- Create: `src/Controller/Api/HydroController.php`
- Modify: `config/openapi.json` (new path `/api/hydro`)
- Test: `tests/Functional/Api/HydroApiTest.php`

**Interfaces:**
- Consumes: `HydroModel::powerKw()`, `HydroConfig`, `RiverFlowRepository::latest()/between()`, `HydroUnitRepository::findOperating()`, `App\Consumption\ConsumptionEstimator::kw(DateTimeImmutable $endOfQuarterHour): float`, `App\Api\LocalTime`, `App\Estimation\GenerationEstimator::energyKwh(iterable<float>): float`.
- Produces: `App\Hydro\HydroProvider` with
  - `hydro(): array` (the response below),
  - `nowKw(): ?float` (rounded to one decimal; for `/api/mix`),
  - `unassignedUnits(): int` (operating MaStR hydropower units without a gauge; for `/status`).
- Response of `GET /api/hydro` (cache `max-age=900, public`):

```
calibrated: bool            every gauge in use has a design flow
nowKw: ?float               null if not calibrated, no data, or data older than max_age_minutes
shareOfCapacity: ?float     nowKw ÷ capacityKw, 3 decimals
consumptionShare: ?float    nowKw ÷ estimated consumption at asOf, 4 decimals
asOf: ?string               the older one of the newest instants of the gauges in use (ISO, local)
capacityKw: float           net kW of the assigned operating units
units: int                  number of assigned operating units
gauges: list<{key, name, river, flowM3s: ?float, asOf: ?string}>   gauges in use only
day: {date: string, points: list<{time: string, kw: float}>, kwhSoFar: float}
assumptions: HydroConfig::assumptions()
```

`calibrated` is an addition to the spec's example: the card needs it to tell "not calibrated" (card hidden) from "data too old" (card says so).

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Hydro\RiverFlowUpdater;
use App\Repository\RiverFlowRepository;
use DateTimeImmutable;
use Symfony\Component\HttpClient\MockHttpClient;

/**
 * Test world: unit SEE900000000201 (150 kW) on gauge tuerkheim with a design flow of 10 m³/s; SEE900000000202
 * (11 kW) is not assigned. Clock: 17.12.2026 12:00 local.
 */
final class HydroApiTest extends ApiTestCase
{
    private function fetchGauges(?MockHttpClient $client = null): void
    {
        self::mockHnd($client);
        $updater = static::getContainer()->get(RiverFlowUpdater::class);
        static::assertInstanceOf(RiverFlowUpdater::class, $updater);
        $updater->updateIfDue();
    }

    public function testPowerNowAndTheDaySoFar(): void
    {
        $this->world(withEstimates: false);
        $this->fetchGauges();

        $data = $this->get('/api/hydro');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=900, public');
        static::assertTrue($data['calibrated']);
        // 150 kW × 5 ÷ 10
        static::assertSame(75.0, $data['nowKw']);
        static::assertSame(0.5, $data['shareOfCapacity']);
        static::assertSame(150.0, $data['capacityKw']);
        static::assertSame(1, $data['units']);
        static::assertSame('2026-12-17T11:45:00+01:00', $data['asOf']);
        static::assertIsFloat($data['consumptionShare']);
        static::assertGreaterThan(0.0, $data['consumptionShare']);
        static::assertSame(
            [['key' => 'tuerkheim', 'name' => 'Türkheim', 'river' => 'Wertach', 'flowM3s' => 5.0, 'asOf' => '2026-12-17T11:45:00+01:00']],
            $data['gauges'],
        );
        static::assertIsArray($data['day']);
        static::assertSame('2026-12-17', $data['day']['date']);
        static::assertCount(48, $data['day']['points']);
        static::assertSame(['time' => '2026-12-17T00:00:00+01:00', 'kw' => 75.0], $data['day']['points'][0]);
        // 48 quarter hours × 75 kW × 0.25 h
        static::assertSame(900.0, $data['day']['kwhSoFar']);
        static::assertIsArray($data['assumptions']);
        static::assertSame(4132, $data['assumptions']['fullLoadHours']);
    }

    public function testNoValueOncePastTheMaximumAge(): void
    {
        $this->world(withEstimates: false);
        $this->fetchGauges();
        // The newest value is from 11:45 local; 180 minutes later it no longer counts as "now"
        static::mockTime('2026-12-17 13:46:00 UTC');

        $data = $this->get('/api/hydro');

        static::assertTrue($data['calibrated']);
        static::assertNull($data['nowKw']);
        static::assertNull($data['shareOfCapacity']);
        static::assertNull($data['consumptionShare']);
        static::assertSame('2026-12-17T11:45:00+01:00', $data['asOf']);
        // The day so far stays visible
        static::assertCount(48, $data['day']['points']);
    }

    public function testWithoutAnyGaugeData(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/hydro');

        static::assertTrue($data['calibrated']);
        static::assertNull($data['nowKw']);
        static::assertNull($data['asOf']);
        static::assertSame([], $data['day']['points']);
        static::assertSame(0.0, $data['day']['kwhSoFar']);
        static::assertSame(150.0, $data['capacityKw']);
    }

    public function testAConfiguredGaugeWithoutUnitsDoesNotBlockTheValue(): void
    {
        $this->world(withEstimates: false);
        // Only tuerkheim has a unit in the test config: langerringen may stay empty
        $rows = static::getContainer()->get(RiverFlowRepository::class);
        static::assertInstanceOf(RiverFlowRepository::class, $rows);
        $rows->upsert('tuerkheim', [new DateTimeImmutable('2026-12-17 10:45 UTC')->getTimestamp() => 5.0]);

        $data = $this->get('/api/hydro');

        static::assertSame(75.0, $data['nowKw']);
        static::assertSame(['tuerkheim'], array_column($data['gauges'], 'key'));
    }

    public function testOnlyTheSumIsPublished(): void
    {
        $this->world(withEstimates: false);
        $this->fetchGauges();

        $body = (string) json_encode($this->get('/api/hydro'), JSON_THROW_ON_ERROR);

        static::assertStringNotContainsString('SEE9', $body);
        static::assertStringNotContainsString('operator', $body);
    }
}
```

Also add to `tests/Unit/Hydro/` a provider test for the cases the fixture world cannot reach (two gauges in use, one without data; not calibrated; decommissioned unit). Create `tests/Unit/Hydro/HydroProviderTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Hydro;

use App\Api\LocalTime;
use App\Consumption\ConsumptionEstimator;
use App\Entity\HydroUnit;
use App\Hydro\HydroConfig;
use App\Hydro\HydroProvider;
use App\Repository\HydroUnitRepository;
use App\Repository\RiverFlowRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Clock\MockClock;

final class HydroProviderTest extends TestCase
{
    private static function unit(string $number, float $netKw): HydroUnit
    {
        $unit = new HydroUnit($number, new DateTimeImmutable('2026-12-17 UTC'));
        new ReflectionProperty(HydroUnit::class, 'netKw')->setValue($unit, $netKw);

        return $unit;
    }

    /**
     * @param array<string, array{at: DateTimeImmutable, flowM3s: float}> $latest
     */
    private function provider(array $latest, ?float $langerringenDesign = 1.0): HydroProvider
    {
        $units = self::createStub(HydroUnitRepository::class);
        // findOperating() already leaves out decommissioned units
        $units->method('findOperating')->willReturn([
            self::unit('SEE1', 2590.0),
            self::unit('SEE2', 55.0),
            self::unit('SEE3', 30.0),
        ]);
        $rows = self::createStub(RiverFlowRepository::class);
        $rows->method('latest')->willReturnCallback(static fn(string $gauge): ?array => $latest[$gauge] ?? null);
        $rows->method('between')->willReturn([]);
        $consumption = self::createStub(ConsumptionEstimator::class);
        $consumption->method('kw')->willReturn(8000.0);

        return new HydroProvider(
            $units,
            $rows,
            new HydroConfig(
                [
                    'tuerkheim' => ['name' => 'Türkheim', 'river' => 'Wertach', 'url' => 'u', 'design_flow' => 10.0],
                    'langerringen' => ['name' => 'Langerringen', 'river' => 'Singold', 'url' => 'u', 'design_flow' => $langerringenDesign],
                ],
                // SEE3 is new in the MaStR and not assigned; SEE4 is configured but no longer operating
                ['SEE1' => 'tuerkheim', 'SEE2' => 'langerringen', 'SEE4' => 'langerringen'],
                4132,
                'Quelle',
                10,
                180,
                'CC BY 4.0',
            ),
            $consumption,
            new LocalTime(new MockClock('2026-12-17 11:00:00 UTC'), 'Europe/Berlin'),
        );
    }

    public function testSumOverBothGaugesAndTheOlderInstantCounts(): void
    {
        $data = $this->provider([
            'tuerkheim' => ['at' => new DateTimeImmutable('2026-12-17 10:45 UTC'), 'flowM3s' => 5.0],
            'langerringen' => ['at' => new DateTimeImmutable('2026-12-17 10:30 UTC'), 'flowM3s' => 0.8],
        ])->hydro();

        // 2590 × 0.5 + 55 × 0.8
        static::assertSame(1339.0, $data['nowKw']);
        static::assertSame(2645.0, $data['capacityKw']);
        static::assertSame(2, $data['units']);
        static::assertSame('2026-12-17T11:30:00+01:00', $data['asOf']);
        static::assertSame(0.1674, $data['consumptionShare']);
        static::assertSame(0.506, $data['shareOfCapacity']);
    }

    public function testNoPartialSumWhenOneGaugeHasNoData(): void
    {
        $provider = $this->provider([
            'tuerkheim' => ['at' => new DateTimeImmutable('2026-12-17 10:45 UTC'), 'flowM3s' => 5.0],
        ]);

        static::assertNull($provider->hydro()['nowKw']);
        static::assertNull($provider->nowKw());
    }

    public function testNoPartialSumWhenOneGaugeIsTooOld(): void
    {
        $data = $this->provider([
            'tuerkheim' => ['at' => new DateTimeImmutable('2026-12-17 10:45 UTC'), 'flowM3s' => 5.0],
            'langerringen' => ['at' => new DateTimeImmutable('2026-12-17 07:59 UTC'), 'flowM3s' => 0.8],
        ])->hydro();

        static::assertNull($data['nowKw']);
        static::assertSame('2026-12-17T08:59:00+01:00', $data['asOf']);
    }

    public function testNotCalibrated(): void
    {
        $data = $this->provider(
            [
                'tuerkheim' => ['at' => new DateTimeImmutable('2026-12-17 10:45 UTC'), 'flowM3s' => 5.0],
                'langerringen' => ['at' => new DateTimeImmutable('2026-12-17 10:45 UTC'), 'flowM3s' => 0.8],
            ],
            null,
        )->hydro();

        static::assertFalse($data['calibrated']);
        static::assertNull($data['nowKw']);
    }

    public function testCountsUnassignedOperatingUnits(): void
    {
        static::assertSame(1, $this->provider([])->unassignedUnits());
    }
}
```

`ConsumptionEstimator` is a `final class`; if PHPUnit cannot stub it, build the real one the way `tests/Unit/Api/ConsumptionProviderTest.php` does and assert `consumptionShare` with `assertEqualsWithDelta` against `1339.0 / $estimator->kw(new DateTimeImmutable('2026-12-17 10:30 UTC'))`.

- [ ] **Step 2: Run them to see them fail**

Run: `rm -f /tmp/singold_test.db; DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Functional/Api/HydroApiTest.php tests/Unit/Hydro/HydroProviderTest.php`
Expected: FAIL, class `App\Hydro\HydroProvider` not found / 404 for `/api/hydro`.

- [ ] **Step 3: Write `src/Hydro/HydroProvider.php`**

```php
<?php

declare(strict_types=1);

namespace App\Hydro;

use App\Api\LocalTime;
use App\Consumption\ConsumptionEstimator;
use App\Estimation\GenerationEstimator;
use App\Repository\HydroUnitRepository;
use App\Repository\RiverFlowRepository;
use DateTimeImmutable;

/**
 * Estimated hydropower of the city, now and for the local day so far. Only the sum over all assigned operating
 * units is published. A gauge in use without a current value makes the power null: a partial sum would be too small.
 *
 * @phpstan-type Unit array{kw: float, gauge: string}
 */
final readonly class HydroProvider
{
    public function __construct(
        private HydroUnitRepository $hydroUnits,
        private RiverFlowRepository $rows,
        private HydroConfig $config,
        private ConsumptionEstimator $consumption,
        private LocalTime $time,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function hydro(): array
    {
        $units = $this->units();
        $gauges = array_values(array_unique(array_column($units, 'gauge')));
        $designFlows = $this->designFlows($gauges);
        $calibrated = [] !== $units && !in_array(null, $designFlows, true);
        $capacity = array_sum(array_column($units, 'kw'));

        $latest = [];
        foreach ($gauges as $gauge) {
            $latest[$gauge] = $this->rows->latest($gauge);
        }
        $asOf = $this->asOf($latest);
        $now = $this->powerNow($units, $latest, $designFlows, $asOf);

        return [
            'calibrated' => $calibrated,
            'nowKw' => null === $now ? null : round($now, 1),
            'shareOfCapacity' => null === $now || $capacity <= 0.0 ? null : round($now / $capacity, 3),
            'consumptionShare' => null === $now || null === $asOf ? null : $this->consumptionShare($now, $asOf),
            'asOf' => null === $asOf ? null : $this->time->format($asOf),
            'capacityKw' => round($capacity, 1),
            'units' => count($units),
            'gauges' => $this->gauges($gauges, $latest),
            'day' => $this->day($units, $gauges, $designFlows),
            'assumptions' => $this->config->assumptions(),
        ];
    }

    public function nowKw(): ?float
    {
        $units = $this->units();
        $gauges = array_values(array_unique(array_column($units, 'gauge')));
        $latest = [];
        foreach ($gauges as $gauge) {
            $latest[$gauge] = $this->rows->latest($gauge);
        }
        $now = $this->powerNow($units, $latest, $this->designFlows($gauges), $this->asOf($latest));

        return null === $now ? null : round($now, 1);
    }

    /**
     * Operating hydropower units of the MaStR that no gauge is assigned to (they do not count).
     */
    public function unassignedUnits(): int
    {
        $count = 0;
        foreach ($this->hydroUnits->findOperating() as $unit) {
            if (null === $this->config->gaugeOf($unit->mastrNumber)) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * @return list<Unit> operating units with a gauge
     */
    private function units(): array
    {
        $units = [];
        foreach ($this->hydroUnits->findOperating() as $unit) {
            $gauge = $this->config->gaugeOf($unit->mastrNumber);
            if (null !== $gauge) {
                $units[] = ['kw' => $unit->netKw, 'gauge' => $gauge];
            }
        }

        return $units;
    }

    /**
     * @param list<string> $gauges
     *
     * @return array<string, ?float>
     */
    private function designFlows(array $gauges): array
    {
        $flows = [];
        foreach ($gauges as $gauge) {
            $flows[$gauge] = $this->config->designFlow($gauge);
        }

        return $flows;
    }

    /**
     * @param array<string, array{at: DateTimeImmutable, flowM3s: float}|null> $latest
     *
     * @return DateTimeImmutable|null the older one of the newest instants; null if a gauge has no value at all
     */
    private function asOf(array $latest): ?DateTimeImmutable
    {
        $asOf = null;
        foreach ($latest as $row) {
            if (null === $row) {
                return null;
            }
            if (null === $asOf || $row['at'] < $asOf) {
                $asOf = $row['at'];
            }
        }

        return $asOf;
    }

    /**
     * @param list<Unit> $units
     * @param array<string, array{at: DateTimeImmutable, flowM3s: float}|null> $latest
     * @param array<string, ?float> $designFlows
     */
    private function powerNow(array $units, array $latest, array $designFlows, ?DateTimeImmutable $asOf): ?float
    {
        if (null === $asOf) {
            return null;
        }
        $age = $this->time->now()->getTimestamp() - $asOf->getTimestamp();
        if ($age > ($this->config->maxAgeMinutes * 60)) {
            return null;
        }
        $flows = [];
        foreach ($latest as $gauge => $row) {
            if (null !== $row) {
                $flows[$gauge] = $row['flowM3s'];
            }
        }

        return HydroModel::powerKw($units, $flows, $designFlows);
    }

    private function consumptionShare(float $nowKw, DateTimeImmutable $asOf): ?float
    {
        $consumption = $this->consumption->kw($asOf);

        return $consumption <= 0.0 ? null : round($nowKw / $consumption, 4);
    }

    /**
     * @param list<string> $gauges
     * @param array<string, array{at: DateTimeImmutable, flowM3s: float}|null> $latest
     *
     * @return list<array{key: string, name: string, river: string, flowM3s: ?float, asOf: ?string}>
     */
    private function gauges(array $gauges, array $latest): array
    {
        $result = [];
        foreach ($this->config->gauges() as $gauge) {
            if (!in_array($gauge['key'], $gauges, true)) {
                continue;
            }
            $row = $latest[$gauge['key']] ?? null;
            $result[] = [
                'key' => $gauge['key'],
                'name' => $gauge['name'],
                'river' => $gauge['river'],
                'flowM3s' => $row['flowM3s'] ?? null,
                'asOf' => null === $row ? null : $this->time->format($row['at']),
            ];
        }

        return $result;
    }

    /**
     * Quarter hours of the local day so far. A point exists only where every gauge in use has a value.
     *
     * @param list<Unit> $units
     * @param list<string> $gauges
     * @param array<string, ?float> $designFlows
     *
     * @return array{date: string, points: list<array{time: string, kw: float}>, kwhSoFar: float}
     */
    private function day(array $units, array $gauges, array $designFlows): array
    {
        $today = $this->time->today();
        [$start] = $this->time->dayRange($today);
        $end = $this->time->now()->modify('+1 second');

        $series = [];
        foreach ($gauges as $gauge) {
            $series[$gauge] = $this->rows->between($gauge, $start, $end);
        }
        $points = [];
        foreach (array_keys($series[$gauges[0] ?? ''] ?? []) as $timestamp) {
            $flows = [];
            foreach ($gauges as $gauge) {
                if (isset($series[$gauge][$timestamp])) {
                    $flows[$gauge] = $series[$gauge][$timestamp];
                }
            }
            $kw = HydroModel::powerKw($units, $flows, $designFlows);
            if (null === $kw) {
                continue;
            }
            $points[] = [
                'time' => $this->time->format(new DateTimeImmutable('@' . $timestamp)),
                'kw' => round($kw, 1),
            ];
        }

        return [
            'date' => $today->format('Y-m-d'),
            'points' => $points,
            'kwhSoFar' => GenerationEstimator::energyKwh(array_column($points, 'kw')),
        ];
    }
}
```

- [ ] **Step 4: Write `src/Controller/Api/HydroController.php`**

```php
<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Hydro\HydroProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Hydropower live: estimate from the river gauges, sum over all units.
 */
final readonly class HydroController
{
    public function __construct(
        private HydroProvider $hydro,
    ) {}

    #[Route('/api/hydro', name: 'api_hydro', methods: ['GET'])]
    #[Cache(maxage: 900, public: true)]
    public function hydro(): JsonResponse
    {
        $response = new JsonResponse(null);
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_PRESERVE_ZERO_FRACTION);

        return $response->setData($this->hydro->hydro());
    }
}
```

- [ ] **Step 5: Document the path in `config/openapi.json`**

`tests/Functional/Api/OpenApiTest.php` fails until every public route is documented. Add this entry to `paths`, after `/api/heat-pump` (keep the file's indentation):

```json
"/api/hydro": {
  "get": {
    "summary": "Wasserkraft live: geschätzte Leistung aller Wasserkraftanlagen aus den Abflusspegeln",
    "responses": {
      "200": {
        "description": "Erfolg",
        "content": {
          "application/json": {
            "schema": {
              "type": "object",
              "properties": {
                "calibrated": { "type": "boolean" },
                "nowKw": { "type": ["number", "null"] },
                "shareOfCapacity": { "type": ["number", "null"] },
                "consumptionShare": { "type": ["number", "null"] },
                "asOf": { "type": ["string", "null"] },
                "capacityKw": { "type": "number" },
                "units": { "type": "integer" },
                "gauges": { "type": "array" },
                "day": { "type": "object" },
                "assumptions": { "type": "object" }
              }
            },
            "example": {
              "calibrated": true,
              "nowKw": 1840.0,
              "shareOfCapacity": 0.667,
              "consumptionShare": 0.21,
              "asOf": "2026-12-20T11:30:00+01:00",
              "capacityKw": 2760.0,
              "units": 6,
              "gauges": [
                { "key": "tuerkheim", "name": "Türkheim", "river": "Wertach", "flowM3s": 8.33, "asOf": "2026-12-20T11:30:00+01:00" },
                { "key": "langerringen", "name": "Langerringen", "river": "Singold", "flowM3s": 0.862, "asOf": "2026-12-20T11:30:00+01:00" }
              ],
              "day": { "date": "2026-12-20", "points": [{ "time": "2026-12-20T00:00:00+01:00", "kw": 2100.0 }], "kwhSoFar": 22400.0 },
              "assumptions": {
                "fullLoadHours": 4132,
                "source": "Energienutzungsplan (bifa, 27.03.2025), Tabelle 29: 21.361 MWh/a bei 5.170 kW",
                "calibrationYears": 10,
                "maxAgeMinutes": 180,
                "gauges": [{ "key": "tuerkheim", "name": "Türkheim", "river": "Wertach", "designFlowM3s": 12.0 }]
              }
            }
          }
        }
      }
    }
  }
}
```

The numbers in the example are illustrative (`designFlowM3s` is not the calibrated value).

- [ ] **Step 6: Run the tests**

Run: `rm -f /tmp/singold_test.db; DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Functional/Api tests/Unit/Hydro`
Expected: PASS, including `OpenApiTest`.

- [ ] **Step 7: Commit**

```bash
git add src/Hydro/HydroProvider.php src/Controller/Api/HydroController.php config/openapi.json tests/Functional/Api/HydroApiTest.php tests/Unit/Hydro/HydroProviderTest.php
git commit -m "feat(api): add the hydropower estimate endpoint"
```

---

### Task 7: Calibration (`app:hydro:calibrate`)

**Files:**
- Create: `src/Hydro/GkdDailyParser.php`
- Create: `src/Hydro/DesignFlowCalibrator.php`
- Create: `src/Hydro/CalibrationResult.php`
- Create: `src/Command/HydroCalibrateCommand.php`
- Create: `tests/Fixtures/gkd/tuerkheim-tageswerte.csv` (cut from the operator's real download)
- Test: `tests/Unit/Hydro/GkdDailyParserTest.php`, `tests/Unit/Hydro/DesignFlowCalibratorTest.php`, `tests/Functional/Command/HydroCalibrateCommandTest.php`

**Precondition (operator step 1 of the spec):** the GKD daily values of both gauges lie in `var/hydro/` (git-ignored), downloaded from `https://www.gkd.bayern.de/de/fluesse/abfluss/iller_lech/tuerkheim-12406008/download` and `…/langerringen-12483009/download` with "Gesamtzeitraum" and "Tageswerte", unzipped. If the directory is empty, build everything in this task except Step 1 and the real-file test, and name the gap in the report.

**Interfaces:**
- Produces: `GkdDailyParser::parse(string $content): array<string, float>` (`Y-m-d` => m³/s daily mean; input already UTF-8). Throws `RuntimeException` when no data row is found.
- Produces: `CalibrationResult` with public readonly `designFlow: float`, `hoursByYear: array<int, float>`, `skippedYears: list<int>`.
- Produces: `DesignFlowCalibrator::calibrate(array $daily, float $targetHours, int $years, int $maxMissingDays = 10): CalibrationResult`. Throws `RuntimeException` when no usable year remains or the target cannot be reached.

- [ ] **Step 1: Look at the real file and cut the fixture**

The format was not known when this plan was written (expected: ISO 8859-1, a block of metadata lines, then a header line beginning with `Datum` and semicolon-separated rows with a German date and decimal comma). Look first:

```bash
ls -la var/hydro/
for f in var/hydro/*; do echo "== $f"; iconv -f ISO-8859-1 -t UTF-8 "$f" | head -20; iconv -f ISO-8859-1 -t UTF-8 "$f" | tail -3; done
```

Then cut the fixture: all lines before the first data row, the rows of the last two full calendar years, and the rows of the current year. Keep the original encoding:

```bash
mkdir -p tests/Fixtures/gkd && python3 -I - <<'EOF'
import glob, re
path = sorted(glob.glob('var/hydro/*uerkheim*'))[0]
lines = open(path, encoding='iso-8859-1').read().splitlines()
is_row = lambda l: re.match(r'^\d{2}\.\d{2}\.\d{4}|^\d{4}-\d{2}-\d{2}', l)
first = next(i for i, l in enumerate(lines) if is_row(l))
years = sorted({re.search(r'\d{4}', l).group() for l in lines[first:] if is_row(l)})[-3:]
keep = lines[:first] + [l for l in lines[first:] if is_row(l) and re.search(r'\d{4}', l).group() in years]
open('tests/Fixtures/gkd/tuerkheim-tageswerte.csv', 'w', encoding='iso-8859-1').write('\n'.join(keep) + '\n')
print(len(keep), 'lines, years', years)
EOF
```

If the real format differs from what `GkdDailyParser` below expects (other separator, date format, mean not in the column headed `Mittelwert`, values in another unit), adapt the parser and its tests to the real file and say so in the report. Do not guess: the fixture decides.

- [ ] **Step 2: Write the failing parser test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Hydro;

use App\Hydro\GkdDailyParser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class GkdDailyParserTest extends TestCase
{
    public function testReadsTheMeanColumnWithGermanDatesAndDecimals(): void
    {
        $csv = "Quelle:;Bayerisches Landesamt für Umwelt\n"
            . "Messstellen-Name:;Türkheim\n"
            . "\n"
            . "Datum;Mittelwert;Maximum;Minimum;Prüfstatus\n"
            . "01.01.2025;12,3;15,0;10,1;Geprüft\n"
            . "02.01.2025;1.234,5;;;Rohdaten\n"
            . "03.01.2025;;;;Rohdaten\n"
            . "04.01.2025;--;;;Rohdaten\n";

        static::assertSame(
            ['2025-01-01' => 12.3, '2025-01-02' => 1234.5],
            new GkdDailyParser()->parse($csv),
        );
    }

    public function testFallsBackToTheSecondColumnWithoutAHeaderAndAcceptsIsoDates(): void
    {
        static::assertSame(
            ['2025-01-01' => 3.5],
            new GkdDailyParser()->parse("2025-01-01;3.5;x\r\n"),
        );
    }

    public function testThrowsWithoutAnyDataRow(): void
    {
        $this->expectException(RuntimeException::class);

        new GkdDailyParser()->parse("Quelle:;LfU\nDatum;Mittelwert\n");
    }

    public function testReadsTheRealDownload(): void
    {
        $file = __DIR__ . '/../../Fixtures/gkd/tuerkheim-tageswerte.csv';
        if (!is_file($file)) {
            static::markTestSkipped('The operator has not provided the GKD download yet.');
        }
        $daily = new GkdDailyParser()->parse(mb_convert_encoding((string) file_get_contents($file), 'UTF-8', 'ISO-8859-1'));

        // Two full years and a part of the third
        static::assertGreaterThan(730, count($daily));
        foreach ($daily as $date => $flow) {
            static::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $date);
            // Türkheim: lowest flow on record 1.32, highest 390 m³/s
            static::assertGreaterThan(0.5, $flow);
            static::assertLessThan(500.0, $flow);
        }
    }
}
```

- [ ] **Step 3: Write `src/Hydro/GkdDailyParser.php`**

```php
<?php

declare(strict_types=1);

namespace App\Hydro;

use DateTimeImmutable;
use RuntimeException;

/**
 * Daily mean discharge from a download of the Gewässerkundlicher Dienst Bayern (semicolon-separated, metadata lines
 * before the header). Expects UTF-8: the download itself is ISO 8859-1 and is converted by the caller.
 */
final readonly class GkdDailyParser
{
    private const string MEAN_HEADER = 'Mittelwert';
    private const string NUMBER = '/^-?(\d{1,3}(\.\d{3})+|\d+)(,\d+)?$|^-?\d+\.\d+$/';

    /**
     * @return array<string, float> Y-m-d => m³/s
     */
    public function parse(string $content): array
    {
        $column = 1;
        $daily = [];
        foreach (preg_split('/\R/', $content) ?: [] as $line) {
            $cells = array_map(trim(...), explode(';', $line));
            if ('Datum' === $cells[0]) {
                $found = array_search(self::MEAN_HEADER, $cells, true);
                $column = is_int($found) ? $found : 1;
                continue;
            }
            $date = self::date($cells[0]);
            $value = $cells[$column] ?? '';
            if (null === $date || 1 !== preg_match(self::NUMBER, $value)) {
                continue;
            }
            $daily[$date] = str_contains($value, ',')
                ? (float) str_replace(['.', ','], ['', '.'], $value)
                : (float) $value;
        }
        if ([] === $daily) {
            throw new RuntimeException('GKD file has no daily values');
        }

        return $daily;
    }

    private static function date(string $cell): ?string
    {
        foreach (['!d.m.Y', '!Y-m-d'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, substr($cell, 0, 10));
            if (false !== $date && $date->format(substr($format, 1)) === substr($cell, 0, 10)) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }
}
```

- [ ] **Step 4: Write the failing calibrator test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Hydro;

use App\Hydro\DesignFlowCalibrator;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DesignFlowCalibratorTest extends TestCase
{
    /**
     * @param callable(DateTimeImmutable): ?float $flow null = day missing
     *
     * @return array<string, float>
     */
    private static function series(string $from, string $to, callable $flow): array
    {
        $daily = [];
        for ($day = new DateTimeImmutable($from); $day <= new DateTimeImmutable($to); $day = $day->modify('+1 day')) {
            $value = $flow($day);
            if (null !== $value) {
                $daily[$day->format('Y-m-d')] = $value;
            }
        }

        return $daily;
    }

    public function testConstantFlowHasAClosedSolution(): void
    {
        // 2025 has 8760 h: 8760 × 2 ÷ Q = 4132  =>  Q = 4.2401
        $daily = self::series('2025-01-01', '2026-03-01', static fn(): float => 2.0);

        $result = new DesignFlowCalibrator()->calibrate($daily, 4132.0, 10);

        static::assertEqualsWithDelta(4.2401, $result->designFlow, 0.0005);
        static::assertSame([2025], array_keys($result->hoursByYear));
        static::assertEqualsWithDelta(4132.0, $result->hoursByYear[2025], 0.5);
        static::assertSame([], $result->skippedYears);
    }

    public function testHighFlowDaysAreCappedAndTheMeanOverTheYearsHitsTheTarget(): void
    {
        // January to April at 10 m³/s, the rest of each year at 1 m³/s
        $daily = self::series('2023-01-01', '2026-01-15', static fn(DateTimeImmutable $day): float => (int) $day->format('n') <= 4
            ? 10.0
            : 1.0);

        $result = new DesignFlowCalibrator()->calibrate($daily, 4132.0, 2);

        // Only the last two full years before the newest year in the data
        static::assertSame([2024, 2025], array_keys($result->hoursByYear));
        static::assertEqualsWithDelta(4132.0, array_sum($result->hoursByYear) / 2, 0.5);
        // The solution lies between the two flows (about 4.7 m³/s), so the wet months run at full power
        static::assertGreaterThan(1.0, $result->designFlow);
        static::assertLessThan(10.0, $result->designFlow);
    }

    public function testAYearWithTooManyGapsIsSkippedAndFewGapsCountWithTheYearlyMean(): void
    {
        $daily = self::series('2024-01-01', '2026-01-15', static function (DateTimeImmutable $day): ?float {
            // 2024: all of February missing (29 days); 2025: five days missing
            if ('2024-02' === $day->format('Y-m') || in_array($day->format('Y-m-d'), ['2025-03-01', '2025-03-02', '2025-03-03', '2025-03-04', '2025-03-05'], true)) {
                return null;
            }

            return 2.0;
        });

        $result = new DesignFlowCalibrator()->calibrate($daily, 4132.0, 10);

        static::assertSame([2024], $result->skippedYears);
        static::assertSame([2025], array_keys($result->hoursByYear));
        // The five gaps count with the yearly mean, so the closed solution still holds
        static::assertEqualsWithDelta(4.2401, $result->designFlow, 0.0005);
    }

    public function testThrowsWithoutAUsableYear(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no full year');

        new DesignFlowCalibrator()->calibrate(self::series('2026-01-01', '2026-06-30', static fn(): float => 2.0), 4132.0, 10);
    }

    public function testThrowsWhenTheTargetCannotBeReached(): void
    {
        // The river is dry on 300 days: at most 65 × 24 = 1560 full-load hours
        $daily = self::series('2025-01-01', '2026-01-15', static fn(DateTimeImmutable $day): float => (int) $day->format('z') < 65
            ? 2.0
            : 0.0);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('cannot be reached');

        new DesignFlowCalibrator()->calibrate($daily, 4132.0, 10);
    }
}
```

- [ ] **Step 5: Write `src/Hydro/CalibrationResult.php` and `src/Hydro/DesignFlowCalibrator.php`**

```php
<?php

declare(strict_types=1);

namespace App\Hydro;

final readonly class CalibrationResult
{
    /**
     * @param array<int, float> $hoursByYear year => full-load hours with this design flow
     * @param list<int> $skippedYears years with too many missing days
     */
    public function __construct(
        public float $designFlow,
        public array $hoursByYear,
        public array $skippedYears,
    ) {}
}
```

```php
<?php

declare(strict_types=1);

namespace App\Hydro;

use DateTimeImmutable;
use RuntimeException;

/**
 * Finds the design flow of a gauge: the flow at which a run-of-river unit reaches its rated power, chosen so that the
 * mean full-load hours of the last full calendar years match the target.
 */
final readonly class DesignFlowCalibrator
{
    private const int ITERATIONS = 60;

    /**
     * @param array<string, float> $daily Y-m-d => daily mean discharge in m³/s
     */
    public function calibrate(array $daily, float $targetHours, int $years, int $maxMissingDays = 10): CalibrationResult
    {
        if ([] === $daily) {
            throw new RuntimeException('no daily values');
        }
        $newest = (int) substr((string) max(array_keys($daily)), 0, 4);

        $series = [];
        $skipped = [];
        for ($year = $newest - $years; $year < $newest; ++$year) {
            $flows = self::year($daily, $year);
            $expected = (int) new DateTimeImmutable($year . '-12-31')->format('z') + 1;
            $present = array_filter($flows, static fn(?float $flow): bool => null !== $flow);
            if ([] === $present) {
                continue;
            }
            if (($expected - count($present)) > $maxMissingDays) {
                $skipped[] = $year;
                continue;
            }
            $mean = array_sum($present) / count($present);
            $series[$year] = array_map(static fn(?float $flow): float => max(0.0, $flow ?? $mean), $flows);
        }
        if ([] === $series) {
            throw new RuntimeException('no full year with enough daily values');
        }

        $low = 1e-6;
        $high = max(array_map(max(...), $series)) * 1000.0 + 1.0;
        if (self::meanHours($series, $low) < $targetHours) {
            throw new RuntimeException(sprintf('%.0f full-load hours cannot be reached with this series', $targetHours));
        }
        for ($i = 0; $i < self::ITERATIONS; ++$i) {
            $middle = ($low + $high) / 2;
            // More design flow means fewer full-load hours
            if (self::meanHours($series, $middle) > $targetHours) {
                $low = $middle;
            } else {
                $high = $middle;
            }
        }
        $designFlow = ($low + $high) / 2;

        $hours = [];
        foreach ($series as $year => $flows) {
            $hours[$year] = round(self::hours($flows, $designFlow), 1);
        }

        return new CalibrationResult(round($designFlow, 4), $hours, $skipped);
    }

    /**
     * @param array<string, float> $daily
     *
     * @return list<?float> one entry per calendar day, null = missing
     */
    private static function year(array $daily, int $year): array
    {
        $flows = [];
        $end = new DateTimeImmutable($year . '-12-31');
        for ($day = new DateTimeImmutable($year . '-01-01'); $day <= $end; $day = $day->modify('+1 day')) {
            $flows[] = $daily[$day->format('Y-m-d')] ?? null;
        }

        return $flows;
    }

    /**
     * @param array<int, list<float>> $series
     */
    private static function meanHours(array $series, float $designFlow): float
    {
        $sum = 0.0;
        foreach ($series as $flows) {
            $sum += self::hours($flows, $designFlow);
        }

        return $sum / count($series);
    }

    /**
     * @param list<float> $flows
     */
    private static function hours(array $flows, float $designFlow): float
    {
        $hours = 0.0;
        foreach ($flows as $flow) {
            $hours += min(1.0, $flow / $designFlow) * 24.0;
        }

        return $hours;
    }
}
```

- [ ] **Step 6: Write the failing command test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Functional\Command;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class HydroCalibrateCommandTest extends KernelTestCase
{
    private static function tester(): CommandTester
    {
        return new CommandTester(new Application(static::bootKernel())->find('app:hydro:calibrate'));
    }

    private static function file(string $content): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'gkd');
        file_put_contents($file, mb_convert_encoding($content, 'ISO-8859-1', 'UTF-8'));

        return $file;
    }

    public function testPrintsTheDesignFlowAndTheHoursPerYear(): void
    {
        $rows = "Messstellen-Name:;Türkheim\nDatum;Mittelwert;Prüfstatus\n";
        for ($day = new \DateTimeImmutable('2025-01-01'); $day <= new \DateTimeImmutable('2026-01-10'); $day = $day->modify('+1 day')) {
            $rows .= $day->format('d.m.Y') . ";2,0;Geprüft\n";
        }
        $file = self::file($rows);
        $tester = self::tester();

        $status = $tester->execute(['gauge' => 'tuerkheim', 'file' => $file]);
        unlink($file);

        static::assertSame(Command::SUCCESS, $status);
        $output = $tester->getDisplay();
        static::assertStringContainsString('Türkheim', $output);
        static::assertStringContainsString('design_flow: 4.24', $output);
        static::assertStringContainsString('2025', $output);
        static::assertStringContainsString('4132', $output);
    }

    public function testUnknownGaugeAndMissingFileFail(): void
    {
        $tester = self::tester();

        static::assertSame(Command::FAILURE, $tester->execute(['gauge' => 'isar', 'file' => '/nonexistent']));
        static::assertStringContainsString('tuerkheim, langerringen', $tester->getDisplay());

        static::assertSame(Command::FAILURE, $tester->execute(['gauge' => 'tuerkheim', 'file' => '/nonexistent']));
        static::assertStringContainsString('/nonexistent', $tester->getDisplay());
    }

    public function testAnUnusableFileFailsWithTheReason(): void
    {
        $file = self::file("Datum;Mittelwert\n");
        $tester = self::tester();

        $status = $tester->execute(['gauge' => 'tuerkheim', 'file' => $file]);
        unlink($file);

        static::assertSame(Command::FAILURE, $status);
        static::assertStringContainsString('no daily values', $tester->getDisplay());
    }
}
```

- [ ] **Step 7: Write `src/Command/HydroCalibrateCommand.php`**

Read `src/Command/ScenarioBuildReferenceCommand.php` first and follow its style for attributes and output.

```php
<?php

declare(strict_types=1);

namespace App\Command;

use App\Hydro\DesignFlowCalibrator;
use App\Hydro\GkdDailyParser;
use App\Hydro\HydroConfig;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:hydro:calibrate',
    description: 'Computes the design flow of a gauge from GKD daily values, for app.hydro.gauges.<gauge>.design_flow',
)]
final class HydroCalibrateCommand extends Command
{
    public function __construct(
        private readonly HydroConfig $config,
        private readonly GkdDailyParser $parser,
        private readonly DesignFlowCalibrator $calibrator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('gauge', InputArgument::REQUIRED, 'Key of the gauge in app.hydro.gauges')
            ->addArgument('file', InputArgument::REQUIRED, 'GKD download with daily values (ISO 8859-1)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $gauge = (string) $input->getArgument('gauge');
        $file = (string) $input->getArgument('file');

        $known = array_column($this->config->gauges(), 'name', 'key');
        if (!isset($known[$gauge])) {
            $io->error(sprintf('Unknown gauge "%s". Configured: %s', $gauge, implode(', ', array_keys($known))));

            return Command::FAILURE;
        }
        $content = is_file($file) ? file_get_contents($file) : false;
        if (false === $content) {
            $io->error(sprintf('Cannot read %s', $file));

            return Command::FAILURE;
        }

        try {
            $result = $this->calibrator->calibrate(
                $this->parser->parse(mb_convert_encoding($content, 'UTF-8', 'ISO-8859-1')),
                (float) $this->config->fullLoadHours,
                $this->config->calibrationYears,
            );
        } catch (RuntimeException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->title(sprintf('%s: Ausbauabfluss für %d Volllaststunden', $known[$gauge], $this->config->fullLoadHours));
        $rows = [];
        foreach ($result->hoursByYear as $year => $hours) {
            $rows[] = [(string) $year, number_format($hours, 0, ',', '.')];
        }
        $io->table(['Jahr', 'Volllaststunden'], $rows);
        if ([] !== $result->skippedYears) {
            $io->warning('Ausgelassen (zu viele fehlende Tage): ' . implode(', ', $result->skippedYears));
        }
        $io->writeln(sprintf('design_flow: %s', rtrim(rtrim(number_format($result->designFlow, 4, '.', ''), '0'), '.')));
        $io->writeln(sprintf('Eintragen unter app.hydro.gauges.%s.design_flow in config/packages/singoldstrom.yaml.', $gauge));

        return Command::SUCCESS;
    }
}
```

- [ ] **Step 8: Run the tests**

Run: `rm -f /tmp/singold_test.db; DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Unit/Hydro tests/Functional/Command/HydroCalibrateCommandTest.php`
Expected: PASS. `testReadsTheRealDownload` is skipped only if the operator's file was not there in Step 1.

- [ ] **Step 9: Try it on the real files (if present) and report the numbers**

```bash
ls var/hydro/
php bin/console app:hydro:calibrate tuerkheim var/hydro/<file of gauge 12406008>
php bin/console app:hydro:calibrate langerringen var/hydro/<file of gauge 12483009>
```

Do **not** write the result into the config: the operator enters and commits `design_flow`. Put both design flows and the full-load hours per year into the report. A design flow above the gauge's mean flow by more than a factor of three, or hours per year swinging by more than ±40 %, is worth a sentence in the report (for Türkheim the long-term mean flow is 16.3 m³/s).

- [ ] **Step 10: Commit**

```bash
git add src/Hydro/GkdDailyParser.php src/Hydro/DesignFlowCalibrator.php src/Hydro/CalibrationResult.php src/Command/HydroCalibrateCommand.php tests/Unit/Hydro/GkdDailyParserTest.php tests/Unit/Hydro/DesignFlowCalibratorTest.php tests/Functional/Command/HydroCalibrateCommandTest.php
git add tests/Fixtures/gkd 2>/dev/null || true
git commit -m "feat(estimation): calibrate the design flow from daily discharge"
```

---

### Task 8: City mix, meta and status

**Files:**
- Modify: `src/Api/CityMixProvider.php` (new field `hydroNowKw`)
- Modify: `src/Api/MetaProvider.php` (source `hnd`, `assumptions.hydro`)
- Modify: `src/Monitoring/SourceStatus.php` (entry `hydro` with `note`)
- Modify: `config/openapi.json` (examples of `/api/mix`, `/api/meta`, `/api/status` where they list these fields)
- Test: `tests/Functional/Api/CityMixApiTest.php`, `tests/Functional/Monitoring/SourceStatusTest.php`, and the test that covers `/api/meta` (find it with `grep -rl "api/meta" tests/Functional`)

**Interfaces:**
- Consumes: `HydroProvider::nowKw(): ?float`, `HydroProvider::unassignedUnits(): int`, `HydroConfig::assumptions()`, `HydroConfig::$license`.
- Produces: `/api/mix` field `hydroNowKw: ?float`; `/api/meta` source `{key: 'hnd', …}` and `assumptions.hydro`; `/api/status` source `{key: 'hydro', label: 'Abfluss (HND Bayern)', …, note: ?string}`. `note` exists only on the `hydro` entry.

- [ ] **Step 1: Write the failing tests**

In `tests/Functional/Api/CityMixApiTest.php` add (reuse the file's existing setup helper if it has one instead of `$this->world()`):

```php
    public function testHydropowerHasALiveValueOnceTheGaugesAreStored(): void
    {
        $this->world();
        static::assertNull($this->get('/api/mix')['hydroNowKw']);

        $updater = static::getContainer()->get(\App\Hydro\RiverFlowUpdater::class);
        static::assertInstanceOf(\App\Hydro\RiverFlowUpdater::class, $updater);
        // world() ran the irradiance updater, not the cron: the gauges are still empty
        $updater->updateIfDue();

        // 150 kW × 5 ÷ 10
        static::assertSame(75.0, $this->get('/api/mix')['hydroNowKw']);
    }
```

In `tests/Functional/Monitoring/SourceStatusTest.php`: add `'hydro' => 'unknown'` to the expected map of `testUnknownWithoutAnyRun` at the position where the entry is inserted (after `'weather'`), and add:

```php
    public function testHydroFollowsItsOwnThresholdsAndNamesUnassignedUnits(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();

        self::saveRun(ImportType::Hydro, '2026-12-17 10:30:00 UTC');
        static::assertSame('green', self::levels()['hydro']);

        // A failed last run with a recent success is a warning, not an outage
        self::saveRun(ImportType::Hydro, '2026-12-17 10:45:00 UTC', false, 'https://hnd.test/secret');
        static::assertSame('yellow', self::levels()['hydro']);

        $status = static::getContainer()->get(SourceStatus::class);
        static::assertInstanceOf(SourceStatus::class, $status);
        $hydro = array_values(array_filter($status->sources(), static fn(array $source): bool => 'hydro' === $source['key']))[0];
        static::assertSame('Abfluss (HND Bayern)', $hydro['label']);
        // No MaStR import in this test: nothing unassigned
        static::assertNull($hydro['note'] ?? null);
        static::assertStringNotContainsString('secret', (string) json_encode($hydro));
    }

    public function testHydroTurnsRedAfterTwelveHours(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::saveRun(ImportType::Hydro, '2026-12-16 22:59:00 UTC');

        static::assertSame('red', self::levels()['hydro']);
    }
```

Add a test for the note where the MaStR fixture is imported (`tests/Functional/Api/OpenDataApiTest.php` or the file that tests `/api/status`; find it with `grep -rl "api/status" tests/Functional`):

```php
    public function testStatusNamesHydropowerUnitsWithoutAGauge(): void
    {
        $this->world(withEstimates: false);

        $sources = $this->get('/api/status')['sources'];
        static::assertIsArray($sources);
        $hydro = array_values(array_filter($sources, static fn(mixed $source): bool => is_array($source) && 'hydro' === $source['key']))[0];

        // SEE900000000202 of the fixture is not in app.hydro.units
        static::assertSame('1 Wasserkraftanlage ist keinem Pegel zugeordnet und zählt nicht mit.', $hydro['note']);
    }
```

In the `/api/meta` test add:

```php
    public function testMetaNamesTheGaugeSourceAndTheHydroAssumptions(): void
    {
        $this->world(withEstimates: false);

        $meta = $this->get('/api/meta');

        static::assertIsArray($meta['sources']);
        $hnd = array_values(array_filter($meta['sources'], static fn(mixed $source): bool => is_array($source) && 'hnd' === $source['key']))[0];
        static::assertSame('Bayerisches Landesamt für Umwelt', $hnd['publisher']);
        static::assertSame('CC BY 4.0', $hnd['license']);
        static::assertIsArray($meta['assumptions']);
        static::assertIsArray($meta['assumptions']['hydro']);
        static::assertSame(4132, $meta['assumptions']['hydro']['fullLoadHours']);
        static::assertSame(10.0, $meta['assumptions']['hydro']['gauges'][0]['designFlowM3s']);
    }
```

- [ ] **Step 2: Run them to see them fail**

Run: `rm -f /tmp/singold_test.db; DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Functional/Api tests/Functional/Monitoring`
Expected: FAIL on the new assertions (`hydroNowKw` missing, no `hydro` source).

- [ ] **Step 3: `CityMixProvider`**

Add `use App\Hydro\HydroProvider;` and the constructor argument `private HydroProvider $hydro,` after `private PlantProvider $plants,`. Extend the return type annotation of `mix()` with `hydroNowKw: ?float` and add to the returned array, after the `solarNowKw` line:

```php
            'hydroNowKw' => $this->hydro->nowKw(),
```

Change the first sentence of the class doc comment to: `Installed generation capacity of the city by kind (MaStR). Solar and hydropower have a live value (hydropower: estimate from river gauges); wind and combined heat and power are shown with their installed capacity.`

- [ ] **Step 4: `MetaProvider`**

Add `use App\Hydro\HydroConfig;` and the constructor argument `private HydroConfig $hydro,` after `private ConsumptionMeta $consumption,`. Add to `sources`, after the `kba` entry:

```php
                [
                    'key' => 'hnd',
                    'name' => 'Abfluss an Wertach und Singold (Pegel Türkheim und Langerringen)',
                    'publisher' => 'Bayerisches Landesamt für Umwelt',
                    'url' => 'https://www.hnd.bayern.de',
                    'license' => $this->hydro->license,
                ],
```

Add to `assumptions` (next to the other blocks such as `bestTimes`):

```php
                'hydro' => $this->hydro->assumptions(),
```

- [ ] **Step 5: `SourceStatus`**

Add `use App\Hydro\HydroProvider;` and three constructor arguments at the end:

```php
        #[Autowire('%app.status.hydro_warn_minutes%')]
        private int $hydroWarnMinutes,
        #[Autowire('%app.status.hydro_error_minutes%')]
        private int $hydroErrorMinutes,
        private HydroProvider $hydro,
```

In `sources()` insert after the `weather` entry:

```php
            $this->hydro(),
```

Add the method and widen the `@return` of `sources()` by `, note?: ?string` inside the array shape:

```php
    /**
     * A failed fetch is only a warning while the last success is recent: the card itself says when its data is too
     * old. The note names operating hydropower units no gauge is assigned to.
     *
     * @return array{key: string, label: string, level: string, lastSuccessAt: ?string, lastRunAt: ?string, lastRunOk: ?bool, dataUntil: ?string, note: ?string}
     */
    private function hydro(): array
    {
        $unassigned = $this->hydro->unassignedUnits();

        return [
            ...$this->import(
                'hydro',
                'Abfluss (HND Bayern)',
                ImportType::Hydro,
                $this->hydroWarnMinutes * 60,
                $this->hydroErrorMinutes * 60,
                false,
            ),
            'note' => match (true) {
                0 === $unassigned => null,
                1 === $unassigned => '1 Wasserkraftanlage ist keinem Pegel zugeordnet und zählt nicht mit.',
                default => $unassigned . ' Wasserkraftanlagen sind keinem Pegel zugeordnet und zählen nicht mit.',
            },
        ];
    }
```

`App\Monitoring\DataHealth` stays as it is: an HND outage does not put "Daten veraltet" on the dashboard, because no PV figure depends on it.

- [ ] **Step 6: Update the examples in `config/openapi.json`**

Add `"hydroNowKw": 1840.0` after `solarNowKw` in the example of `/api/mix` (and `"hydroNowKw": { "type": ["number", "null"] }` in its schema properties if `solarNowKw` is listed there). If the examples of `/api/meta` and `/api/status` list sources, add the `hnd` source and the `hydro` status entry in the same form as their neighbours.

- [ ] **Step 7: Run the whole backend suite**

Run: `rm -f /tmp/singold_test.db; DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit`
Expected: PASS. Tests that compare complete source lists or status maps need the new entry; `tests/Unit` tests that construct `CityMixProvider`, `MetaProvider` or `SourceStatus` by hand need the new argument.

- [ ] **Step 8: Commit**

```bash
git add src/Api/CityMixProvider.php src/Api/MetaProvider.php src/Monitoring/SourceStatus.php config/openapi.json tests
git commit -m "feat(api): show hydropower in the city mix, the sources and the status"
```

---

### Task 9: Frontend types, fixtures and the card „Wasserkraft jetzt“

**Files:**
- Modify: `frontend/src/api/types.ts`
- Modify: `frontend/src/test/fixtures.ts`
- Create: `frontend/src/components/dashboard/HydroCard.tsx`
- Modify: `frontend/src/pages/HomePage.tsx`
- Test: `frontend/src/components/dashboard/HydroCard.test.tsx`; extend the existing `HomePage` test if there is one (`ls frontend/src/pages/*.test.tsx`)

**Interfaces:**
- Produces: type `Hydro` (below), fixture `hydro: Hydro`, component `HydroCard({ data }: { data: Hydro })`.
- Produces: `CityMix.hydroNowKw: number | null`, `SourceState.note?: string | null`, `Meta.assumptions.hydro: HydroAssumptions`, with fixture values (used by Tasks 10 and 11).
- Placement: its own row directly above „Beste Zeit für Strom“, after `<ReviewTeaser />`.

- [ ] **Step 1: Add the types to `frontend/src/api/types.ts`**

```ts
export interface HydroGauge {
  key: string;
  name: string;
  river: string;
  /** Ausbauabfluss aus der Kalibrierung; null = noch nicht kalibriert */
  designFlowM3s: number | null;
}

export interface HydroAssumptions {
  fullLoadHours: number;
  source: string;
  calibrationYears: number;
  maxAgeMinutes: number;
  gauges: HydroGauge[];
}

/** GET /api/hydro: geschätzte Leistung aller Wasserkraftanlagen aus den Abflusspegeln, nur als Summe */
export interface Hydro {
  /** false, solange ein Ausbauabfluss fehlt: dann gibt es keine Schätzung */
  calibrated: boolean;
  /** null ohne Kalibrierung, ohne Daten oder bei zu alten Daten */
  nowKw: number | null;
  shareOfCapacity: number | null;
  /** Anteil am geschätzten Verbrauch der Stadt (0–1) */
  consumptionShare: number | null;
  asOf: string | null;
  capacityKw: number;
  units: number;
  gauges: { key: string; name: string; river: string; flowM3s: number | null; asOf: string | null }[];
  day: { date: string; points: { time: string; kw: number }[]; kwhSoFar: number };
  assumptions: HydroAssumptions;
}
```

In `CityMix` add after `solarNowShareOfCapacity`:

```ts
  /** Schätzung aus Abflusspegeln; null ohne Kalibrierung oder aktuelle Daten */
  hydroNowKw: number | null;
```

In `SourceState` add:

```ts
  /** nur bei „hydro“: Hinweis auf nicht zugeordnete Anlagen */
  note?: string | null;
```

In `Meta['assumptions']` add `hydro: HydroAssumptions;`.

- [ ] **Step 2: Add the fixtures to `frontend/src/test/fixtures.ts`**

Add `Hydro` to the type import and:

```ts
export const hydro: Hydro = {
  calibrated: true,
  nowKw: 1840,
  shareOfCapacity: 0.667,
  consumptionShare: 0.21,
  asOf: '2026-12-17T11:45:00+01:00',
  capacityKw: 2760,
  units: 6,
  gauges: [
    { key: 'tuerkheim', name: 'Türkheim', river: 'Wertach', flowM3s: 8.33, asOf: '2026-12-17T11:45:00+01:00' },
    { key: 'langerringen', name: 'Langerringen', river: 'Singold', flowM3s: 0.862, asOf: '2026-12-17T11:45:00+01:00' },
  ],
  day: {
    date: '2026-12-17',
    points: [
      { time: '2026-12-17T00:00:00+01:00', kw: 2100 },
      { time: '2026-12-17T06:00:00+01:00', kw: 2000 },
      { time: '2026-12-17T11:45:00+01:00', kw: 1840 },
    ],
    kwhSoFar: 22400,
  },
  assumptions: {
    fullLoadHours: 4132,
    source: 'Energienutzungsplan (bifa, 27.03.2025), Tabelle 29: 21.361 MWh/a bei 5.170 kW',
    calibrationYears: 10,
    maxAgeMinutes: 180,
    gauges: [
      { key: 'tuerkheim', name: 'Türkheim', river: 'Wertach', designFlowM3s: 12 },
      { key: 'langerringen', name: 'Langerringen', river: 'Singold', designFlowM3s: 1.1 },
    ],
  },
};
```

In the existing fixtures add `hydroNowKw: 1840` to `cityMix`, `hydro: hydro.assumptions` to `meta.assumptions` (move the `hydro` constant above `meta` or build the assumptions as their own constant used by both), and to `status.sources` the entry:

```ts
    {
      key: 'hydro',
      label: 'Abfluss (HND Bayern)',
      level: 'green',
      lastSuccessAt: '2026-12-17T11:46:00+01:00',
      lastRunAt: '2026-12-17T11:46:00+01:00',
      lastRunOk: true,
      dataUntil: null,
      note: '1 Wasserkraftanlage ist keinem Pegel zugeordnet und zählt nicht mit.',
    },
```

- [ ] **Step 3: Write the failing test `frontend/src/components/dashboard/HydroCard.test.tsx`**

```tsx
import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { hydro } from '../../test/fixtures';
import { HydroCard } from './HydroCard';

describe('HydroCard', () => {
  it('shows the estimated power, the share of consumption and the time of the gauges', () => {
    render(<HydroCard data={hydro} />);

    expect(screen.getByRole('heading', { name: 'Wasserkraft jetzt' })).toBeInTheDocument();
    expect(screen.getByText('1.840 kW')).toBeInTheDocument();
    expect(screen.getByText(/rund 21 % des geschätzten Verbrauchs/)).toBeInTheDocument();
    expect(screen.getByText(/Stand 11:45 Uhr/)).toBeInTheDocument();
    expect(screen.getByText(/Wertach 8,33 m³\/s, Singold 0,86 m³\/s/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Schätzung aus Abflusspegeln' })).toHaveAttribute('href', '/methodik#wasserkraft');
  });

  it('says so when the gauge data is too old', () => {
    render(<HydroCard data={{ ...hydro, nowKw: null, shareOfCapacity: null, consumptionShare: null }} />);

    expect(screen.getByRole('heading', { name: 'Wasserkraft jetzt' })).toBeInTheDocument();
    expect(screen.getByText('keine aktuellen Daten')).toBeInTheDocument();
    expect(screen.queryByText(/kW/)).not.toBeInTheDocument();
    expect(screen.getByText(/Letzter Pegelwert: .*11:45 Uhr/)).toBeInTheDocument();
  });

  it('says so when no gauge value has ever arrived', () => {
    render(<HydroCard data={{ ...hydro, nowKw: null, shareOfCapacity: null, consumptionShare: null, asOf: null }} />);

    expect(screen.getByText('keine aktuellen Daten')).toBeInTheDocument();
    expect(screen.queryByText(/Letzter Pegelwert/)).not.toBeInTheDocument();
  });

  it('renders nothing while the estimate is not calibrated', () => {
    const { container } = render(<HydroCard data={{ ...hydro, calibrated: false, nowKw: null }} />);
    expect(container).toBeEmptyDOMElement();
  });

  it('renders nothing without any assigned unit', () => {
    const { container } = render(<HydroCard data={{ ...hydro, units: 0, capacityKw: 0, nowKw: null }} />);
    expect(container).toBeEmptyDOMElement();
  });

  it('leaves out the consumption sentence when the share is unknown', () => {
    render(<HydroCard data={{ ...hydro, consumptionShare: null }} />);
    expect(screen.getByText('1.840 kW')).toBeInTheDocument();
    expect(screen.queryByText(/des geschätzten Verbrauchs/)).not.toBeInTheDocument();
  });
});
```

Check the exact output of `formatPower(1840)` and `formatPercent(0.21)` in `frontend/src/lib/format.ts` before running; if they format differently (e.g. `1,84 MW`, `21 %` with a narrow space), adjust the expected strings in the test, not the helpers.

- [ ] **Step 4: Run it to see it fail**

Run (in the Linux copy, see "Checks in the sandbox"): `npx vitest run src/components/dashboard/HydroCard.test.tsx`
Expected: FAIL, cannot find `./HydroCard`.

- [ ] **Step 5: Write `frontend/src/components/dashboard/HydroCard.tsx`**

```tsx
import type { Hydro } from '../../api/types';
import { clockTime, formatDateTime, formatNumber, formatPercent, formatPower } from '../../lib/format';

/**
 * Geschätzte Leistung aller Wasserkraftanlagen der Stadt aus den Abflusspegeln. Ohne Kalibrierung erscheint nichts;
 * sind die Pegelwerte zu alt, steht das da, statt eine Zahl zu zeigen.
 */
export function HydroCard({ data }: { data: Hydro }) {
  if (!data.calibrated || data.units === 0) {
    return null;
  }
  const flows = data.gauges
    .filter((gauge): gauge is Hydro['gauges'][number] & { flowM3s: number } => gauge.flowM3s !== null)
    .map((gauge) => `${gauge.river} ${formatNumber(gauge.flowM3s, 2)} m³/s`)
    .join(', ');

  return (
    <section aria-labelledby="hydro-heading" className="card">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="hydro-heading" className="text-h2 font-semibold">
          Wasserkraft jetzt
        </h2>
        <a className="text-sm text-muted underline" href="/methodik#wasserkraft">
          Schätzung aus Abflusspegeln
        </a>
      </div>
      {data.nowKw === null ? (
        <>
          <p className="mt-2 font-display text-2xl font-semibold">keine aktuellen Daten</p>
          {data.asOf === null ? null : <p className="mt-1 text-sm text-muted">Letzter Pegelwert: {formatDateTime(data.asOf)} Uhr</p>}
        </>
      ) : (
        <>
          <p className="mt-2 font-display text-3xl font-semibold tabular-nums">{formatPower(data.nowKw)}</p>
          <p className="mt-1">
            {data.consumptionShare === null ? null : <>Das sind rund {formatPercent(data.consumptionShare)} des geschätzten Verbrauchs der Stadt. </>}
            {formatNumber(data.units)} Anlagen mit zusammen {formatPower(data.capacityKw)}.
          </p>
          <p className="mt-1 text-sm text-muted">
            {data.asOf === null ? null : <>Stand {clockTime(data.asOf)} Uhr. </>}
            {flows === '' ? null : <>Abfluss: {flows}.</>}
          </p>
        </>
      )}
    </section>
  );
}
```

- [ ] **Step 6: Put it on the home page**

In `frontend/src/pages/HomePage.tsx`: add `Hydro` to the type import, `import { HydroCard } from '../components/dashboard/HydroCard';`, the hook `const hydro = useApi<Hydro>('/api/hydro', POLL_MS);` after `heatPump`, and directly after `<ReviewTeaser />`:

```tsx
      {hydro.status === 'ok' && hydro.data.calibrated && hydro.data.units > 0 ? (
        <div className="container-page mt-8">
          <HydroCard data={hydro.data} />
        </div>
      ) : null}
```

If there is a `HomePage` test that lists the requested URLs or mocks `fetch` per URL, add `/api/hydro` with the `hydro` fixture and assert that the heading „Wasserkraft jetzt“ appears.

- [ ] **Step 7: Run typecheck and tests**

Run: `npx tsc --noEmit -p . && npx vitest run`
Expected: PASS. `tsc` flags every fixture or object literal that now lacks `hydroNowKw` or `assumptions.hydro`; fix them by adding the field.

- [ ] **Step 8: Commit**

```bash
git add frontend/src/api/types.ts frontend/src/test/fixtures.ts frontend/src/components/dashboard/HydroCard.tsx frontend/src/components/dashboard/HydroCard.test.tsx frontend/src/pages
git commit -m "feat(ui): add the hydropower card to the dashboard"
```

---

### Task 10: Hydropower line in the day chart

**Files:**
- Modify: `frontend/src/components/dashboard/dayChartData.ts`
- Modify: `frontend/src/components/dashboard/DayChart.tsx`
- Modify: `frontend/src/hooks/useThemeColors.ts` (new colour `hydro`)
- Modify: `frontend/src/pages/HomePage.tsx`
- Test: `frontend/src/components/dashboard/DayChart.test.tsx`; create `frontend/src/components/dashboard/dayChartData.test.ts` if it does not exist

**Interfaces:**
- Consumes: `Hydro['day']['points']`.
- Produces: `DayRow.hydro: number | null`; `buildDayRows(generation: Generation, hydro?: { time: string; kw: number }[]): DayRow[]`; `DayChart({ generation, hydro }: { generation: Generation; hydro?: { time: string; kw: number }[] })`. Without `hydro` (or with an empty list) the chart looks exactly as before: no line, no legend entry, no table column.
- Colour: `--sg-mix-hydro` (already defined for light and dark in `frontend/src/styles/app.css` and used for hydropower in the city mix). Check `docs/DESIGN.md` for a rule about chart colours on the dark hero; if the contrast against `--sg-hero-chart` is below 3:1, say so in the report instead of inventing a colour.

- [ ] **Step 1: Write the failing data test**

Create or extend `frontend/src/components/dashboard/dayChartData.test.ts`:

```ts
import { describe, expect, it } from 'vitest';
import type { Generation } from '../../api/types';
import { buildDayRows } from './dayChartData';

const generation: Generation = {
  date: '2026-12-17',
  now: '2026-12-17T12:00:00+01:00',
  points: [
    { time: '2026-12-17T11:45:00+01:00', kw: 900, forecast: false },
    { time: '2026-12-17T12:00:00+01:00', kw: 1000, forecast: false },
    { time: '2026-12-17T12:15:00+01:00', kw: 950, forecast: true },
  ],
  previous: [{ time: '2026-12-16T12:00:00+01:00', kw: 700 }],
  totals: { kwh: 700, kwhSoFar: 475, previousKwh: 175, peakKw: 1000, peakTime: '2026-12-17T12:00:00+01:00' },
};

describe('buildDayRows with hydropower', () => {
  it('merges hydropower by clock time and adds rows the sun does not have', () => {
    const rows = buildDayRows(generation, [
      { time: '2026-12-17T03:00:00+01:00', kw: 2100 },
      { time: '2026-12-17T12:00:00+01:00', kw: 1840 },
    ]);

    expect(rows.map((row) => row.slot)).toEqual(['03:00', '11:45', '12:00', '12:15']);
    expect(rows[0]).toEqual({ slot: '03:00', today: null, forecast: null, yesterday: null, hydro: 2100 });
    expect(rows[2]).toMatchObject({ slot: '12:00', today: 1000, yesterday: 700, hydro: 1840 });
    expect(rows[3].hydro).toBeNull();
  });

  it('leaves hydro null everywhere without hydropower points', () => {
    expect(buildDayRows(generation).every((row) => row.hydro === null)).toBe(true);
    expect(buildDayRows(generation, []).every((row) => row.hydro === null)).toBe(true);
  });
});
```

If the `Generation` type has more required fields than this literal, take the `generation` fixture from `frontend/src/test/fixtures.ts` instead and adapt the expected slots to it.

- [ ] **Step 2: Run it to see it fail**

Run: `npx vitest run src/components/dashboard/dayChartData.test.ts`
Expected: FAIL (`hydro` missing on the rows; second argument not accepted by `tsc`).

- [ ] **Step 3: Extend `dayChartData.ts`**

Add `hydro: number | null;` to `DayRow` (comment: `/** Wasserkraft, geschätzt aus Abflusspegeln; nur Ist-Werte */`), change the row factory to `{ slot, today: null, forecast: null, yesterday: null, hydro: null }`, change the signature to

```ts
export function buildDayRows(generation: Generation, hydro: readonly { time: string; kw: number }[] = []): DayRow[] {
```

and add before the `return`:

```ts
  for (const point of hydro) {
    row(clockTime(point.time)).hydro = point.kw;
  }
```

Extend the doc comment by: `Wasserkraft wird über dieselbe Uhrzeit dazugelegt und bringt eigene Zeilen mit, wo die Sonne keine hat (nachts).`

- [ ] **Step 4: Add the colour to `useThemeColors.ts`**

Add `'hydro'` to the `ThemeColors` key union, `hydro: '--sg-mix-hydro',` to `VARIABLES` and `hydro: '#00b894',` to `FALLBACK` (the light value from `app.css`).

- [ ] **Step 5: Write the failing chart test**

Add to `frontend/src/components/dashboard/DayChart.test.tsx` (reuse its imports and its `generation` fixture):

```tsx
  it('adds hydropower to the legend, the label and the table when points are given', () => {
    render(<DayChart generation={generation} hydro={[{ time: '2026-12-17T12:00:00+01:00', kw: 1840 }]} />);

    expect(screen.getByText('Wasserkraft')).toBeInTheDocument();
    expect(screen.getByRole('img').getAttribute('aria-label')).toContain('Wasserkraft zuletzt');
    expect(screen.getByRole('columnheader', { name: 'Wasserkraft (kW)', hidden: true })).toBeInTheDocument();
  });

  it('shows no trace of hydropower without points', () => {
    render(<DayChart generation={generation} />);

    expect(screen.queryByText('Wasserkraft')).not.toBeInTheDocument();
    expect(screen.queryByRole('columnheader', { name: 'Wasserkraft (kW)', hidden: true })).not.toBeInTheDocument();
  });

  it('names hydropower in the tooltip', () => {
    render(
      <DayChartTooltip
        active
        label="03:00"
        payload={[{ dataKey: 'hydro', value: 2100 }]}
      />,
    );

    expect(screen.getByText(/Wasserkraft: /)).toBeInTheDocument();
  });
```

Import `DayChartTooltip` from `./DayChart` if the test file does not yet. Look at how `ChartTable` renders (visually hidden table or `<details>`); if `getByRole('columnheader', …)` does not find it, query the header text the way the existing tests of this file do.

- [ ] **Step 6: Extend `DayChart.tsx`**

Change the props and the data:

```tsx
export function DayChart({ generation, hydro = [] }: { generation: Generation; hydro?: readonly { time: string; kw: number }[] }) {
  const colors = useThemeColors();
  const rows = buildDayRows(generation, hydro);
  const withHydro = hydro.length > 0;
  const lastHydro = hydro[hydro.length - 1];
```

Append to `label` (before the closing of the template): add after the existing string

```tsx
    (lastHydro ? ` Wasserkraft zuletzt ${formatPower(lastHydro.kw)} (Schätzung aus Abflusspegeln).` : '');
```

Add to the legend, after „Gestern“:

```tsx
          {withHydro ? <LegendItem color={colors.hydro} label="Wasserkraft" /> : null}
```

Add after the `forecast` line (before the `ReferenceLine`):

```tsx
            {withHydro ? (
              <Line type="monotone" dataKey="hydro" stroke={colors.hydro} strokeWidth={2} dot={false} isAnimationActive={false} connectNulls />
            ) : null}
```

In `ChartTooltip` add `const hydro = value('hydro');` and, after the „Gestern“ line:

```tsx
      {hydro !== null ? <p className="tabular-nums">Wasserkraft: {formatPower(hydro)}</p> : null}
```

and change its early `return null` guard so that a payload with only `hydro` still renders (it already does: the guard checks the payload length only).

Change the table:

```tsx
      <ChartTable
        caption="Geschätzte Leistung zur vollen Stunde"
        head={['Uhrzeit', 'Heute (kW)', 'Prognose (kW)', 'Gestern (kW)', ...(withHydro ? ['Wasserkraft (kW)'] : [])]}
        rows={rows.filter((row) => row.slot.endsWith(':00')).map((row) => [
          row.slot,
          row.today === null ? '–' : formatNumber(row.today),
          row.forecast === null ? '–' : formatNumber(row.forecast),
          row.yesterday === null ? '–' : formatNumber(row.yesterday),
          ...(withHydro ? [row.hydro === null ? '–' : formatNumber(row.hydro)] : []),
        ])}
      />
```

The x-axis keeps `HOUR_TICKS`; hydropower rows at night widen the data range to the whole day, which is intended.

- [ ] **Step 7: Pass the points on the home page**

In `frontend/src/pages/HomePage.tsx` change the chart line to:

```tsx
              <DayChart generation={generation.data} hydro={hydro.status === 'ok' && hydro.data.calibrated ? hydro.data.day.points : undefined} />
```

Other callers of `DayChart` and `buildDayRows` (kiosk `CurveSlide`, widget) stay unchanged: without the argument nothing changes for them. Verify with `grep -rn "buildDayRows\|<DayChart" frontend/src`.

- [ ] **Step 8: Run typecheck and tests**

Run: `npx tsc --noEmit -p . && npx vitest run`
Expected: PASS.

- [ ] **Step 9: Look at it**

Render the home page once with hydropower and take a screenshot at 1280 px and at 320 px width in light and dark (`/usr/bin/chromium --headless --screenshot`, as in earlier phases; without a running backend use the Vitest fixtures in a small static harness under a `mktemp` directory, not in the project). Check: the hydropower line is distinguishable from the sun and from „Gestern“, the legend wraps without horizontal scrolling at 320 px, the y-axis still fits the PV peak. Report what was and was not looked at.

- [ ] **Step 10: Commit**

```bash
git add frontend/src/components/dashboard/dayChartData.ts frontend/src/components/dashboard/dayChartData.test.ts frontend/src/components/dashboard/DayChart.tsx frontend/src/components/dashboard/DayChart.test.tsx frontend/src/hooks/useThemeColors.ts frontend/src/pages/HomePage.tsx
git commit -m "feat(ui): draw hydropower in the day chart"
```

---

### Task 11: City mix sentence, `/methodik`, footer and `/status`

**Files:**
- Modify: `frontend/src/components/dashboard/CityMixCard.tsx`
- Modify: `frontend/src/pages/MethodologyPage.tsx`
- Modify: `frontend/src/components/layout/Footer.tsx`
- Modify: `frontend/src/pages/StatusPage.tsx`
- Test: `CityMixCard.test.tsx`, the tests of `MethodologyPage`, `Footer` and `StatusPage` (`ls frontend/src/pages/*.test.tsx frontend/src/components/layout/*.test.tsx`)

**Interfaces:**
- Consumes: `CityMix.hydroNowKw`, `Meta.assumptions.hydro` (`HydroAssumptions`), `SourceState.note`, fixtures from Task 9.

- [ ] **Step 1: Write the failing tests**

`CityMixCard.test.tsx` (use the file's existing way of mocking `/api/mix`):

```tsx
  it('names the live estimate for hydropower and stops saying there is none', async () => {
    mockMix({ ...cityMix, hydroNowKw: 1840 });
    render(<CityMixCard />);

    expect(await screen.findByText(/Die Wasserkraft liefert gerade rund/)).toBeInTheDocument();
    expect(screen.getByText(/Für Blockheizkraftwerke gibt es keine Live-Werte/)).toBeInTheDocument();
    expect(screen.queryByText(/Für Wasserkraft und Blockheizkraftwerke/)).not.toBeInTheDocument();
  });

  it('keeps the old note while hydropower has no live value', async () => {
    mockMix({ ...cityMix, hydroNowKw: null });
    render(<CityMixCard />);

    expect(await screen.findByText(/Für Wasserkraft und Blockheizkraftwerke gibt es keine Live-Werte/)).toBeInTheDocument();
    expect(screen.queryByText(/Die Wasserkraft liefert gerade/)).not.toBeInTheDocument();
  });
```

`mockMix` stands for whatever helper the file already uses to make `fetch` answer `/api/mix`; write the two tests in that style.

Methodology page test:

```tsx
  it('explains the hydropower estimate with its assumptions', async () => {
    renderPage(); // the file's existing render helper with the meta fixture

    expect(await screen.findByRole('heading', { name: 'Wasserkraft' })).toHaveAttribute('id', 'wasserkraft');
    const list = screen.getByTestId('hydro-assumptions');
    expect(within(list).getByText(/4\.132 Volllaststunden/)).toBeInTheDocument();
    expect(within(list).getByText(/Türkheim \(Wertach\): Ausbauabfluss 12 m³\/s/)).toBeInTheDocument();
    expect(screen.getByText(/2\.760 kW|MaStR .* weniger Anlagen/)).toBeInTheDocument();
    expect(screen.getByText(/durch Kraftwerksbetrieb beeinflusst/)).toBeInTheDocument();
  });
```

Footer test: `expect(screen.getByRole('link', { name: 'Hochwassernachrichtendienst Bayern' })).toHaveAttribute('href', 'https://www.hnd.bayern.de');`

Status page test: `expect(await screen.findByText('1 Wasserkraftanlage ist keinem Pegel zugeordnet und zählt nicht mit.')).toBeInTheDocument();`

- [ ] **Step 2: Run them to see them fail**

Run: `npx vitest run src/components/dashboard/CityMixCard.test.tsx src/pages src/components/layout`
Expected: FAIL on the new assertions.

- [ ] **Step 3: `CityMixCard.tsx`**

Destructure `hydroNowKw` next to `solarNowKw`. After the solar paragraph add:

```tsx
        {hydroNowKw !== null ? (
          <p className="mt-3">
            Die Wasserkraft liefert gerade rund <strong>{formatPower(hydroNowKw)}</strong> (geschätzt aus den Abflusspegeln an Wertach und
            Singold).
          </p>
        ) : null}
```

Replace the first sentence of the note paragraph:

```tsx
          {hydroNowKw === null
            ? 'Für Wasserkraft und Blockheizkraftwerke gibt es keine Live-Werte.'
            : 'Für Blockheizkraftwerke gibt es keine Live-Werte.'}{' '}
          Gezeigt ist die installierte Leistung, nicht die Erzeugung.
```

Update the component's doc comment: `Sonne und Wasserkraft haben einen Live-Wert (Wasserkraft: Schätzung aus Abflusspegeln).`

- [ ] **Step 4: `MethodologyPage.tsx`**

Read how the page gets `meta` (it uses `useApi<Meta>('/api/meta')`) and how other sections guard on `meta.status === 'ok'`. Insert a section before `<h2 id="strommix">`:

```tsx
      <h2 id="wasserkraft">Wasserkraft</h2>
      <p>
        Für die Wasserkraftanlagen im Stadtgebiet gibt es keine öffentlichen Messwerte. Wir schätzen ihre Leistung aus dem Abfluss der
        Flüsse: Je Anlage gilt Leistung = Nennleistung × min(1, Abfluss ÷ Ausbauabfluss). Führt der Fluss mindestens den
        Ausbauabfluss, läuft die Anlage mit voller Leistung, darunter entsprechend weniger. Den Abfluss messen die Pegel Türkheim
        (Wertach) und Langerringen (Singold) des Bayerischen Landesamts für Umwelt alle 15 Minuten; wir rufen sie einmal je Stunde ab.
      </p>
      {meta.status === 'ok' ? (
        <ul data-testid="hydro-assumptions">
          <li>
            Kalibrierung: Der Ausbauabfluss je Pegel ist so gewählt, dass im Mittel der letzten{' '}
            {formatNumber(meta.data.assumptions.hydro.calibrationYears)} vollen Jahre {formatNumber(meta.data.assumptions.hydro.fullLoadHours)}{' '}
            Volllaststunden herauskommen. Quelle: {meta.data.assumptions.hydro.source}.
          </li>
          {meta.data.assumptions.hydro.gauges.map((gauge) => (
            <li key={gauge.key}>
              {gauge.name} ({gauge.river}):{' '}
              {gauge.designFlowM3s === null ? 'noch nicht kalibriert' : `Ausbauabfluss ${formatNumber(gauge.designFlowM3s, 2)} m³/s`}
            </li>
          ))}
          <li>
            Pegelwerte, die älter als {formatNumber(meta.data.assumptions.hydro.maxAgeMinutes)} Minuten sind, gelten nicht mehr als „jetzt“.
            Fehlt ein Pegel, zeigen wir keine Zahl statt einer zu kleinen Summe.
          </li>
        </ul>
      ) : null}
      <p>
        Das Marktstammdatenregister führt für Schwabmünchen weniger Anlagen und weniger Leistung (6 Anlagen, 2.760 kW) als der
        Energienutzungsplan (8 Anlagen, 5.170 kW, 21.361 MWh im Jahr). Wir rechnen mit den Anlagen aus dem Register und übernehmen aus
        dem Energienutzungsplan nur das Verhältnis von Erzeugung zu Leistung.
      </p>
      <p>
        Grenzen: Der Pegel Türkheim liegt rund 20 Kilometer flussaufwärts und ist durch Kraftwerksbetrieb beeinflusst. Kalibriert
        wird mit Tagesmitteln, gerechnet mit 15-Minuten-Werten; bei schwankendem Abfluss weicht die Jahressumme deshalb leicht ab.
        Restwasser, Revisionen und Hochwasserabschaltungen bildet das Modell nicht einzeln ab. Wir zeigen nur die Summe aller
        Anlagen. Die Wasserkraft zählt bisher nicht in die Eigenversorgungsquote.
      </p>
```

`formatNumber(12, 2)` may print `12,00`; if so, use `formatNumber(gauge.designFlowM3s, 1)` or the helper the page uses elsewhere for one-decimal values, and adjust the test's expected text to the real output. The numbers "6 Anlagen, 2.760 kW" are the state of the MaStR export of 17.12.2026; if `meta` or `/api/hydro` offers them live on this page, prefer the live values.

Also extend the „Strommix der Stadt“ paragraph if it says that only the sun has a live value: add „und, geschätzt aus Abflusspegeln, die Wasserkraft“.

- [ ] **Step 5: `Footer.tsx`**

Read the block around the Open-Meteo and Energy-Charts links and add, in the same markup, a source:

```tsx
              <a href="https://www.hnd.bayern.de" rel="noreferrer">
                Hochwassernachrichtendienst Bayern
              </a>
```

with the surrounding text „Pegeldaten: Bayerisches Landesamt für Umwelt (…), CC BY 4.0“ in the wording pattern of the neighbouring entries. If the footer is built from `meta.sources`, the new `hnd` source appears by itself; then only the test is needed.

- [ ] **Step 6: `StatusPage.tsx`**

After `<p className="text-sm">{statusLine(source)}</p>` add:

```tsx
                {source.note ? <p className="text-sm">{source.note}</p> : null}
```

- [ ] **Step 7: Run typecheck, tests and coverage**

Run: `npx tsc --noEmit -p . && npx vitest run --coverage`
Expected: PASS, coverage at 80 % or more.

- [ ] **Step 8: Commit**

```bash
git add frontend/src
git commit -m "feat(ui): explain the hydropower estimate and name its source"
```

---

### Task 12: Docs, full checks, hand-over

**Files:**
- Modify: `docs/PLAN.md` (Phase 9)
- Modify: `docs/DECISIONS.md`
- Modify: `docs/superpowers/specs/2026-12-20-hydro-live-design.md` (status line; note `calibrated`)

- [ ] **Step 1: `docs/PLAN.md`**

Tick „Wasserkraft live“ in Phase 9 and append to the line: `(umgesetzt am <Datum>, Entwurf: docs/superpowers/specs/2026-12-20-hydro-live-design.md; als eigene Größe neben der Sonne, noch nicht in der Eigenversorgungsquote)`. Replace the sub-items that no longer hold (calibration against 21.361 MWh/a, residual-water deduction, share in the self-sufficiency rate) by what was built. Add below it:

```markdown
- [ ] Schritte des Betreibers zu „Wasserkraft live“:
  - GKD-Tageswerte beider Pegel (Gesamtzeitraum, Tageswerte) nach `var/hydro/` laden, `app:hydro:calibrate tuerkheim <datei>` und `app:hydro:calibrate langerringen <datei>` ausführen, `design_flow` in `config/packages/singoldstrom.yaml` eintragen und committen. Vorher zeigt die Seite keine Wasserkraft
  - Nutzungsbedingungen des HND gegenlesen (Lizenz der Messwerte, Regeln für automatische Abrufe); bei Abweichung `app.hydro.license` und den Footer anpassen
  - Nach dem Deploy auf `/status` prüfen, dass „Abfluss (HND Bayern)“ grün ist
  - Nach der Zeitumstellung Ende März die Zeitstempel der HND-Tabelle gegen die Uhr prüfen (MESZ oder MEZ)
  - Nach jedem neuen MaStR-Export: Meldet `/status` eine nicht zugeordnete Wasserkraftanlage, sie in `app.hydro.units` einem Pegel zuordnen
- [ ] Wasserkraft in Eigenversorgungsquote, Rekorde, Rückblick, Gedankenspiel, CO₂, „Beste Zeit“, Widget, Kiosk und `/api/now` aufnehmen (eigene Runde, sobald die Schätzung ein paar Wochen gelaufen ist)
```

If the operator already did a step while this plan ran, tick it with the date.

- [ ] **Step 2: `docs/DECISIONS.md`**

Add a section in the file's existing form with the four operator decisions of 20.12.2026 from the spec (calibration by 4.132 full-load hours instead of the full 21.361 MWh/a and why; assignment of units to gauges by hand; HND table hourly; hydropower as its own figure), plus: no separate residual-water term, a missing gauge gives no number, `DataHealth` ignores HND outages.

- [ ] **Step 3: Spec status**

Set the status line of the spec to `Status: vom Betreiber freigegeben und umgesetzt am <Datum>.` and add under „API“ one sentence: `Zusätzlich zum Beispiel liefert die Antwort calibrated (bool), damit die Kachel „nicht kalibriert“ von „Daten zu alt“ unterscheiden kann.`

- [ ] **Step 4: Run everything**

With Docker: `make check`. In the sandbox: both blocks from "Checks in the sandbox", backend with coverage if `pcov` or `xdebug` is available (`php -m | grep -i -E 'pcov|xdebug'`), frontend with `--coverage`.
Expected: all green, coverage ≥ 80 % on both sides. Write down exactly which checks did not run (`doctrine:schema:validate` against MariaDB, Vite build, commitlint, Mago if absent).

- [ ] **Step 5: Check the commit messages by hand**

Run: `git log --oneline main..HEAD` (or the range since `caf0127`)
Expected: every line is `<type>(<scope>): <lowercase imperative description>` without a full stop, scopes only from the allowed list, no `Co-Authored-By`.

- [ ] **Step 6: Commit**

```bash
git add docs/PLAN.md docs/DECISIONS.md docs/superpowers/specs/2026-12-20-hydro-live-design.md
git commit -m "docs: record the live hydropower estimate and the operator steps"
```

- [ ] **Step 7: Report**

Name: what was built; the design flows and full-load hours per year from Task 7 Step 9 (or that the GKD files were missing); every deviation from this plan (parser adapted to the real GKD format, another migration number, changed copy); the checks that did not run; the open operator steps from Step 1. Nothing is pushed or deployed by the agent.
