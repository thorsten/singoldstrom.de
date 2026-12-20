# Strommix, Netzseite, offene API, Widget und Kiosk – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build seven ideas from `docs/PLAN.md` in one pass: price heatmap, German power mix, grid frequency, the page `/netz`, the city's generation mix, an open documented API with a Home Assistant template, an embeddable widget and a kiosk mode.

**Architecture:** Three new read-only endpoints under `/api/grid/*` sit on top of Energy-Charts: prices come from the existing `grid_signal` table, the German mix from a new `grid_mix` table filled by the 15-minute cron, the frequency from an on-demand fetch behind a 30-second cache pool. The city mix adds a `generation_unit` table filled by the MaStR import. `/api/now` flattens existing providers for Home Assistant, widget and kiosk. Widget and kiosk are bare React routes without the page shell.

**Tech Stack:** Symfony 8, PHP 8.5, Doctrine, MariaDB; React 19, TypeScript strict, Tailwind 4, Recharts, Vitest; PHPUnit 13, Mago.

**Spec:** `docs/superpowers/specs/2026-12-20-grid-mix-widget-kiosk-api-design.md`

## Global Constraints

- UI and docs in German; code, identifiers and commits in English. Conventional Commits, allowed scopes only (`api`, `import`, `mastr`, `charging`, `estimation`, `frontend`, `ui`, `docker`, `deploy`, `deps`), no `Co-Authored-By`.
- No cookies, no tracking, no third-party scripts, no external fonts. The browser only talks to singoldstrom.de.
- No new Composer or npm packages.
- No `any` in the frontend.
- No personal data. No value from which the power of a single private unit can be derived: groups below `app.mastr.ticker_min_group` (3) show the count only.
- New thresholds and assumptions go into `config/packages/singoldstrom.yaml` and onto `/methodik`.
- External HTTP calls are always mocked in tests. Fixtures in `tests/Fixtures/energy-charts/`.
- Migrations are written for MariaDB. Last used version: `Version20261219800000`. This plan uses `Version20261220100000` (grid_mix) and `Version20261220200000` (generation_unit); check `ls src/Migrations` before creating each.
- Timestamps are stored as UTC wall time in zone-less `DATETIME` columns; local days are Europe/Berlin via `App\Api\LocalTime`.
- Coverage stays at 80 % or more in backend and frontend.
- New sources appear in the footer and in `/api/meta`.

## Checks in the sandbox

The sandbox has no Docker and shares the project directory with the Mac. Run these instead of the git hooks and commit with `--no-verify` (the hooks cannot run here: `tsc` needs Linux `node_modules`, commitlint is not installed):

```bash
# Backend
vendor/bin/mago lint && vendor/bin/mago fmt --check && vendor/bin/mago analyze
rm -f /tmp/singold_test.db; DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit; rm -f /tmp/singold_test.db

# Frontend (Linux copy; never write node_modules or helpers into the project)
D=/tmp/singold-fe-dDYK; rsync -a --delete --exclude node_modules --exclude coverage frontend/ $D/ \
  && (cd $D && npx tsc --noEmit -p . && npx vitest run --coverage)
```

Not checkable here and to be named in the final report: `doctrine:schema:validate` against MariaDB, the Vite build, commitlint.

## Review Focus

1. **Energy-Charts delivers `null` for the newest steps of a series.** The mix must show the newest step in which every generation series has a value, never a partial sum. Test in Task 2.
2. **Days with 92 or 100 quarter hours (DST).** The price slots must stay 96 per day: missing hour `null` in March, mean of both hours in October. Tests in Task 1.
3. **Energy-Charts is down or answers 429 while a visitor has `/netz` open.** The frequency endpoint serves the last value for up to 5 minutes, then 503; the card shows a hint and the other cards stay. During a 429 back-off no upstream request is made. Tests in Tasks 3 and 4.
4. **An older MaStR export without `generationUnits`, or an empty `generation_unit` table.** The import must leave the table alone; `/api/mix` must still answer with sun and hydropower. Tests in Task 5.
5. **Bad URL parameters and blocked storage in widget and kiosk** (`sekunden=abc`, `sekunden=0`, `ansichten=foo`, `theme=xyz`, `localStorage` throwing inside a third-party iframe). Defaults apply, nothing throws. Tests in Tasks 7 and 8.

---

### Task 1: Price history and `GET /api/grid/prices`

**Files:**
- Modify: `config/packages/singoldstrom.yaml` (`app.best_times.retention_days: 35`, new `app.grid.price_history_days: 30`)
- Modify: `src/Repository/GridSignalRepository.php` (new `findPricedBetween`)
- Modify: `src/Grid/GridSignalUpdater.php` (backfill)
- Create: `src/Grid/PriceHistoryProvider.php`
- Create: `src/Controller/Api/GridController.php`
- Test: `tests/Unit/Grid/PriceHistoryProviderTest.php`, `tests/Functional/Grid/GridSignalUpdaterTest.php` (extend the existing test file for the updater; find it with `grep -rl GridSignalUpdater tests`), `tests/Functional/Api/GridPricesTest.php`

**Interfaces:**
- Produces: `GridSignalRepository::findPricedBetween(DateTimeImmutable $from, DateTimeImmutable $to): list<GridSignal>` (only rows with a price, ordered by time)
- Produces: `PriceHistoryProvider::history(): array{unit: string, from: string, to: string, min: ?float, max: ?float, days: list<array{date: string, average: ?float, slots: list<?float>}>, attribution: string}`
- Produces: `PriceHistoryProvider::slots(list<array{DateTimeImmutable, float}> $prices, DateTimeZone $zone): list<?float>` (pure, static, 96 entries, ct/kWh rounded to one decimal)
- Produces: route `api_grid_prices`, `#[Cache(maxage: 900, public: true)]`

- [ ] **Step 1: Write the failing unit test for the slots**

```php
public function testNormalDayHas96Slots(): void
{
    $zone = new DateTimeZone('Europe/Berlin');
    $prices = [];
    $start = new DateTimeImmutable('2026-12-10 00:00', $zone);
    for ($i = 0; $i < 96; ++$i) {
        $prices[] = [$start->modify(sprintf('+%d minutes', $i * 15)), 100.0 + $i];
    }
    $slots = PriceHistoryProvider::slots($prices, $zone);
    static::assertCount(96, $slots);
    static::assertSame(10.0, $slots[0]);   // 100 €/MWh = 10,0 ct/kWh
    static::assertSame(19.5, $slots[95]);
}

public function testSpringForwardLeavesTheMissingHourNull(): void
{
    // 29.03.2026: 02:00–03:00 does not exist, 92 quarter hours
    $zone = new DateTimeZone('Europe/Berlin');
    $utc = new DateTimeZone('UTC');
    $prices = [];
    $start = new DateTimeImmutable('2026-03-28 23:00', $utc); // 00:00 local
    for ($i = 0; $i < 92; ++$i) {
        $prices[] = [$start->modify(sprintf('+%d minutes', $i * 15)), 50.0];
    }
    $slots = PriceHistoryProvider::slots($prices, $zone);
    static::assertCount(96, $slots);
    static::assertSame([null, null, null, null], array_slice($slots, 8, 4));
    static::assertSame(5.0, $slots[7]);
    static::assertSame(5.0, $slots[12]);
}

public function testFallBackAveragesTheDoubleHour(): void
{
    // 25.10.2026: 02:00–03:00 happens twice, 100 quarter hours
    $zone = new DateTimeZone('Europe/Berlin');
    $utc = new DateTimeZone('UTC');
    $prices = [];
    $start = new DateTimeImmutable('2026-10-24 22:00', $utc); // 00:00 local
    for ($i = 0; $i < 100; ++$i) {
        // first 02:00 hour (index 8–11): 40, second (12–15): 60, everything else 100
        $prices[] = [$start->modify(sprintf('+%d minutes', $i * 15)), match (true) {
            $i >= 8 && $i < 12 => 40.0,
            $i >= 12 && $i < 16 => 60.0,
            default => 100.0,
        }];
    }
    $slots = PriceHistoryProvider::slots($prices, $zone);
    static::assertCount(96, $slots);
    static::assertSame(5.0, $slots[8]);   // mean of 40 and 60 €/MWh
    static::assertSame(10.0, $slots[12]); // 03:00 local
}

public function testNegativePricesStayNegative(): void
{
    $zone = new DateTimeZone('Europe/Berlin');
    $slots = PriceHistoryProvider::slots([[new DateTimeImmutable('2026-12-10 12:00', $zone), -42.0]], $zone);
    static::assertSame(-4.2, $slots[48]);
    static::assertNull($slots[0]);
}
```

- [ ] **Step 2: Run it, expect FAIL** (`Class "App\Grid\PriceHistoryProvider" not found`)

Run: `DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit tests/Unit/Grid/PriceHistoryProviderTest.php`

- [ ] **Step 3: Implement `PriceHistoryProvider`**

`slots()`: 96 buckets; for each price take the local time in `$zone`, bucket `H * 4 + intdiv(i, 15)`, collect values; each bucket becomes `round(mean / 10, 1)` or `null`. `history()`: window is `today − (price_history_days − 1)` to `today` (local days via `LocalTime`); one call to `findPricedBetween` for the whole window, grouped by local date; `average` is the mean of the non-null slots rounded to one decimal; `min`/`max` over all slots; days newest first; a day without prices still appears with 96 `null` and `average: null`; `attribution` is `MarketProvider::ATTRIBUTION`. Constructor: `GridSignalRepository`, `LocalTime`, `#[Autowire('%app.grid.price_history_days%')] int $days`.

- [ ] **Step 4: Unit tests pass**

- [ ] **Step 5: Backfill, test first**

Add to the updater's functional test: with prices only for the last 3 days and a mocked `/price` response covering 30 days, `updateIfDue()` makes a second `/price` request whose `start` is 30 days before today, and afterwards the oldest day in the window has prices. A second test: with all 30 days present there is exactly one `/price` request.

Implementation in `GridSignalUpdater::update()` after the flush: group `findPricedBetween(windowStart, todayStart)` by local date; if any local day from `today − price_history_days` to yesterday has no row, call `$this->client->prices($windowStart->modify('-1 day'), $today)` and upsert the prices with the same loop (extract the upsert loop into a private method `store(array $prices, array $shares, array $lights, DateTimeImmutable $now)`). A failure of the backfill is caught and appended to the run message as `price history failed: …`; it never loses the regular update. New constructor argument `#[Autowire('%app.grid.price_history_days%')] int $historyDays`.

- [ ] **Step 6: Controller and functional test**

`GridController` (final readonly, like `HeatPumpController`, `JSON_PRESERVE_ZERO_FRACTION`). Functional test seeds `GridSignal` rows for two days and asserts: status 200, `unit` is `ct/kWh`, 30 entries in `days`, newest first, 96 slots each, `min`/`max`, `Cache-Control` contains `max-age=900`.

- [ ] **Step 7: Run all backend checks, then commit**

```bash
git add config src tests && git commit --no-verify -m "feat(api): keep 30 days of prices and add the price history endpoint"
```

---

### Task 2: German power mix (`grid_mix`, `GET /api/grid/mix`)

**Files:**
- Modify: `src/Grid/EnergyChartsClient.php` (new `publicPower()`)
- Create: `src/Entity/GridMix.php`, `src/Repository/GridMixRepository.php`, `src/Migrations/Version20261220100000.php`
- Create: `src/Grid/PowerMixGroups.php`, `src/Grid/PowerMixUpdater.php`, `src/Grid/PowerMixProvider.php`
- Modify: `src/Controller/Api/GridController.php`, the caller of `GridSignalUpdater::updateIfDue()` (find with `grep -rn "updateIfDue" src`), `src/Monitoring/SourceStatus.php`, `src/Api/MetaProvider.php`
- Modify: `config/packages/singoldstrom.yaml`
- Create: `tests/Fixtures/energy-charts/public_power.json` (copy of `var/public_power.json`, real answer of 20.12.2026) and `public_power_trailing_nulls.json` (same, last two values of „Fossil gas“ and „Solar“ set to `null`)
- Test: `tests/Unit/Grid/PowerMixGroupsTest.php`, `tests/Unit/Grid/EnergyChartsClientTest.php` (extend), `tests/Functional/Grid/PowerMixUpdaterTest.php`, `tests/Functional/Api/GridMixTest.php`, extend the `SourceStatus` test

**Config:**

```yaml
    # Strommix Deutschland: Abruf, wenn der letzte älter ist (Minuten); ältere Daten gelten als „keine Daten“ (Stunden)
    app.grid.mix_refresh_minutes: 30
    app.grid.mix_max_age_hours: 3
    # Zuordnung der Reihen von Energy-Charts (/public_power) zu den Gruppen der Anzeige
    app.grid.mix_groups:
        solar: ['Solar']
        wind: ['Wind onshore', 'Wind offshore']
        hydro: ['Hydro Run-of-River', 'Hydro water reservoir']
        biomass: ['Biomass']
        coal: ['Fossil brown coal / lignite', 'Fossil hard coal']
        gas: ['Fossil gas']
        other: ['Fossil oil', 'Fossil coal-derived gas', 'Geothermal', 'Hydro pumped storage', 'Others', 'Waste']
    # Reihen, die keine Erzeugung sind
    app.grid.mix_ignored: ['Hydro pumped storage consumption', 'Cross border electricity trading', 'Load', 'Residual load', 'Renewable share of load', 'Renewable share of generation']
```

**Interfaces:**
- Produces: `EnergyChartsClient::publicPower(): array{times: list<int>, series: array<string, list<?float>>}`; throws `RuntimeException` if `unix_seconds` or `production_types` is missing or a series length differs from `times`
- Produces: `PowerMixGroups::LABELS` (`solar` → „Sonne“, `wind` → „Wind“, `hydro` → „Wasser“, `biomass` → „Biomasse“, `coal` → „Kohle“, `gas` → „Erdgas“, `other` → „Sonstige“), `PowerMixGroups::RENEWABLE = ['solar', 'wind', 'hydro', 'biomass']`
- Produces: `PowerMixGroups::group(array<string, ?float> $step): ?array<string, float>`: MW per group key; `null` if any non-ignored series is `null`; unknown names count as `other` and are logged once per call with `LoggerInterface::warning`
- Produces: entity `GridMix(DateTimeImmutable $timestamp, DateTimeImmutable $fetchedAt)` with `record(array<string, float> $mix, ?float $loadMw, DateTimeImmutable $at)`; columns `timestamp` (unique), `fetched_at`, `mix` (JSON), `load_mw` (nullable float)
- Produces: `GridMixRepository::findLatest(): ?GridMix`, `findLatestFetchedAt(): ?DateTimeImmutable`, `findIndexedBetween(from, to): array<int, GridMix>`, `deleteBefore(DateTimeImmutable): int`
- Produces: `PowerMixUpdater::updateIfDue(): string` (empty if not due, `power mix updated` or `power mix failed: …`)
- Produces: `PowerMixProvider::mix(): array{timestamp: ?string, totalMw: ?float, renewableShare: ?float, groups: list<array{key: string, label: string, mw: float, share: float}>, attribution: string}`
- Produces: route `api_grid_mix`, cache 900 s

Migration SQL:

```sql
CREATE TABLE grid_mix (id INT AUTO_INCREMENT NOT NULL, timestamp DATETIME NOT NULL, fetched_at DATETIME NOT NULL, mix JSON NOT NULL, load_mw DOUBLE PRECISION DEFAULT NULL, UNIQUE INDEX uniq_grid_mix_timestamp (timestamp), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4
```

- [ ] **Step 1: Failing tests for the client and the groups**

```php
public function testGroupsTheRealAnswer(): void
{
    // last step of tests/Fixtures/energy-charts/public_power.json
    $groups = new PowerMixGroups(self::GROUPS, self::IGNORED, new NullLogger());
    $mix = $groups->group([
        'Solar' => 0.0, 'Wind onshore' => 10813.6, 'Wind offshore' => 1691.9, 'Hydro Run-of-River' => 1340.3,
        'Hydro water reservoir' => 14.1, 'Biomass' => 4533.4, 'Fossil brown coal / lignite' => 7947.2,
        'Fossil hard coal' => 5917.1, 'Fossil gas' => 8128.5, 'Fossil oil' => 470.0,
        'Fossil coal-derived gas' => 370.3, 'Geothermal' => 13.2, 'Hydro pumped storage' => 49.0,
        'Others' => 222.2, 'Waste' => 1453.5, 'Load' => 46278.7, 'Hydro pumped storage consumption' => -140.8,
    ]);
    static::assertEqualsWithDelta(12505.5, $mix['wind'], 0.01);
    static::assertEqualsWithDelta(13864.3, $mix['coal'], 0.01);
    static::assertEqualsWithDelta(2578.2, $mix['other'], 0.01);
    static::assertArrayNotHasKey('Load', $mix);
}

public function testAStepWithAMissingSeriesIsIncomplete(): void
{
    $groups = new PowerMixGroups(self::GROUPS, self::IGNORED, new NullLogger());
    static::assertNull($groups->group(['Solar' => null, 'Wind onshore' => 100.0]));
}

public function testAnIgnoredSeriesMayBeNull(): void
{
    $groups = new PowerMixGroups(self::GROUPS, self::IGNORED, new NullLogger());
    static::assertNotNull($groups->group(['Solar' => 1.0, 'Load' => null]));
}

public function testUnknownSeriesCountAsOther(): void
{
    $groups = new PowerMixGroups(self::GROUPS, self::IGNORED, new NullLogger());
    static::assertSame(5.0, $groups->group(['Solar' => 1.0, 'Fusion' => 5.0])['other']);
}
```

Client test: the fixture yields 31 timestamps and 21 series; a body without `production_types` throws.

- [ ] **Step 2: Run, expect FAIL; implement client method and `PowerMixGroups`; run, expect PASS**

- [ ] **Step 3: Entity, repository, migration**

Follow `GridSignal` and `GridSignalRepository` (UTC parameters via the same private `utc()` helper).

- [ ] **Step 4: Updater, test first**

`PowerMixUpdaterTest` (functional, mocked HTTP client, fixed clock):
- with `public_power.json`: 31 rows are stored, the newest has `mix['wind']` ≈ 12505.5 and `loadMw` ≈ 46278.7
- **Review Focus 1:** with `public_power_trailing_nulls.json`: 29 rows, the two incomplete steps are not stored
- a second call within 30 minutes makes no request
- HTTP 500 returns `power mix failed: …` and throws nothing
- rows older than 2 days are deleted

Implementation mirrors `GridSignalUpdater`: `isDue()` from `findLatestFetchedAt()` and `mix_refresh_minutes`; upsert through `findIndexedBetween`; `Load` goes to `loadMw`. Call it in the same place and the same try/catch style as `GridSignalUpdater::updateIfDue()` and append its message to the run message.

- [ ] **Step 5: Provider, controller, status, meta**

Provider: `findLatest()`; if none or its timestamp is older than `mix_max_age_hours`, return `timestamp: null`, `totalMw: null`, `renewableShare: null`, `groups: []`. Otherwise groups in the fixed order of `LABELS`, groups with 0 MW included, `share` rounded to three decimals, `renewableShare` from `RENEWABLE`, `attribution` = `Energy-Charts / Fraunhofer ISE (CC BY 4.0)`.

`SourceStatus`: new entry `key: 'powerMix'`, label `Strommix Deutschland (Energy-Charts)`; `unknown` without rows, `red` if the newest timestamp is older than `mix_max_age_hours`, else `green`; `dataUntil` is the newest timestamp.

Functional test `GridMixTest`: empty table gives 200 with `timestamp: null`; a seeded row gives the groups, shares summing to 1 ± 0.002 and `renewableShare`; a row older than 3 hours gives the empty answer.

- [ ] **Step 6: All backend checks, commit**

```bash
git commit --no-verify -m "feat(api): add the german power mix from energy-charts"
```

---

### Task 3: Grid frequency (`GET /api/grid/frequency`)

**Files:**
- Modify: `src/Grid/EnergyChartsClient.php` (new `frequency()`, typed 429)
- Create: `src/Grid/RateLimitedException.php`, `src/Grid/FrequencyProvider.php`, `src/Grid/FrequencyUnavailableException.php`
- Modify: `config/packages/cache.yaml` (pool `cache.grid`, filesystem adapter), `config/packages/singoldstrom.yaml`, `src/Controller/Api/GridController.php`
- Create: `tests/Fixtures/energy-charts/frequency.json` (the last 300 pairs of `var/frequency.json`)
- Test: `tests/Unit/Grid/FrequencyProviderTest.php`, `tests/Functional/Api/GridFrequencyTest.php`, extend the client test

**Config:**

```yaml
    # Netzfrequenz: Messort bei Energy-Charts, Fenster und Zwischenspeicher in Sekunden
    app.grid.frequency_region: 'DE-Freiburg'
    app.grid.frequency_window_seconds: 300
    app.grid.frequency_cache_seconds: 30
    # So lange wird der letzte Wert weiter geliefert, wenn Energy-Charts nicht antwortet
    app.grid.frequency_stale_seconds: 300
    # Skala des Tachos (Hz) und markierte Bereiche (mHz Abweichung von 50 Hz)
    app.grid.frequency_scale_min_hz: 49.8
    app.grid.frequency_scale_max_hz: 50.2
    app.grid.frequency_normal_mhz: 20
    app.grid.frequency_full_reserve_mhz: 200
```

**Interfaces:**
- Produces: `RateLimitedException extends RuntimeException` with `public readonly ?int $retryAfterSeconds`; `EnergyChartsClient::get()` throws it on 429 (message unchanged, so existing tests keep passing)
- Produces: `EnergyChartsClient::frequency(string $region, DateTimeImmutable $from, DateTimeImmutable $to): array<int, float>` (unix second → Hz; query `region`, `start`, `end` as `Y-m-d\TH:i\Z` in UTC; values outside 45–55 Hz are dropped)
- Produces: `FrequencyProvider::frequency(): array{timestamp: string, hz: float, deviationMhz: int, minHz: float, maxHz: float, ageSeconds: int, scale: array{minHz: float, maxHz: float, normalMhz: int, fullReserveMhz: int}, attribution: string}`; throws `FrequencyUnavailableException`
- Produces: route `api_grid_frequency`, `Cache-Control: public, max-age=30`; `FrequencyUnavailableException` becomes HTTP 503 with `{"error": "frequency unavailable"}` and `Cache-Control: no-store`

`FrequencyProvider` keeps one cache item `frequency` in `cache.grid`: `array{fetchedAt: int, retryAt: int, measuredAt: ?int, hz: ?float, minHz: ?float, maxHz: ?float}`.

1. If `now − fetchedAt < cache_seconds` or `now < retryAt`: no request. Return the stored value if it has one and `now − fetchedAt <= stale_seconds`, otherwise throw.
2. Otherwise fetch `[now − window_seconds, now]`. Keep only the readings inside the window (the API may ignore `start`/`end` and send the whole day). Empty result counts as a failure.
3. Success: store `fetchedAt = now`, the newest reading, min and max; return it.
4. Failure (`HttpClientException`, `RuntimeException`): store `fetchedAt = now` only when there is no previous value, set `retryAt = now + retryAfterSeconds` for a `RateLimitedException` (60 if unknown), then serve the previous value if `now − previous fetchedAt <= stale_seconds`, else throw.

`ageSeconds = now − measuredAt`, `deviationMhz = (int) round((hz − 50) * 1000)`, `hz`/`minHz`/`maxHz` rounded to three decimals.

- [ ] **Step 1: Failing unit tests** (`ArrayAdapter` as pool, `MockClock`, mocked HTTP client that counts requests)

```php
public function testServesTheNewestReading(): void          // hz 50.023 from the fixture's last pair, deviationMhz 23
public function testSecondCallWithin30SecondsHitsTheCache(): void   // 1 request for 2 calls, ageSeconds grows with the clock
public function testRefetchesAfterTheCacheExpired(): void           // clock +31 s → 2 requests
public function testServesTheLastValueWhenTheApiFails(): void       // ok, +31 s HTTP 500 → same hz, no exception
public function testGivesUpWhenTheLastValueIsTooOld(): void         // ok, +301 s HTTP 500 → FrequencyUnavailableException
public function testFailsWithoutAnyValue(): void                    // first call HTTP 500 → exception; a call 5 s later makes no new request
public function testRespectsRetryAfter(): void                      // 429 with Retry-After: 120 → no request for 120 s, one after 121 s
public function testIgnoresReadingsOutsideTheWindow(): void         // whole-day answer → min/max only from the last 300 s
```

Write each with real assertions on `hz`, the request counter and the thrown class.

- [ ] **Step 2: Run, expect FAIL; implement; run, expect PASS**

- [ ] **Step 3: Functional test and controller**

`GridFrequencyTest`: mocked client answer gives 200 with `hz`, `scale.minHz` 49.8 and `max-age=30`; a failing client with an empty cache gives 503 and `no-store`. Clear `cache.grid` in `setUp`.

- [ ] **Step 4: All backend checks, commit**

```bash
git commit --no-verify -m "feat(api): add the grid frequency with a short server cache"
```

---

### Task 4: Page `/netz`

Load the `dataviz` skill before writing the chart components and take the colours from `docs/DESIGN.md` and `useThemeColors`.

**Files:**
- Modify: `src/Controller/FrontendController.php` (route `/netz`, name `grid`, title `Stromnetz – Singoldstrom`, description „Netzfrequenz, Strommix in Deutschland und Börsenstrompreise der letzten 30 Tage.“), `tests/Functional/FrontendControllerTest.php`
- Modify: `frontend/src/App.tsx`, `frontend/src/api/types.ts`, `frontend/src/test/fixtures.ts`, `frontend/src/components/layout/Footer.tsx` (+ test), `frontend/src/components/dashboard/MarketCard.tsx` (+ test), `frontend/src/pages/MethodologyPage.tsx` (+ test), `frontend/src/hooks/useApi.ts` (+ test)
- Create: `frontend/src/pages/GridPage.tsx` (+ test)
- Create: `frontend/src/components/grid/FrequencyCard.tsx`, `FrequencyGauge.tsx`, `PowerMixCard.tsx`, `PriceHeatmap.tsx`, `priceScale.ts` (each with a test)
- Create: `frontend/src/components/charts/StackedBar.tsx` (+ test), reused by Task 5 and Task 8

**Interfaces:**
- Produces types `GridPrices`, `GridMix`, `GridFrequency` in `api/types.ts`, matching the three endpoints field by field
- Produces: `useApi<T>(url, pollMs?, options?: { pauseWhenHidden?: boolean })`: with `pauseWhenHidden` the interval skips loads while `document.visibilityState === 'hidden'` and loads once when the tab becomes visible again
- Produces: `StackedBar({ segments, label }: { segments: { key: string; label: string; value: number; color: string }[]; label: string })`: one horizontal bar as SVG with `role="img"` and `aria-label={label}`, plus a legend list with label and percent; segments with value 0 appear in the legend, not in the bar
- Produces: `priceColor(ct: number | null, min: number, max: number, colors: ThemeColors): string` in `priceScale.ts`: `null` → surface colour, negative → the dedicated negative colour, otherwise a sequential scale from 0 to `max`
- Produces: `FrequencyGauge({ hz, scale }: { hz: number; scale: GridFrequency['scale'] })`: half-circle SVG, needle angle linear between `scale.minHz` and `scale.maxHz`, clamped at both ends; `needleAngle(hz, scale): number` exported for the test

**Behaviour:**
- `GridPage`: `<h1>Stromnetz</h1>`, intro sentence, then the three cards in the order frequency, mix, heatmap. Each card has its own `useApi` and its own loading and error state (`Placeholder` pattern from the dashboard).
- `FrequencyCard`: heading „Netzfrequenz“, gauge, value with three decimals and „Hz“, „Stand HH:MM:SS Uhr“, the sentence „Die Messwerte kommen mit zwei bis drei Minuten Verzug.“; with `ageSeconds > 300` additionally „Daten verzögert“. Polls every 30 s with `pauseWhenHidden`. Text alternative: `aria-label` „Netzfrequenz 50,012 Hertz, 12 Millihertz über dem Sollwert“. Explanation in three sentences. On error: „Die Netzfrequenz ist gerade nicht verfügbar.“
- `PowerMixCard`: heading „Strommix Deutschland“, `StackedBar`, „Stand HH:MM Uhr“, erneuerbarer Anteil; next to it the local value from `/api/summary` (`consumption.shareNow`): „Schwabmünchen deckt gerade rund X % seines Bedarfs aus Sonne (geschätzt).“ with the note that one number is a share of generation and the other a share of consumption. `timestamp === null`: „Gerade keine Daten.“
- `PriceHeatmap`: heading „Börsenstrompreise der letzten 30 Tage“. CSS grid, one row per day (date label left, `dd.MM.`), 96 cells, hour ticks at 0, 6, 12, 18, 24. Each cell has a `title` and, on focus or pointer, a line below the grid: „Mi., 16.12., 13:15 Uhr: 4,2 ct/kWh“. Legend with min, 0 and max. `ChartTable` with date, lowest, highest and average price. Note: „Börsenpreis (Day-Ahead), ohne Steuern, Umlagen und Netzentgelte.“ No horizontal scroll at 320 px: the grid uses `grid-template-columns: repeat(96, minmax(0, 1fr))`.
- Footer: link „Stromnetz“ (`/netz`) in the first link group after „Anlagenkarte“. `MarketCard`: link „Mehr zum Stromnetz“ to `/netz`.
- `/methodik`: section „Stromnetz“ naming the three sources, the groups of the mix, the delay of the frequency and what the price is not.

- [ ] **Step 1: Types and fixtures** (`gridPrices` with 3 days incl. one negative slot and one `null`; `gridMix`; `gridFrequency`; register the three URLs in `mockApi`)
- [ ] **Step 2: Failing tests**, at least:

```tsx
it('shows the three cards with their data', async () => { /* headings, „50,012“, „Wind“, table „Börsenstrompreise je Tag“ */ });
it('keeps the other cards when the frequency fails', async () => {
  mockApi({}, ['/api/grid/frequency']);
  render(<App path="/netz" />);
  expect(await screen.findByText(/Netzfrequenz ist gerade nicht verfügbar/)).toBeInTheDocument();
  expect(await screen.findByRole('heading', { name: 'Strommix Deutschland' })).toBeInTheDocument();
  expect(screen.getByRole('heading', { name: /Börsenstrompreise/ })).toBeInTheDocument();
});
it('marks delayed frequency data', async () => { /* ageSeconds 400 → „Daten verzögert“ */ });
it('says so when the mix has no data', async () => { /* timestamp null → „Gerade keine Daten“ */ });
it('clamps the needle at the ends of the scale', () => {
  expect(needleAngle(49.5, scale)).toBe(needleAngle(49.8, scale));
  expect(needleAngle(50.0, scale)).toBe(0);
});
it('gives negative prices their own colour', () => { /* priceColor(-1, …) !== priceColor(0, …) and !== priceColor(null, …) */ });
it('does not poll while the tab is hidden', async () => { /* fake timers, visibilityState 'hidden' → fetch count stays */ });
```

- [ ] **Step 3: Implement until the tests pass**
- [ ] **Step 4: Backend route test** (`/netz` returns 200 and the title), all checks, commit

```bash
git commit --no-verify -m "feat(ui): add the grid page with frequency, german mix and price heatmap"
```

---

### Task 5: City mix (`generation_unit`, `GET /api/mix`, card on the home page)

**Files:**
- Create: `src/Enum/EnergyCarrier.php` (`biomass`, `natural_gas`, `other_gas`, `wind`, `other`)
- Modify: `src/Mastr/CatalogMapper.php` (new `carrier()`)
- Create: `src/Mastr/GenerationUnitRecord.php`, `src/Mastr/GenerationUnitExtractor.php`
- Modify: `src/Mastr/ExtractResult.php` (`generationUnits`, key in `toArray`), `src/Mastr/MastrExtractor.php`, `src/Command/MastrExtractCommand.php` (summary line)
- Create: `src/Entity/GenerationUnit.php`, `src/Repository/GenerationUnitRepository.php`, `src/Migrations/Version20261220200000.php`
- Modify: `src/Import/MastrImporter.php` (`parseGeneration`, `storeGeneration`)
- Create: `src/Api/CityMixProvider.php`; modify `src/Controller/Api/DashboardController.php` (route `/api/mix`, name `api_mix`, cache 900)
- Create: `tests/Fixtures/mastr/EinheitenBiomasse.xml`, `EinheitenVerbrennung.xml` (invented units: 4 natural gas in the municipality incl. one decommissioned, 1 biomass, 1 unit of another municipality; fictitious numbers `SEE9000000005xx`)
- Create: `frontend/src/components/dashboard/CityMixCard.tsx` (+ test); modify `frontend/src/pages/HomePage.tsx` (+ test), `api/types.ts`, `test/fixtures.ts`
- Test: `tests/Unit/Mastr/CatalogMapperTest.php` (extend), `tests/Unit/Mastr/GenerationUnitExtractorTest.php`, `tests/Unit/Api/CityMixProviderTest.php` or functional `tests/Functional/Api/CityMixTest.php`, extend the importer test and `MastrExtractCommandTest`

**Interfaces:**
- Produces: `CatalogMapper::carrier(?string $value): EnergyCarrier`: by normalised label (`biomasse` → Biomass, `erdgas` → NaturalGas, `wind` → Wind, any other label containing `gas` → OtherGas), fallback ids `2493` Biomass, `2410` NaturalGas, `2411` OtherGas, `2497` Wind, everything else Other
- Produces: `GenerationUnitRecord(string $mastrNumber, EnergyCarrier $carrier, float $grossKw, float $netKw, ?DateTimeImmutable $commissionedAt, ?DateTimeImmutable $decommissionedAt, UnitStatus $status)` with `fromArray`/`toArray` like `HydroUnitRecord`, without operator, address and coordinates
- Produces: `GenerationUnitExtractor::extract(string $directory, CatalogMapper $mapper, ExtractResult $result): void` over `['EinheitenBiomasse' => 'EinheitBiomasse', 'EinheitenVerbrennung' => 'EinheitVerbrennung', 'EinheitenWind' => 'EinheitWind', 'EinheitenGeothermieGrubengasDruckentspannung' => 'EinheitGeothermieGrubengasDruckentspannung']`. Before writing it, confirm the four element names against the real export: `unzip -p var/mastr/Gesamtdatenexport_*.zip EinheitenWind.xml | iconv -f UTF-16 -t UTF-8 | head -c 600`. Counter `generationMatched`.
- Produces: `GenerationUnitRepository::findAllIndexedByNumber(): array<string, GenerationUnit>`, `findOperating(): list<GenerationUnit>`
- Produces: `CityMixProvider::mix(): array{totalKw: float, groups: list<array{key: string, label: string, units: int, kw: ?float, share: ?float, fuels?: list<array{key: string, label: string, units: int}>}>, solarNowKw: ?float, solarNowShareOfCapacity: ?float, minGroup: int, asOf: ?string}`

Migration SQL:

```sql
CREATE TABLE generation_unit (id INT AUTO_INCREMENT NOT NULL, mastr_number VARCHAR(20) NOT NULL, carrier VARCHAR(32) NOT NULL, gross_kw DOUBLE PRECISION NOT NULL, net_kw DOUBLE PRECISION NOT NULL, commissioned_at DATE DEFAULT NULL, decommissioned_at DATE DEFAULT NULL, status VARCHAR(32) NOT NULL, imported_at DATETIME NOT NULL, UNIQUE INDEX uniq_generation_unit_mastr_number (mastr_number), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4
```

**Provider rules:**
- Groups in fixed order: `solar` „Sonne“ (operating PV units, kW as on the dashboard: take count and capacity from the same repository calls as `SummaryProvider`), `hydro` „Wasserkraft“ (`HydroUnitRepository::findOperating()`, sum of `netKw`), `wind` „Wind“ (carrier Wind), `thermal` „Blockheizkraftwerke“ (carriers Biomass, NaturalGas, OtherGas, Other).
- Groups with 0 units are left out.
- A group with fewer than `app.mastr.ticker_min_group` units has `kw: null` and `share: null` and does not count into `totalKw`.
- `share` = kW / `totalKw`, three decimals.
- `thermal.fuels`: units per carrier, only carriers with at least one unit, labels „Erdgas“, „Biomasse“, „andere Gase“, „Sonstige“. Never a power per fuel.
- `solarNowKw` and `asOf` (date of the MaStR export) come from the same sources `SummaryProvider` and `MetaProvider` use; read both classes first and reuse their repository calls instead of copying logic.
- `solarNowShareOfCapacity` = `solarNowKw` / solar kW, three decimals, `null` without a current estimate.

- [ ] **Step 1: Failing tests for mapper, record and extractor**

Extractor test against the fixtures: 5 records (the foreign municipality is skipped), carriers 4 × NaturalGas and 1 × Biomass, one with status Decommissioned, no coordinates in `toArray()`.

- [ ] **Step 2: Implement mapper, record, extractor, result, command; tests pass**

- [ ] **Step 3: Entity, repository, migration, importer — tests first**

Importer tests:
- a payload with `generationUnits` creates, updates and removes rows like `hydroUnits`
- **Review Focus 4:** a payload without the key leaves existing `generation_unit` rows untouched
- `"generationUnits": "x"` is rejected with `"generationUnits" must be a list.`

- [ ] **Step 4: Provider and endpoint — tests first**

```php
public function testSmallGroupsShowOnlyTheirCount(): void    // 2 hydro units → kw null, share null, not in totalKw
public function testFuelsNeverCarryPower(): void             // thermal.fuels entries have exactly key, label, units
public function testDecommissionedUnitsDoNotCount(): void
public function testAnswersWithoutGenerationUnits(): void    // Review Focus 4: empty table → groups solar (+ hydro), 200
public function testSharesSumToOne(): void
```

- [ ] **Step 5: `CityMixCard`**

Heading „Strommix der Stadt“, `StackedBar` over the groups with `kw !== null`, a list with label, count and power (or „zu wenige Anlagen für eine Leistungsangabe“), the fuels line under „Blockheizkraftwerke“ („19 Erdgas, 1 Biomasse“), the sentence „Die Sonne liefert gerade rund X kW, das sind Y % der installierten Solarleistung (geschätzt).“ (omitted when `solarNowKw` is `null`), the note „Für Wasserkraft und Blockheizkraftwerke gibt es keine Live-Werte. Gezeigt ist die installierte Leistung, nicht die Erzeugung.“ and „Stand des Marktstammdatenregisters: TT.MM.JJJJ“. On the home page directly before `HeatPumpCard`; it loads `/api/mix` with its own `useApi` and renders nothing on error. Tests: full data, a small group, missing live value, error.

- [ ] **Step 6: All checks, two commits**

```bash
git commit --no-verify -m "feat(mastr): import biomass, combustion, wind and geothermal units"
git commit --no-verify -m "feat(ui): show the city's generation mix on the home page"
```

---

### Task 6: `/api/now`, CORS, OpenAPI, `/entwickler`, Home Assistant

**Files:**
- Create: `src/Api/NowProvider.php`; modify `src/Controller/Api/OpenDataController.php` (routes `/api/now` cache 300, `/api/openapi.json` cache 3600)
- Create: `src/Api/CorsListener.php`
- Create: `config/openapi.json`, `docs/home-assistant.md`
- Modify: `src/Controller/FrontendController.php` (route `/entwickler`, name `developer`, title `API und Home Assistant – Singoldstrom`)
- Create: `frontend/src/pages/DeveloperPage.tsx` (+ test); modify `App.tsx`, `Footer.tsx` (link „API und Home Assistant“ in the group „Projekt“), `api/types.ts`, `test/fixtures.ts`
- Test: `tests/Functional/Api/NowTest.php`, `tests/Functional/Api/CorsTest.php`, `tests/Functional/Api/OpenApiTest.php`

**Interfaces:**
- Produces: `NowProvider::now(): array{timestamp: string, pvKw: ?float, todayKwh: ?float, todayForecastKwh: ?float, installedKwp: ?float, selfSufficiencyNow: ?float, selfSufficiencyToday: ?float, priceCtKwh: ?float, trafficLight: ?string, attribution: string}`. It calls the existing providers (`SummaryProvider`, and the provider behind `/api/best-times` for price and traffic light of the current quarter hour) and maps their fields; read both first and reuse, compute nothing new. `trafficLight` is one of `green`, `yellow`, `red`, `congestion` or `null` (map from `App\Enum\TrafficLight`).
- Produces: `CorsListener` (`#[AsEventListener(event: KernelEvents::RESPONSE)]`): for main requests with method GET whose path starts with `/api/` and not with `/api/internal`, set `Access-Control-Allow-Origin: *`
- Produces: frontend type `Now` and fixture `now`, used by Tasks 7 and 8

**OpenAPI:** `config/openapi.json`, version 3.1.0, `info.title` „Singoldstrom API“, `servers: [{ "url": "https://singoldstrom.de" }]`. One path item per public GET route under `/api` with `summary` (German), `parameters` where the route has any, and a `200` response with a top-level schema and an `example`. Take parameters, fields and examples from the functional test of each endpoint so that the document describes real answers. `/api/internal/*` is not part of it.

- [ ] **Step 1: Failing tests**

```php
public function testEveryPublicRouteIsDocumented(): void
{
    $documented = array_keys(self::spec()['paths']);
    $routes = [];
    foreach (static::getContainer()->get('router')->getRouteCollection() as $route) {
        $path = $route->getPath();
        if (str_starts_with($path, '/api/') && !str_starts_with($path, '/api/internal')) {
            $routes[] = $path;
        }
    }
    sort($documented);
    sort($routes);
    static::assertSame($routes, $documented);
}

public function testTheSpecIsServed(): void           // GET /api/openapi.json → 200, JSON, openapi starts with "3.1"
public function testPublicApiAllowsAnyOrigin(): void  // GET /api/summary → header "*"
public function testInternalApiDoesNotAllowOtherOrigins(): void   // GET /api/internal/cron/irradiance → no header
public function testPagesDoNotGetTheHeader(): void    // GET / → no header
public function testNowIsFlatAndNullable(): void      // empty database → 200, every key present, values null
public function testNowCarriesTheCurrentValues(): void
```

Route paths with placeholders (`/api/review/{year}`, `/api/data/{name}.csv`) are written in the document exactly as the router prints them.

- [ ] **Step 2: Implement provider, listener, controller routes and the document; tests pass**

- [ ] **Step 3: `DeveloperPage` and `docs/home-assistant.md`**

Page content: intro, the endpoint list rendered from `/api/openapi.json` (path, summary, link), the usage rules from the spec, and the YAML in a `<pre>` with a „Kopieren“ button (`navigator.clipboard.writeText`, guarded when the API is missing). The YAML, identical in the page and in the doc:

```yaml
rest:
  - resource: https://singoldstrom.de/api/now
    scan_interval: 900
    sensor:
      - name: "Singoldstrom PV-Leistung"
        unique_id: singoldstrom_pv_kw
        value_template: "{{ value_json.pvKw }}"
        unit_of_measurement: "kW"
        device_class: power
        state_class: measurement
      - name: "Singoldstrom Erzeugung heute"
        unique_id: singoldstrom_today_kwh
        value_template: "{{ value_json.todayKwh }}"
        unit_of_measurement: "kWh"
        device_class: energy
        state_class: total_increasing
      - name: "Singoldstrom Eigenversorgung"
        unique_id: singoldstrom_self_sufficiency
        value_template: "{{ (value_json.selfSufficiencyNow * 100) | round(0) if value_json.selfSufficiencyNow is not none else none }}"
        unit_of_measurement: "%"
        state_class: measurement
      - name: "Singoldstrom Börsenpreis"
        unique_id: singoldstrom_price
        value_template: "{{ value_json.priceCtKwh }}"
        unit_of_measurement: "ct/kWh"
        state_class: measurement
```

Tests: the page lists paths from the mocked document, shows the YAML, and shows a hint when the document fails to load.

- [ ] **Step 4: All checks, commits**

```bash
git commit --no-verify -m "feat(api): add the compact now endpoint, cors and the openapi document"
git commit --no-verify -m "feat(ui): add the developer page with the home assistant template"
```

---

### Task 7: Widget (`/widget`) and `/einbetten`

**Files:**
- Modify: `src/Controller/FrontendController.php` (routes `/widget` name `widget`, `/einbetten` name `embed`, `/kiosk` name `kiosk`; pass `bare: true` for widget and kiosk), `templates/app.html.twig`, `tests/Functional/FrontendControllerTest.php`
- Create: `frontend/src/lib/bareTheme.ts` (+ test), `frontend/src/pages/WidgetPage.tsx` (+ test), `frontend/src/pages/EmbedPage.tsx` (+ test)
- Modify: `frontend/src/App.tsx`, `frontend/src/main.tsx`, `frontend/src/pages/PrivacyPage.tsx`, `Footer.tsx` (link „Einbetten und Kiosk“ in the group „Projekt“)

**Interfaces:**
- Produces: `themeFromQuery(search: string, prefersDark: boolean): 'light' | 'dark'` in `bareTheme.ts`: `theme=hell` → light, `theme=dunkel` → dark, `auto`, missing or anything else → system
- Produces: `BARE_PATHS = ['/widget', '/kiosk']` exported from `App.tsx`; for these the app renders the page without `PageShell` and `main.tsx` does not register the service worker
- Twig with `bare`: `<meta name="robots" content="noindex">`, no manifest link and no PWA meta tags, and the inline theme script reads the `theme` query parameter instead of `localStorage`

**Behaviour:**
- `WidgetPage`: `useApi<Now>('/api/now', 300000)`. Content as in the spec; values `–` while loading or when `null`; on error „Gerade keine Daten“. The link `https://singoldstrom.de` has `target="_blank" rel="noopener noreferrer"`. The page sets `data-theme` from `themeFromQuery` and follows system changes in `auto`. It never touches `localStorage`. Layout with container query units so it works from 240 × 160 px.
- `EmbedPage` (`/einbetten`, normal shell): preview `<iframe src="/widget?theme=…" title="Sonnenstrom in Schwabmünchen">`, radio group Farbschema (Automatisch, Hell, Dunkel), select Größe (320 × 200, 400 × 240, 100 % × 220), the generated code in a `<pre>` with „Kopieren“, the notice for site owners about the IP address, then the section „Kiosk-Modus“ with the link `/kiosk` and a table of its parameters (`sekunden`, `ansichten`, `theme`).
- `PrivacyPage`: paragraph on the embedded widget (same sentence as on `/einbetten`) and on `/netz` (the server fetches Energy-Charts, visitors' browsers do not).

- [ ] **Step 1: Failing tests**

```tsx
it.each([
  ['?theme=hell', true, 'light'], ['?theme=dunkel', false, 'dark'], ['?theme=auto', true, 'dark'],
  ['', false, 'light'], ['?theme=xyz', true, 'dark'],
])('reads the theme from %s', (search, prefersDark, expected) => {
  expect(themeFromQuery(search, prefersDark)).toBe(expected);
});
it('renders without header and footer', async () => { /* App path="/widget": no banner, no contentinfo, shows kW value */ });
it('does not touch localStorage', async () => {
  // Review Focus 5: storage throws inside a third-party iframe
  vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => { throw new DOMException('denied', 'SecurityError'); });
  vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => { throw new DOMException('denied', 'SecurityError'); });
  mockApi();
  render(<App path="/widget" />);
  expect(await screen.findByText(/erzeugt gerade/)).toBeInTheDocument();
});
it('shows a hint when the data cannot be loaded', async () => { /* mockApi({}, ['/api/now']) → „Gerade keine Daten“ */ });
it('builds the embed code from the chosen options', async () => { /* choose Dunkel and 400 × 240 → code contains theme=dunkel, width="400" */ });
```

Backend: `/widget` and `/kiosk` contain `noindex` and no `manifest.webmanifest`; `/einbetten` has the normal head.

- [ ] **Step 2: Implement; tests pass; all checks; commit**

```bash
git commit --no-verify -m "feat(ui): add the embeddable widget and the embed page"
```

---

### Task 8: Kiosk (`/kiosk`)

**Files:**
- Create: `frontend/src/lib/kioskParams.ts` (+ test)
- Create: `frontend/src/components/kiosk/useRotation.ts` (+ test), `useWakeLock.ts`, `useDailyReload.ts` (+ test), `KioskFooter.tsx`, `slides/NowSlide.tsx`, `CurveSlide.tsx`, `BuildoutSlide.tsx`, `MixSlide.tsx`, `BestTimeSlide.tsx`, `GridSlide.tsx`
- Create: `frontend/src/pages/KioskPage.tsx` (+ test)
- Modify: `frontend/src/App.tsx`, `frontend/src/styles/app.css` (kiosk type scale with `clamp()` and `vw`/`vh`)

**Interfaces:**
- Produces: `SLIDE_KEYS = ['jetzt', 'kurve', 'ausbau', 'mix', 'zeit', 'netz'] as const`, `type SlideKey`
- Produces: `parseKioskParams(search: string): { seconds: number; slides: SlideKey[] }`: `sekunden` as integer clamped to 10–120, default 20 for missing or non-numeric; `ansichten` split by comma, unknown keys dropped, duplicates dropped, order kept, all six when the result is empty
- Produces: `useRotation(count: number, seconds: number): { index: number; paused: boolean; next(): void; previous(): void; toggle(): void }`; `index` is always `< count`, also when `count` shrinks
- Produces: `useDailyReload(hour: number, reload: () => void)`: one timer to the next local `hour:00`

**Behaviour:**
- `KioskPage` loads `/api/summary`, `/api/generation`, `/api/buildout`, `/api/mix`, `/api/best-times`, `/api/grid/mix` with `useApi(url, 300000)` and `/api/grid/frequency` with 30 s only while the slide `netz` is shown (render the frequency part as its own component inside `GridSlide`, so the hook mounts with the slide). Read the dashboard components first and take the same URLs and query parameters they use.
- A slide whose data is missing (loading, error, empty) is removed from the rotation; if none remains: „Daten werden geladen …“.
- `useApi` already keeps old data when a reload fails. The footer shows „Daten von HH:MM Uhr“ from the newest `timestamp` of the summary.
- Keys: space toggles pause, arrow right and left step. Button „Vollbild“ calls `document.documentElement.requestFullscreen()` when available and disappears in fullscreen. The class `cursor-none` is set after 5 s without `mousemove`.
- `useWakeLock`: `navigator.wakeLock?.request('screen')` on mount and again on `visibilitychange` to visible; errors are ignored.
- `useDailyReload(4, () => window.location.reload())`.
- With `prefers-reduced-motion: reduce` there is no fade between slides.
- `KioskFooter`: clock (updates every second), „singoldstrom.de“, „Schätzung · kein offizielles Angebot der Stadt“, dots for the slides with `aria-current` on the active one.
- Slides reuse `DayChart`, `StackedBar`, `FrequencyGauge` and the formatters; numbers use the kiosk type scale.

- [ ] **Step 1: Failing tests for the parameters**

```ts
it.each([
  ['', 20], ['?sekunden=45', 45], ['?sekunden=abc', 20], ['?sekunden=0', 10], ['?sekunden=9999', 120], ['?sekunden=12.7', 12],
])('reads the interval from %s', (search, seconds) => {
  expect(parseKioskParams(search).seconds).toBe(seconds);
});
it('keeps the order and drops unknown and duplicate slides', () => {
  expect(parseKioskParams('?ansichten=netz,foo,jetzt,netz').slides).toEqual(['netz', 'jetzt']);
});
it('falls back to all slides', () => {
  expect(parseKioskParams('?ansichten=foo').slides).toEqual([...SLIDE_KEYS]);
  expect(parseKioskParams('?ansichten=').slides).toEqual([...SLIDE_KEYS]);
});
```

- [ ] **Step 2: Failing tests for rotation and page** (fake timers)

```tsx
it('advances after the interval and wraps around', () => { /* count 3, 20 s: 0 → 1 → 2 → 0 */ });
it('pauses and resumes with the space key', () => {});
it('steps with the arrow keys', () => {});
it('stays in range when the number of slides shrinks', () => { /* rerender with count 1 while index 2 → index 0 */ });
it('shows the first slide and the footer', async () => { /* App path="/kiosk": „erzeugt gerade“, „singoldstrom.de“, no banner */ });
it('skips a slide without data', async () => { /* mockApi({}, ['/api/mix']) → advancing never shows „Strommix der Stadt“ */ });
it('shows only the chosen slides', async () => { /* ?ansichten=ausbau via window.history.replaceState */ });
it('reloads once at 04:00', () => { /* fake time 03:59:30, advance 31 s → reload called once */ });
```

- [ ] **Step 3: Implement; tests pass; all checks; commit**

```bash
git commit --no-verify -m "feat(ui): add the kiosk mode with rotating views"
```

---

### Task 9: Documentation and final checks

**Files:** `docs/PLAN.md`, `docs/DECISIONS.md`, `docs/superpowers/specs/2026-12-20-grid-mix-widget-kiosk-api-design.md`, `frontend/src/components/layout/Footer.tsx` (+ test), `src/Api/MetaProvider.php` (+ test), `frontend/src/pages/MethodologyPage.tsx` (+ test)

- [ ] **Step 1: `docs/PLAN.md`**: new „Phase 12 – Stromnetz, offene API, Widget und Kiosk“ with one ticked line per feature (date 20.12.2026, link to the spec) and an open block „Schritte des Betreibers“ copied from the spec; mark the seven entries in „Ideen für später“ as moved to Phase 12; add the new endpoints to section 6 and the new pages to section 7.
- [ ] **Step 2: `docs/DECISIONS.md`**: the three operator decisions, the iframe choice, the measured delay of the frequency (155 s on 20.12.2026), the real MaStR counts (23 combustion units, 1 biomass, no wind), the protection rule of the city mix, two migrations instead of the one named in the spec. Correct that line in the spec as well.
- [ ] **Step 3: Sources**: footer and `/api/meta` name „Netzfrequenz und Strommix: Energy-Charts / Fraunhofer ISE (CC BY 4.0)“ next to the existing Energy-Charts entry; `/methodik` gets „Strommix der Stadt“ (groups, protection rule, installed power is not generation).
- [ ] **Step 4: Full checks** (block „Checks in the sandbox“), coverage ≥ 80 % in both suites.
- [ ] **Step 5: Commit**

```bash
git commit --no-verify -m "docs: record phase 12 with grid page, city mix, open api, widget and kiosk"
```

- [ ] **Step 6: Final report** in German: what was built, what was checked, what could not be checked here (MariaDB schema validation, Vite build, commitlint, real Energy-Charts `start`/`end` on `/frequency`), and the operator steps.
