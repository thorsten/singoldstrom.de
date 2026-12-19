# Stromampel Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Show the official Energy-Charts traffic light (Stromampel) for today in „Beste Zeit für Strom“: status line, quarter-hour band and a table column.

**Architecture:** The existing `GridSignalUpdater` fetches `/signal?country=de&postal_code=86830` together with prices and shares and stores the raw value in a new `grid_signal.traffic_light` column. `BestTimesProvider` adds a per-quarter list and a worst-per-hour value to `/api/best-times` (today only). `BestTimesCard` renders the status line, a band and a table column.

**Tech Stack:** Symfony 8 / PHP 8.5 / Doctrine (MariaDB, SQLite in tests), PHPUnit 13, React 19 + TypeScript strict + Tailwind 4, Vitest.

**Spec:** `docs/superpowers/specs/2026-12-19-traffic-light-design.md`

## Global Constraints

- UI and docs in German, code, identifiers and commits in English.
- Commits: Conventional Commits `<type>(<scope>): <description>`, imperative, lower case, no period; scopes from CLAUDE.md (`api`, `estimation`, `frontend`, `ui`, …). No `Co-Authored-By`.
- Coverage ≥ 80 % backend and frontend.
- Before each commit: `mago lint`, `mago format`, `mago analyze` (PHP), `tsc --noEmit` (frontend), no `any`.
- External HTTP calls in tests always mocked.
- Light values in the API: exactly `green | yellow | red | congestion`. Signal mapping: `2 → green`, `1 → yellow`, `0 → red`, `-1 → congestion`, anything else dropped.
- Worst-of ranking: `congestion < red < yellow < green`.
- Tomorrow never carries traffic lights (`trafficLight: []`, hours `trafficLight: null`).
- Config: `app.best_times.postal_code: '86830'`.
- Colour tokens: `signal-green` `#5E8A1A`/`#ABC950`, `signal-yellow` `#B07D00`/`#F2C14E`, `signal-red` `#C93A32`/`#F0716A` (light/dark).
- Status texts: „Stromampel jetzt: Grün – viel Ökostrom im Netz“, „… Gelb – durchschnittlich“, „… Rot – wenig Ökostrom, Verbrauch möglichst verschieben“, „… Rot – Netzengpass in der Region“. Table words: „grün“, „gelb“, „rot“, „Netzengpass“, „–“.

### Commands in this sandbox (no Docker)

- PHP tests: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit --filter <Name>`
- PHP checks: `vendor/bin/mago lint && vendor/bin/mago format && vendor/bin/mago analyze`
- Frontend (from `frontend/`): `NODE_PATH=/tmp/nb/node_modules npx vitest run <file>` and `/tmp/nb/node_modules/@typescript/typescript-linux-arm64/lib/tsc --noEmit -p tsconfig.json`
- Never create `.env*.local` files in the project.

## Review Focus

1. `/signal` fails while prices succeed → prices and shares still stored, message `grid signals updated, traffic light failed: …` (Task 3 test).
2. Fixture mocks route by URL: `/signal` must be matched before the share fallback, otherwise every functional test silently reports a traffic light failure (Task 3 changes `EstimationTestCase`).
3. Gaps in the day (quarters missing) → band hatched at the right slot, hour value from the remaining quarters, `null` without any (Task 4 and 5 tests).
4. DST days: band slots are derived from `day.hours` (4 per hour), never assumed 96 (Task 5 builds slots from hours).
5. Pending tomorrow keeps its exact shape plus `trafficLight: []` (Task 4 updates the existing assertion).

---

### Task 1: `TrafficLight` enum

**Files:**
- Create: `src/Enum/TrafficLight.php`
- Test: `tests/Unit/Grid/TrafficLightTest.php`

**Interfaces:**
- Produces: `App\Enum\TrafficLight` (string-backed: `Congestion='congestion'`, `Red='red'`, `Yellow='yellow'`, `Green='green'`), `TrafficLight::fromSignal(int $signal): ?TrafficLight`, `TrafficLight::worst(list<TrafficLight> $lights): ?TrafficLight`.

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grid;

use App\Enum\TrafficLight;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TrafficLightTest extends TestCase
{
    /**
     * @return iterable<string, array{int, ?TrafficLight}>
     */
    public static function signals(): iterable
    {
        yield 'green' => [2, TrafficLight::Green];
        yield 'yellow' => [1, TrafficLight::Yellow];
        yield 'red' => [0, TrafficLight::Red];
        yield 'congestion' => [-1, TrafficLight::Congestion];
        yield 'unknown high' => [3, null];
        yield 'unknown low' => [-2, null];
    }

    #[DataProvider('signals')]
    public function testMapsTheApiSignal(int $signal, ?TrafficLight $expected): void
    {
        static::assertSame($expected, TrafficLight::fromSignal($signal));
    }

    public function testWorstPicksCongestionOverRedOverYellowOverGreen(): void
    {
        static::assertSame(TrafficLight::Yellow, TrafficLight::worst([TrafficLight::Green, TrafficLight::Yellow]));
        static::assertSame(
            TrafficLight::Congestion,
            TrafficLight::worst([TrafficLight::Red, TrafficLight::Congestion, TrafficLight::Green]),
        );
        static::assertSame(TrafficLight::Red, TrafficLight::worst([TrafficLight::Red, TrafficLight::Yellow]));
    }

    public function testWorstOfNothingIsNull(): void
    {
        static::assertNull(TrafficLight::worst([]));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit --filter TrafficLightTest`
Expected: FAIL, class `App\Enum\TrafficLight` not found.

- [ ] **Step 3: Write minimal implementation**

```php
<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Stromampel of Energy-Charts (Fraunhofer ISE) for one quarter hour. Congestion is a regional grid bottleneck and only
 * appears when the signal is requested with a postal code.
 */
enum TrafficLight: string
{
    case Congestion = 'congestion';
    case Red = 'red';
    case Yellow = 'yellow';
    case Green = 'green';

    public static function fromSignal(int $signal): ?self
    {
        return match ($signal) {
            -1 => self::Congestion,
            0 => self::Red,
            1 => self::Yellow,
            2 => self::Green,
            default => null,
        };
    }

    /**
     * @param list<self> $lights
     */
    public static function worst(array $lights): ?self
    {
        $worst = null;
        foreach ($lights as $light) {
            if (null === $worst || $light->rank() < $worst->rank()) {
                $worst = $light;
            }
        }

        return $worst;
    }

    /** Lower is worse */
    private function rank(): int
    {
        return match ($this) {
            self::Congestion => 0,
            self::Red => 1,
            self::Yellow => 2,
            self::Green => 3,
        };
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit --filter TrafficLightTest`
Expected: PASS (9 tests).

- [ ] **Step 5: Checks and commit**

```bash
vendor/bin/mago lint && vendor/bin/mago format && vendor/bin/mago analyze
git add src/Enum/TrafficLight.php tests/Unit/Grid/TrafficLightTest.php
git commit -m "feat(estimation): add the traffic light values of energy-charts"
```

---

### Task 2: `EnergyChartsClient::trafficLights()`

**Files:**
- Modify: `src/Grid/EnergyChartsClient.php`
- Test: `tests/Unit/Grid/EnergyChartsClientTest.php`
- Fixture (exists): `tests/Fixtures/energy-charts/signal.json` (real response of 19.12.2026, 96 quarters, all `2`)

**Interfaces:**
- Consumes: `TrafficLight::fromSignal()` (Task 1).
- Produces: `EnergyChartsClient::SIGNAL_PATH = '/signal'`, `EnergyChartsClient::SIGNAL_KEY = 'signal'`, `EnergyChartsClient::trafficLights(string $postalCode): array<int, int>` (unix seconds => raw value −1…2).

- [ ] **Step 1: Write the failing tests** (append to `EnergyChartsClientTest`)

```php
    public function testParsesTheRealTrafficLightResponse(): void
    {
        $urls = [];
        $client = new MockHttpClient(static function (string $_method, string $url) use (&$urls): MockResponse {
            $urls[] = $url;

            return new MockResponse((string) file_get_contents(self::FIXTURES . 'signal.json'));
        });

        $lights = new EnergyChartsClient($client)->trafficLights('86830');

        static::assertCount(96, $lights);
        static::assertSame([2], array_values(array_unique($lights)));
        static::assertStringContainsString('/signal?', $urls[0]);
        static::assertStringContainsString('country=de', $urls[0]);
        static::assertStringContainsString('postal_code=86830', $urls[0]);
    }

    public function testDropsUnknownTrafficLightValues(): void
    {
        $client = new MockHttpClient(new JsonMockResponse([
            EnergyChartsClient::TIME_KEY => [1_766_052_000, 1_766_052_900, 1_766_053_800, 1_766_054_700],
            EnergyChartsClient::SIGNAL_KEY => [-1, 3, 1.5, 0],
        ]));

        static::assertSame(
            [1_766_052_000 => -1, 1_766_054_700 => 0],
            new EnergyChartsClient($client)->trafficLights('86830'),
        );
    }

    public function testTrafficLightNeedsTheSignalField(): void
    {
        $client = new MockHttpClient(new JsonMockResponse([EnergyChartsClient::TIME_KEY => [1_766_052_000]]));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Energy-Charts response has no unix_seconds/signal');

        new EnergyChartsClient($client)->trafficLights('86830');
    }
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit --filter EnergyChartsClientTest`
Expected: FAIL, undefined constant `SIGNAL_KEY` / method `trafficLights`.

- [ ] **Step 3: Implement** (in `EnergyChartsClient`: add constants next to the others, the method after `renewableShares()`, and `use App\Enum\TrafficLight;`)

```php
    public const string SIGNAL_PATH = '/signal';
    public const string SIGNAL_KEY = 'signal';
```

```php
    /**
     * Stromampel for the current day only; the response has no licence field (CC BY 4.0 per Energy-Charts docs).
     *
     * @return array<int, int> unix timestamp => -1 (regional congestion), 0 red, 1 yellow, 2 green
     */
    public function trafficLights(string $postalCode): array
    {
        $data = $this->get(self::SIGNAL_PATH, ['country' => 'de', 'postal_code' => $postalCode]);

        $lights = [];
        foreach (self::series($data, self::SIGNAL_KEY) as $time => $value) {
            $signal = (int) $value;
            if ((float) $signal === $value && null !== TrafficLight::fromSignal($signal)) {
                $lights[$time] = $signal;
            }
        }

        return $lights;
    }
```

Also extend the class docblock: `Energy-Charts API (Fraunhofer ISE): day-ahead price DE-LU, the forecast renewable share of the load and the Stromampel.`

- [ ] **Step 4: Run tests to verify they pass**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit --filter EnergyChartsClientTest`
Expected: PASS.

- [ ] **Step 5: Checks and commit**

```bash
vendor/bin/mago lint && vendor/bin/mago format && vendor/bin/mago analyze
git add src/Grid/EnergyChartsClient.php tests/Unit/Grid/EnergyChartsClientTest.php
git commit -m "feat(estimation): fetch the energy-charts traffic light"
```

---

### Task 3: Store the traffic light (entity, migration, config, updater)

**Files:**
- Modify: `src/Entity/GridSignal.php`
- Create: `src/Migrations/Version20261219200000.php`
- Modify: `config/packages/singoldstrom.yaml` (after `app.best_times.retention_days`)
- Modify: `src/Grid/GridSignalUpdater.php`
- Modify: `tests/Functional/EstimationTestCase.php` (`energyChartsResponses()`)
- Test: `tests/Functional/Grid/GridSignalUpdaterTest.php`

**Interfaces:**
- Consumes: `EnergyChartsClient::trafficLights(string): array<int, int>`, `EnergyChartsClient::SIGNAL_PATH`, `SIGNAL_KEY` (Task 2).
- Produces: `GridSignal::$trafficLight` (`?int`, column `traffic_light SMALLINT NULL`), `GridSignal::recordTrafficLight(int $light, DateTimeImmutable $at): void`; updater message `grid signals updated, traffic light failed: <message>`; synthetic test data (UTC, local days 17./18.12.): signal `2` from 10–14 UTC, `0` from 16–18 UTC except `-1` at exactly 17:00 UTC, `1` otherwise.

- [ ] **Step 1: Give the test mock a traffic light** — in `tests/Functional/EstimationTestCase.php` replace `energyChartsResponses()` by a per-URL helper plus the client:

```php
    /**
     * Synthetic Energy-Charts data in 15-minute steps for the local days 17. and 18.12.2026: price 120 €/MWh at night and
     * 60 €/MWh from 10 to 14 UTC, renewable share 40 % and 80 % from 10 to 14 UTC. Traffic light green from 10 to
     * 14 UTC, red from 16 to 18 UTC with a regional congestion at exactly 17:00 UTC, yellow otherwise.
     */
    protected static function energyChartsResponse(string $url): JsonMockResponse
    {
        $times = [];
        $prices = [];
        $shares = [];
        $lights = [];
        // Local days 17. and 18.12. (Europe/Berlin), so that 19.12. has no price
        $start = new DateTimeImmutable('2026-12-16 23:00 UTC')->getTimestamp();
        for ($timestamp = $start; $timestamp < ($start + (2 * 86_400)); $timestamp += 900) {
            $hour = (int) gmdate('G', $timestamp);
            $good = $hour >= 10 && $hour < 14;
            $times[] = $timestamp;
            $prices[] = $good ? 60.0 : 120.0;
            $shares[] = $good ? 80.0 : 40.0;
            $lights[] = match (true) {
                $good => 2,
                17 === $hour && '00' === gmdate('i', $timestamp) => -1,
                $hour >= 16 && $hour < 18 => 0,
                default => 1,
            };
        }

        return match (true) {
            str_contains($url, EnergyChartsClient::PRICE_PATH) => new JsonMockResponse([
                EnergyChartsClient::LICENSE_KEY => 'CC BY 4.0 from Bundesnetzagentur | SMARD.de',
                EnergyChartsClient::TIME_KEY => $times,
                EnergyChartsClient::PRICE_KEY => $prices,
            ]),
            str_contains($url, EnergyChartsClient::SIGNAL_PATH) => new JsonMockResponse([
                EnergyChartsClient::TIME_KEY => $times,
                EnergyChartsClient::SIGNAL_KEY => $lights,
            ]),
            default => new JsonMockResponse([
                EnergyChartsClient::TIME_KEY => $times,
                EnergyChartsClient::SHARE_KEY => $shares,
            ]),
        };
    }

    protected static function energyChartsResponses(): MockHttpClient
    {
        return new MockHttpClient(static fn(string $_method, string $url): JsonMockResponse => self::energyChartsResponse(
            $url,
        ));
    }
```

- [ ] **Step 2: Write the failing tests** in `GridSignalUpdaterTest`

Extend `testFirstRunFetchesAndStores` after the `renewableShare` assertion:

```php
        static::assertSame(2, $signal->trafficLight);
```

Add to `testRequestsPricesWithAMarginAroundTodayAndTomorrow`'s JSON response the key `EnergyChartsClient::SIGNAL_KEY => [2],` so that call does not log a failure, and add these tests:

```php
    public function testRequestsTheTrafficLightForThePostalCode(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $urls = [];
        self::mockEnergyCharts(new MockHttpClient(static function (string $_method, string $url) use (
            &$urls,
        ): JsonMockResponse {
            $urls[] = $url;

            return self::energyChartsResponse($url);
        }));

        static::assertSame('grid signals updated', self::updater()->updateIfDue());

        $signalUrls = array_values(array_filter(
            $urls,
            static fn(string $url): bool => str_contains($url, EnergyChartsClient::SIGNAL_PATH),
        ));
        static::assertCount(1, $signalUrls);
        static::assertStringContainsString('postal_code=86830', $signalUrls[0]);
        static::assertStringContainsString('country=de', $signalUrls[0]);
    }

    public function testTrafficLightFailureKeepsPricesAndShares(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::mockEnergyCharts(new MockHttpClient(static fn(string $_method, string $url): MockResponse => (
            str_contains($url, EnergyChartsClient::SIGNAL_PATH)
                ? new MockResponse('', ['http_code' => 503])
                : self::energyChartsResponse($url)
        )));

        static::assertSame(
            'grid signals updated, traffic light failed: Energy-Charts HTTP 503 on /signal',
            self::updater()->updateIfDue(),
        );

        $signal = self::repository()->findOneBy(['timestamp' => new DateTimeImmutable('2026-12-17 11:00 UTC')]);
        static::assertInstanceOf(GridSignal::class, $signal);
        static::assertSame(60.0, $signal->priceEurMwh);
        static::assertSame(80.0, $signal->renewableShare);
        static::assertNull($signal->trafficLight);
    }
```

- [ ] **Step 3: Run tests to verify they fail**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit --filter GridSignalUpdaterTest`
Expected: FAIL (`trafficLight` property missing / no `/signal` request).

- [ ] **Step 4: Entity** — in `GridSignal` after `$renewableShare`:

```php
    /** Stromampel: -1 regional congestion, 0 red, 1 yellow, 2 green (see App\Enum\TrafficLight) */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public private(set) ?int $trafficLight = null;
```

and after `recordRenewableShare()`:

```php
    public function recordTrafficLight(int $light, DateTimeImmutable $at): void
    {
        $this->trafficLight = $light;
        $this->fetchedAt = $at;
    }
```

Update the class docblock: `Grid signals of one 15-minute step (UTC) from Energy-Charts: day-ahead price, renewable share of the load and the Stromampel.`

- [ ] **Step 5: Migration** `src/Migrations/Version20261219200000.php`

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
        return 'Stromampel per quarter hour in grid_signal';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');

        $this->addSql('ALTER TABLE grid_signal ADD traffic_light SMALLINT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE grid_signal DROP traffic_light');
    }
}
```

- [ ] **Step 6: Config** — in `config/packages/singoldstrom.yaml` after `app.best_times.retention_days: 7`:

```yaml
    # Postleitzahl für die Stromampel von Energy-Charts (meldet zusätzlich regionale Netzengpässe)
    app.best_times.postal_code: '86830'
```

- [ ] **Step 7: Updater** — in `GridSignalUpdater`:

Constructor, after `$retentionDays`:

```php
        #[Autowire('%app.best_times.postal_code%')]
        private string $postalCode,
```

Class docblock: replace `Two requests per fetch.` with `Three requests per fetch; the traffic light may fail on its own without losing prices and shares.`

`updateIfDue()`:

```php
        try {
            $trafficLightError = $this->update();
        } catch (HttpClientException|RuntimeException $exception) {
            return 'grid signals failed: ' . $exception->getMessage();
        }

        return null === $trafficLightError
            ? 'grid signals updated'
            : 'grid signals updated, traffic light failed: ' . $trafficLightError;
```

`update()` becomes `private function update(): ?string` with docblock `@return string|null error of the traffic light request, null on success`. After `$shares = ...`:

```php
        // The traffic light is extra information: its failure must not cost the prices and shares
        $lights = [];
        $trafficLightError = null;
        try {
            $lights = $this->client->trafficLights($this->postalCode);
        } catch (HttpClientException|RuntimeException $exception) {
            $trafficLightError = $exception->getMessage();
        }
        $timestamps = array_keys($prices + $shares + $lights);
```

(replacing the old `$timestamps = array_keys($prices + $shares);`). In the loop after the share block:

```php
            $light = $lights[$timestamp] ?? null;
            if (null !== $light) {
                $signal->recordTrafficLight($light, $now);
            }
```

and at the end `return $trafficLightError;`.

- [ ] **Step 8: Run tests to verify they pass**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit --filter 'GridSignal|IrradianceUpdater|Cron|BestTimes|Market'`
Expected: PASS. If any test compares a cron message, it must still contain `grid signals updated` without a failure suffix.

- [ ] **Step 9: Checks and commit**

```bash
vendor/bin/mago lint && vendor/bin/mago format && vendor/bin/mago analyze
git add src/Entity/GridSignal.php src/Migrations/Version20261219200000.php config/packages/singoldstrom.yaml src/Grid/GridSignalUpdater.php tests/Functional/EstimationTestCase.php tests/Functional/Grid/GridSignalUpdaterTest.php
git commit -m "feat(estimation): store the traffic light with the grid signals"
```

---

### Task 4: Traffic light in `GET /api/best-times`

**Files:**
- Modify: `src/Grid/BestTimesProvider.php`
- Test: `tests/Functional/Api/BestTimesApiTest.php`

**Interfaces:**
- Consumes: `GridSignal::$trafficLight` (Task 3), `TrafficLight::fromSignal()`, `TrafficLight::worst()` (Task 1); synthetic data from Task 3 Step 1.
- Produces: per day `trafficLight: list<{start: string (ATOM, local), light: 'green'|'yellow'|'red'|'congestion'}>`, per hour `trafficLight: ?string` (worst of its quarters). Tomorrow: `[]` and `null`.

- [ ] **Step 1: Write the failing test** — in `BestTimesApiTest` widen the array shape in `fetch()` (both the `@return` and the inline `@var`) to `days: list<array{date: string, pending: bool, withoutGridForecast: bool, window: ?array{from: string, to: string, start: string, end: string}, trafficLight: list<array{start: string, light: string}>, hours: list<array<string, mixed>>}>`; in `testTodayHasAWindowAndTomorrowIsPendingWithoutPrices` add `'trafficLight' => [],` to the expected pending array right after `'window' => null,`; then add:

```php
    public function testTodayCarriesTheTrafficLightAndTomorrowNone(): void
    {
        static::mockTime('2026-12-17 08:00:00 UTC'); // 09:00 local
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo();
        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');

        [$today, $tomorrow] = self::fetch($client)['days'];

        static::assertCount(96, $today['trafficLight']);
        static::assertSame(['start' => '2026-12-17T00:00:00+01:00', 'light' => 'yellow'], $today['trafficLight'][0]);
        // Synthetic data in UTC, local time is UTC+1
        static::assertSame('green', $today['hours'][11]['trafficLight']);
        static::assertSame('red', $today['hours'][17]['trafficLight']);
        static::assertSame('congestion', $today['hours'][18]['trafficLight']);
        static::assertSame('yellow', $today['hours'][0]['trafficLight']);

        // 18.12. has prices and traffic lights in the database, but the light exists only for the current day
        static::assertFalse($tomorrow['pending']);
        static::assertSame([], $tomorrow['trafficLight']);
        static::assertNull($tomorrow['hours'][11]['trafficLight']);
    }

    public function testHourWithoutQuartersHasNoTrafficLight(): void
    {
        static::mockTime('2026-12-17 08:00:00 UTC');
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo();
        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');

        // Drop 03:00–04:00 local (02:00–03:00 UTC) and one quarter of 05:00 local
        self::em()
            ->createQuery('UPDATE ' . GridSignal::class . ' s SET s.trafficLight = NULL WHERE (s.timestamp >= :from AND s.timestamp < :to) OR s.timestamp = :quarter')
            ->setParameter('from', new DateTimeImmutable('2026-12-17 02:00:00'))
            ->setParameter('to', new DateTimeImmutable('2026-12-17 03:00:00'))
            ->setParameter('quarter', new DateTimeImmutable('2026-12-17 04:15:00'))
            ->execute();

        [$today] = self::fetch($client)['days'];

        static::assertCount(91, $today['trafficLight']);
        static::assertNull($today['hours'][3]['trafficLight']);
        static::assertSame('yellow', $today['hours'][5]['trafficLight']);
    }
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit --filter BestTimesApiTest`
Expected: FAIL (missing key `trafficLight`).

- [ ] **Step 3: Implement** in `BestTimesProvider` (add `use App\Enum\TrafficLight;`):

In `bestTimes()` replace `[$from] = $this->time->dayRange($today);` by `[$from, $todayEnd] = $this->time->dayRange($today);`, add `$lights = [];` next to `$prices`/`$shares`, and inside the signal loop:

```php
            $light = null === $signal->trafficLight ? null : TrafficLight::fromSignal($signal->trafficLight);
            // Energy-Charts has the traffic light only for the current day
            if (null !== $light && $signal->timestamp < $todayEnd) {
                $lights[$signal->timestamp->getTimestamp()] = $light;
            }
```

Pass the lights into `day()`:

```php
                $this->day($today, $todayHours, $lights, $pvPeak, $this->time->now(), false),
                $this->day($tomorrow, $tomorrowHours, [], $pvPeak, null, true),
```

`day()` gets the new parameter `array $lights` after `$hours` with docblock `@param array<int, TrafficLight> $lights unix timestamp => light, today only`. In the pending branch add `'trafficLight' => [],` after `'window' => null,`. In the regular branch add after `'window' => …,`:

```php
            'trafficLight' => array_map(fn(int $timestamp): array => [
                'start' => $this->time->format(new DateTimeImmutable('@' . $timestamp)),
                'light' => $lights[$timestamp]->value,
            ], array_keys($lights)),
```

and in the hour mapping after `'pvKw' => …,`:

```php
                'trafficLight' => self::hourLight($lights, $hour['start'])?->value,
```

New private method:

```php
    /**
     * Worst light of the quarters in this hour, so that no hour looks better than it is.
     *
     * @param array<int, TrafficLight> $lights
     */
    private static function hourLight(array $lights, DateTimeImmutable $start): ?TrafficLight
    {
        $from = $start->getTimestamp();

        return TrafficLight::worst(array_values(array_filter(
            $lights,
            static fn(int $timestamp): bool => $timestamp >= $from && $timestamp < ($from + 3600),
            ARRAY_FILTER_USE_KEY,
        )));
    }
```

Note: the signals come ordered by time from `findBetween`, so `array_keys($lights)` is chronological.

- [ ] **Step 4: Run tests to verify they pass**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit --filter BestTimes`
Expected: PASS.

- [ ] **Step 5: Full backend suite, checks and commit**

```bash
DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit
vendor/bin/mago lint && vendor/bin/mago format && vendor/bin/mago analyze
git add src/Grid/BestTimesProvider.php tests/Functional/Api/BestTimesApiTest.php
git commit -m "feat(api): add today's traffic light to the best times"
```

---

### Task 5: Traffic light in `BestTimesCard`

**Files:**
- Modify: `frontend/src/api/types.ts`
- Modify: `frontend/src/test/fixtures.ts`
- Modify: `frontend/src/styles/app.css`
- Modify: `frontend/src/components/dashboard/BestTimesCard.tsx`
- Test: `frontend/src/components/dashboard/BestTimesCard.test.tsx`

**Interfaces:**
- Consumes: API shape from Task 4.
- Produces: types `TrafficLightValue`, `TrafficLightQuarter`; `BestTimeHour.trafficLight`, `BestTimeDay.trafficLight`; exported `currentLight(quarters: TrafficLightQuarter[], now: Date): TrafficLightValue | null`; Tailwind colours `bg-signal-green|yellow|red`; test ids `traffic-light-status`, `traffic-light-strip`.

- [ ] **Step 1: Types** — in `frontend/src/api/types.ts` before `BestTimeHour`:

```ts
/** Stromampel von Energy-Charts; congestion = Netzengpass in der Region */
export type TrafficLightValue = 'green' | 'yellow' | 'red' | 'congestion';

export interface TrafficLightQuarter {
  start: string;
  light: TrafficLightValue;
}
```

`BestTimeHour` gets `/** schlechtester Wert der Viertelstunden, null ohne Daten (und immer für morgen) */ trafficLight: TrafficLightValue | null;` and `BestTimeDay` gets `/** Viertelstunden der Stromampel, nur für heute */ trafficLight: TrafficLightQuarter[];` after `window`.

- [ ] **Step 2: Fixtures** — in `frontend/src/test/fixtures.ts` import `TrafficLightQuarter, TrafficLightValue` and replace `bestTimeHours` and the `bestTimes.days` entries:

```ts
const pad = (value: number): string => String(value).padStart(2, '0');

/** Ampel der Fixture: 11–14 Uhr grün, 17 Uhr rot, 18:00 Netzengpass (Rest der Stunde rot), sonst gelb */
const fixtureLight = (hour: number): TrafficLightValue =>
  hour >= 11 && hour < 14 ? 'green' : hour === 17 ? 'red' : hour === 18 ? 'congestion' : 'yellow';

const trafficLightQuarters = (day: string, missing: number[]): TrafficLightQuarter[] =>
  Array.from({ length: 96 }, (_, index) => ({ hour: Math.floor(index / 4), minute: (index % 4) * 15 }))
    .filter(({ hour }) => !missing.includes(hour))
    .map(({ hour, minute }) => ({
      start: `${day}T${pad(hour)}:${pad(minute)}:00+01:00`,
      light: hour === 18 && minute > 0 ? 'red' : fixtureLight(hour),
    }));

const bestTimeHours = (day: string, windowFrom: number | null, missing: number[] = [], withLights = false): BestTimeHour[] =>
  Array.from({ length: 24 }, (_, hour) => {
    const good = windowFrom !== null && hour >= windowFrom && hour < windowFrom + 3;
    const empty = missing.includes(hour);
    return {
      start: `${day}T${pad(hour)}:00:00+01:00`,
      score: empty ? null : good ? 0.82 : 0.3,
      renewableShare: empty ? null : good ? 80 : 40,
      priceEurMwh: empty ? null : good ? 60 : 120,
      pvKw: good ? 250 : 0,
      trafficLight: withLights && !empty ? fixtureLight(hour) : null,
    };
  });
```

```ts
    { date: '2026-12-17', pending: false, withoutGridForecast: false, window: { from: '11:00', to: '14:00', start: '2026-12-17T11:00:00+01:00', end: '2026-12-17T14:00:00+01:00' }, trafficLight: trafficLightQuarters('2026-12-17', [2]), hours: bestTimeHours('2026-12-17', 11, [2], true) },
    { date: '2026-12-18', pending: true, withoutGridForecast: false, window: null, trafficLight: [], hours: [] },
```

In `BestTimesCard.test.tsx` (autumn test) add `trafficLight: null` to the `hour()` helper object and `trafficLight: []` to the inline `day`.

- [ ] **Step 3: Colour tokens** — in `frontend/src/styles/app.css`: in `:root` after `--sg-score-5`:

```css
  /* Stromampel (Energy-Charts): mindestens 3:1 gegen surface und track */
  --sg-signal-green: #5e8a1a;
  --sg-signal-yellow: #b07d00;
  --sg-signal-red: #c93a32;
```

in `[data-theme='dark']` after `--sg-score-5`:

```css
  --sg-signal-green: #abc950;
  --sg-signal-yellow: #f2c14e;
  --sg-signal-red: #f0716a;
```

in `@theme inline` after `--color-score-5`:

```css
  --color-signal-green: var(--sg-signal-green);
  --color-signal-yellow: var(--sg-signal-yellow);
  --color-signal-red: var(--sg-signal-red);
```

- [ ] **Step 4: Write the failing tests** (append inside `describe('BestTimesCard')`; import `currentLight` from `./BestTimesCard`)

```tsx
  it('names the current traffic light', () => {
    render(<BestTimesCard bestTimes={bestTimes} now={NOW} />);

    expect(screen.getByTestId('traffic-light-status')).toHaveTextContent('Stromampel jetzt: Gelb – durchschnittlich');
  });

  it.each([
    ['2026-12-17T11:10:00+01:00', 'Stromampel jetzt: Grün – viel Ökostrom im Netz'],
    ['2026-12-17T17:20:00+01:00', 'Stromampel jetzt: Rot – wenig Ökostrom, Verbrauch möglichst verschieben'],
    ['2026-12-17T18:05:00+01:00', 'Stromampel jetzt: Rot – Netzengpass in der Region'],
  ])('names the light at %s', (now, text) => {
    render(<BestTimesCard bestTimes={bestTimes} now={new Date(now)} />);

    expect(screen.getByTestId('traffic-light-status')).toHaveTextContent(text);
  });

  it('leaves out the status line when the current quarter has no value', () => {
    render(<BestTimesCard bestTimes={bestTimes} now={new Date('2026-12-17T02:30:00+01:00')} />);

    expect(screen.queryByTestId('traffic-light-status')).not.toBeInTheDocument();
    expect(screen.getByTestId('traffic-light-strip')).toBeInTheDocument();
  });

  it('draws four quarters per hour with gaps and dims the past', () => {
    render(<BestTimesCard bestTimes={bestTimes} now={NOW} />);

    const cells = screen.getByTestId('traffic-light-strip').children;
    expect(cells).toHaveLength(96);
    expect(cells[8]).toHaveAttribute('data-light', 'none');
    expect(cells[8]).toHaveClass('score-none');
    expect(cells[44]).toHaveAttribute('data-light', 'green');
    expect(cells[44]).toHaveClass('bg-signal-green');
    expect(cells[72]).toHaveAttribute('data-light', 'congestion');
    expect(cells[72]).toHaveClass('bg-signal-red');
    expect(cells[0]).toHaveClass('opacity-40');
    expect(cells[38]).not.toHaveClass('opacity-40');
  });

  it('names the traffic light per hour in the table', async () => {
    render(<BestTimesCard bestTimes={bestTimes} now={NOW} />);

    await userEvent.click(screen.getByText('Stundenwerte anzeigen'));
    const table = screen.getByRole('table', { name: 'Stundenwerte heute' });
    expect(within(table).getByRole('columnheader', { name: 'Ampel' })).toBeInTheDocument();
    expect(within(table).getByRole('row', { name: /11:00/ })).toHaveTextContent('grün');
    expect(within(table).getByRole('row', { name: /18:00/ })).toHaveTextContent('Netzengpass');
    expect(within(table).getByRole('row', { name: /00:00/ })).toHaveTextContent('gelb');
  });

  it('shows no traffic light without data', async () => {
    const [today, tomorrow] = bestTimes.days;
    render(<BestTimesCard bestTimes={{ ...bestTimes, days: [{ ...today!, trafficLight: [] }, tomorrow!] }} now={NOW} />);

    expect(screen.queryByTestId('traffic-light-status')).not.toBeInTheDocument();
    expect(screen.queryByTestId('traffic-light-strip')).not.toBeInTheDocument();
    await userEvent.click(screen.getByText('Stundenwerte anzeigen'));
    expect(screen.queryByRole('columnheader', { name: 'Ampel' })).not.toBeInTheDocument();
  });

  it('finds the quarter that contains now', () => {
    const quarters = [{ start: '2026-12-17T10:00:00+01:00', light: 'red' as const }];
    expect(currentLight(quarters, new Date('2026-12-17T10:14:59+01:00'))).toBe('red');
    expect(currentLight(quarters, new Date('2026-12-17T10:15:00+01:00'))).toBeNull();
    expect(currentLight(quarters, new Date('2026-12-17T09:59:59+01:00'))).toBeNull();
  });
```

- [ ] **Step 5: Run tests to verify they fail**

Run (from `frontend/`): `NODE_PATH=/tmp/nb/node_modules npx vitest run src/components/dashboard/BestTimesCard.test.tsx`
Expected: FAIL (`currentLight` not exported, test ids missing).

- [ ] **Step 6: Implement** in `BestTimesCard.tsx`

Import types `TrafficLightQuarter, TrafficLightValue`. Constants after `USES`:

```tsx
const QUARTER_MS = 15 * 60 * 1000;
const LIGHT_CLASS: Record<TrafficLightValue, string> = {
  green: 'bg-signal-green',
  yellow: 'bg-signal-yellow',
  red: 'bg-signal-red',
  congestion: 'bg-signal-red',
};
const LIGHT_STATUS: Record<TrafficLightValue, string> = {
  green: 'Grün – viel Ökostrom im Netz',
  yellow: 'Gelb – durchschnittlich',
  red: 'Rot – wenig Ökostrom, Verbrauch möglichst verschieben',
  congestion: 'Rot – Netzengpass in der Region',
};
const LIGHT_WORD: Record<TrafficLightValue, string> = { green: 'grün', yellow: 'gelb', red: 'rot', congestion: 'Netzengpass' };
```

Helpers and components (before `HourStrip`):

```tsx
/** Ampelwert der Viertelstunde, in der „jetzt“ liegt */
export function currentLight(quarters: TrafficLightQuarter[], now: Date): TrafficLightValue | null {
  const time = now.getTime();
  const quarter = quarters.find((item) => {
    const start = new Date(item.start).getTime();
    return time >= start && time < start + QUARTER_MS;
  });
  return quarter?.light ?? null;
}

function TrafficLightStatus({ quarters, now }: { quarters: TrafficLightQuarter[]; now: Date }) {
  const light = currentLight(quarters, now);
  if (light === null) {
    return null;
  }
  return (
    <p data-testid="traffic-light-status" className="mt-2 flex items-center gap-2 text-sm">
      <span aria-hidden="true" className={`inline-block size-3 shrink-0 rounded-full ${LIGHT_CLASS[light]}`} />
      <span>Stromampel jetzt: {LIGHT_STATUS[light]}</span>
    </p>
  );
}

/** Vier Felder je Stunde aus day.hours: stimmt auch an Tagen mit 23 oder 25 Stunden */
function TrafficLightStrip({ day, now }: { day: BestTimeDay; now: Date }) {
  const byTime = new Map(day.trafficLight.map((quarter) => [new Date(quarter.start).getTime(), quarter.light]));
  const slots = day.hours.flatMap((hour) => [0, 1, 2, 3].map((index) => new Date(hour.start).getTime() + index * QUARTER_MS));
  return (
    <div className="mt-3">
      <p className="text-xs text-muted">Stromampel (Fraunhofer ISE)</p>
      {/* Text-Alternative ist die Spalte „Ampel“ in der Stundentabelle */}
      <div aria-hidden="true" data-testid="traffic-light-strip" className="mt-1 flex h-3 gap-px">
        {slots.map((start) => {
          const light = byTime.get(start);
          const past = start + QUARTER_MS <= now.getTime();
          return (
            <div
              key={start}
              data-light={light ?? 'none'}
              className={`flex-1 rounded-[1px] ${light ? LIGHT_CLASS[light] : 'score-none'} ${past ? 'opacity-40' : ''}`}
            />
          );
        })}
      </div>
    </div>
  );
}
```

In `HourStrip`, between the window bar `div` and the axis labels `div`:

```tsx
      {day.trafficLight.length > 0 ? <TrafficLightStrip day={day} now={now} /> : null}
```

In `HourTable`: `const withLight = day.trafficLight.length > 0;` at the top; header cell after „Solar Schwabmünchen“:

```tsx
            {withLight ? <th scope="col" className="py-1 pl-2 text-right font-semibold">Ampel</th> : null}
```

body cell after the `kw(...)` cell:

```tsx
              {withLight ? <td className="py-1 pl-2 text-right">{hour.trafficLight === null ? '–' : LIGHT_WORD[hour.trafficLight]}</td> : null}
```

In `DayColumn`, inside the second child `<div>` (text row of the subgrid) after the `withoutGridForecast` paragraph:

```tsx
        <TrafficLightStatus quarters={day.trafficLight} now={now} />
```

- [ ] **Step 7: Run tests, typecheck**

Run (from `frontend/`): `NODE_PATH=/tmp/nb/node_modules npx vitest run` and `/tmp/nb/node_modules/@typescript/typescript-linux-arm64/lib/tsc --noEmit -p tsconfig.json`
Expected: all tests PASS, no type errors. If any other test builds a `BestTimeDay`/`BestTimeHour` inline, add `trafficLight: []` / `trafficLight: null` there.

- [ ] **Step 8: Commit**

```bash
git add frontend/src/api/types.ts frontend/src/test/fixtures.ts frontend/src/styles/app.css frontend/src/components/dashboard/BestTimesCard.tsx frontend/src/components/dashboard/BestTimesCard.test.tsx
git commit -m "feat(ui): show today's traffic light in the best times card"
```

---

### Task 6: About page, footer, docs, final check

**Files:**
- Modify: `frontend/src/pages/AboutPage.tsx` (new `<li>` after the „Beste Zeit für Strom“ item, around line 73)
- Modify: `frontend/src/pages/AboutPage.test.tsx`
- Modify: `frontend/src/components/layout/Footer.tsx:36`
- Modify: `docs/DESIGN.md` (colour table and section 4b)
- Modify: `docs/PLAN.md` (Stromampel item)

**Interfaces:**
- Consumes: nothing new.

- [ ] **Step 1: Write the failing test** — in `AboutPage.test.tsx`, test `shows the assumptions from the API`, after the `Ohne Netzprognose` assertion:

```tsx
    expect(list).toHaveTextContent('Die Stromampel stammt von Energy-Charts (Fraunhofer ISE)');
    expect(list).toHaveTextContent('gibt es nur für den laufenden Tag');
```

- [ ] **Step 2: Run to verify it fails**

Run (from `frontend/`): `NODE_PATH=/tmp/nb/node_modules npx vitest run src/pages/AboutPage.test.tsx`
Expected: FAIL.

- [ ] **Step 3: Implement** — new item in `AboutPage.tsx` after the „Beste Zeit für Strom“ `</li>`:

```tsx
          <li>
            Die Stromampel stammt von Energy-Charts (Fraunhofer ISE) und wird für die Postleitzahl 86830 abgefragt: Grün
            heißt viel Ökostrom im Netz, Gelb durchschnittlich, Rot wenig. „Netzengpass“ bedeutet, dass das Stromnetz in der
            Region gerade an seine Grenzen kommt. Die Ampel gibt es nur für den laufenden Tag; in der Tabelle steht je
            Stunde der ungünstigste Wert ihrer vier Viertelstunden.
          </li>
```

Footer line 36: replace `Erneuerbaren-Anteil: Fraunhofer ISE, CC BY 4.0` by `Erneuerbaren-Anteil und Stromampel: Fraunhofer ISE, CC BY 4.0`. If `Footer.test.tsx` asserts the old wording, update it to the new one.

- [ ] **Step 4: Docs**

`docs/DESIGN.md`: add a row to the colour table after `score-1 … score-5`:

```markdown
| `signal-green`, `signal-yellow`, `signal-red` | `#5E8A1A` `#B07D00` `#C93A32` | `#ABC950` `#F2C14E` `#F0716A` | Stromampel (Energy-Charts) in „Beste Zeit für Strom“; mindestens 3:1 gegen `surface` und `track`; Netzengpass in `signal-red`; nie ohne Text daneben |
```

and extend 4b after „Stundenwerte als Tabelle zum Aufklappen“: `; für heute zusätzlich die Stromampel: Status-Zeile „Stromampel jetzt: …“ in der Textzeile, darunter ein Band aus Viertelstunden in signal-Farben und eine Spalte „Ampel“ in der Tabelle`.

`docs/PLAN.md`: replace the line starting with `  - **Stromampel für morgen:**` by

```markdown
  - **Stromampel:** grün/gelb/rot je Viertelstunde aus `/signal` (Postleitzahl 86830, mit regionalem Netzengpass), in „Beste Zeit für Strom“ für heute. Für morgen liefert die API keine Ampel (geprüft am 18. und 19.12.2026), Entscheidung des Betreibers: nur heute; kein eigener Endpoint (umgesetzt am 19.12.2026, Entwurf: `docs/superpowers/specs/2026-12-19-traffic-light-design.md`)
```

and tick the parent item `- [ ] **Strom und Markt:**` → `- [x] **Strom und Markt:**`.

- [ ] **Step 5: Full check**

```bash
DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php vendor/bin/phpunit --coverage-text | grep -A3 "Summary"
vendor/bin/mago lint && vendor/bin/mago format --check && vendor/bin/mago analyze
cd frontend && /tmp/nb/node_modules/@typescript/typescript-linux-arm64/lib/tsc --noEmit -p tsconfig.json && NODE_PATH=/tmp/nb/node_modules npx vitest run --coverage | grep -A5 "Coverage summary"
```

Expected: all green, lines ≥ 80 % in both.

- [ ] **Step 6: Commit**

```bash
git add frontend/src/pages/AboutPage.tsx frontend/src/pages/AboutPage.test.tsx frontend/src/components/layout/Footer.tsx frontend/src/components/layout/Footer.test.tsx docs/DESIGN.md docs/PLAN.md
git commit -m "docs: explain the traffic light and close the market item"
```
