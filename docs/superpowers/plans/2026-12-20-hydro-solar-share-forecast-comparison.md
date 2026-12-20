# Wasserkraft im Rückblick, Solaranteil, Prognose Deutschland und Vergleich je Einwohner – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Put hydropower with its annual yield into year review, scenario and CO₂; show the city's solar share next to Germany's; draw Germany's solar and load forecast behind the day curve; compare kWp per inhabitant with Bobingen, Königsbrunn and the Landkreis Augsburg.

**Architecture:** Hydropower gets one shared calculation (`HydroProvider`) used by tile, review and scenario; the scenario simulation in the browser adds a constant band. The solar share is computed from the stored `grid_mix` row and the city's estimate of the same quarter hour, without a new upstream call. The forecast comes from a new Energy-Charts call inside the existing 15-minute cron into a new `grid_forecast` table; the browser normalises each series to its day maximum. The comparison counts PV capacity per municipality key during `app:mastr:extract`, ships the sums in the export JSON and stores them in a new `comparison_capacity` table.

**Tech Stack:** Symfony 8, PHP 8.5, Doctrine, MariaDB; React 19, TypeScript strict, Tailwind 4, Recharts, Vitest; PHPUnit 13, Mago.

**Spec:** `docs/superpowers/specs/2026-12-20-hydro-solar-share-forecast-comparison-design.md`

## Global Constraints

- UI and docs in German; code, identifiers and commits in English. Conventional Commits, allowed scopes only (`api`, `import`, `mastr`, `charging`, `estimation`, `frontend`, `ui`, `docker`, `deploy`, `deps`), no `Co-Authored-By`.
- No cookies, no tracking, no third-party scripts, no external fonts. The browser only talks to singoldstrom.de. The legend state of the day curve is not stored anywhere.
- No new Composer or npm packages. No `any` in the frontend.
- No personal data. For neighbouring municipalities and the Landkreis only sums are stored, never a unit, operator or address.
- New thresholds and assumptions go into `config/packages/singoldstrom.yaml` and onto `/methodik`.
- External HTTP calls are always mocked in tests. Fixtures in `tests/Fixtures/energy-charts/`.
- Migrations are written for MariaDB (`abortIf` on other platforms, like `Version20261220400000`). Last used version: `Version20261220600000`. This plan uses `Version20261220700000` (`grid_forecast`) and `Version20261220800000` (`comparison_capacity`); check `ls src/Migrations` before creating each.
- Timestamps are stored as UTC wall time in zone-less `DATETIME` columns; local days are Europe/Berlin via `App\Api\LocalTime`.
- New public endpoints appear in `/api/openapi.json` and on `/entwickler` (find the document with `grep -rln "api/hydro" src config public frontend/src`).
- Coverage stays at 80 % or more in backend and frontend.
- Hydropower stays out of: live values, self-sufficiency, records, "Heute bisher" and "Dieses Jahr" CO₂, best times, widget, kiosk, `/api/now`.

## Checks in the sandbox

The sandbox has no Docker and shares the project directory with the Mac. The git hooks cannot pass here; run the equivalents by hand and commit with `--no-verify`:

```bash
# Backend
vendor/bin/mago lint && vendor/bin/mago fmt --check && vendor/bin/mago analyze
rm -f /tmp/singold_test.db; DATABASE_URL="sqlite:////tmp/singold_test.db" php bin/phpunit; rm -f /tmp/singold_test.db

# Frontend: Linux copy under /tmp, native bindings in /tmp/nb (never write node_modules or helpers into the project)
D=/tmp/singold-fe; rsync -a --delete --exclude coverage frontend/ $D/
(cd $D && /tmp/nb/node_modules/@typescript/typescript-linux-arm64/lib/tsc --noEmit -p tsconfig.json \
  && NODE_PATH=/tmp/nb/node_modules npx vitest run --coverage)
```

If `/tmp/nb` is missing, install the Linux bindings named in the error messages with `npm i --prefix /tmp/nb --force --no-save <package>` (rolldown, lightningcss, tailwind oxide, `@typescript/typescript-linux-arm64`). Commitlint: `make LOCAL=1 commitlint MSG=<file>` in a `/tmp` copy with `git init`.

Not checkable here and to be named in the final report: `doctrine:schema:validate` against MariaDB (both migrations), the real answer of `/public_power_forecast`.

## Review Focus

1. **The load forecast arrives on another time grid than the solar forecast (hourly instead of 15 minutes), or one series is all `null` or all 0.** The rows merge by "HH:MM", lines connect across gaps, a series without a positive maximum is left out and the day curve looks as before. Tests in Task 6 (including a DST day).
2. **`/public_power_forecast` answers in another shape, with 429, or only one of the two series fails.** The cron response does not change, the working series is stored, the status entry turns red by age. Tests in Task 5.
3. **Night and missing load.** City and Germany both below 1 %: the sentence is hidden. `loadMw` `null` or 0, or no estimate for that quarter hour: no division by zero, all fields `null`. Tests in Tasks 3 and 4.
4. **An export JSON without `comparison`, an area without row, population 0, fewer than two areas.** The import leaves `comparison_capacity` alone; the API skips the area; the card is hidden. Tests in Tasks 8 and 9.
5. **Hydropower edge dates.** A unit without commissioning date counts; a unit decommissioned after the review year counts for that year; a unit commissioned later does not; no hydropower unit at all: `hydro` is `null`, `hydroKw` is 0 and the simulation result equals today's. Tests in Tasks 1 and 2.

---

### Task 0: Baseline

- [ ] **Step 1:** Run both check blocks above on the unchanged tree. Expected: all green. Note the coverage figures. If the frontend block fails for missing bindings, fix `/tmp/nb` first.

---

### Task 1: Hydropower backend (cut-off day, review, tile CO₂, scenario)

**Files:**
- Modify: `src/Repository/HydroUnitRepository.php`, `src/Hydro/HydroProvider.php`, `src/Review/ReviewProvider.php`, `src/Api/ScenarioProvider.php`
- Modify: the OpenAPI document (new fields of `/api/hydro`, `/api/review/{year}`, `/api/scenario` if they are described there)
- Test: `tests/Unit/Hydro/HydroProviderTest.php`, `tests/Functional/Api/HydroApiTest.php`, `tests/Functional/Api/ReviewApiTest.php`, the scenario API test (find with `grep -rln "api/scenario" tests`)

**Interfaces:**
- Produces: `HydroUnitRepository::findOperatingOn(DateTimeImmutable $day): list<HydroUnit>`. Rule, applied in PHP over `findAll()` (six rows): status `Planned` never counts; `commissionedAt` is `null` or `<= $day`; `decommissionedAt` is `null` or `> $day`; a unit with status `Decommissioned` or `TemporarilyDecommissioned` and no `decommissionedAt` does not count.
- Produces: `HydroProvider::figures(list<HydroUnit> $units): array{units: int, capacityKw: float, annualMwh: float}` (public, pure; unrounded `annualMwh` internally, rounded as today in the output)
- Produces: `HydroProvider::onDay(DateTimeImmutable $day): array{units: int, capacityKw: float, annualMwh: float, fullLoadHours: int}|null` (`null` without units)
- Produces: `HydroProvider::meanKw(): float` = annual kWh of today's operating units ÷ 8760, rounded to 1 decimal, `0.0` without units
- Changes: `HydroProvider::hydro()` gets `co2Tonnes: ?float` (`Co2Factor::tonnes(annualMwh * 1000)`, rounded to 0 decimals, `null` without factor). Constructor gains `Co2Factor $co2`.
- Changes: `/api/review/{year}`: `hydro` = `HydroProvider::onDay(31 December of the year, local)`; `co2` becomes `array{tonnes: float, hydroTonnes: ?float, factorYear: int}|null`
- Changes: `/api/scenario`: `current.hydroKw: float`; `assumptions.hydro: array{fullLoadHours: int, source: string, constant: true}|null` (`null` when `hydroKw` is 0.0)

- [ ] **Step 1: Failing tests**

```php
// tests/Unit/Hydro/HydroProviderTest.php
public function testFiguresMultiplyNetCapacityWithFullLoadHours(): void
{
    // two units, 2000 kW and 760 kW net, 4132 h
    $figures = $this->provider->figures([$this->unit(2000.0), $this->unit(760.0)]);
    self::assertSame(['units' => 2, 'capacityKw' => 2760.0, 'annualMwh' => 11404.0], $figures);
}

public function testMeanPowerIsAnnualYieldSpreadOverTheYear(): void
{
    // 2760 kW × 4132 h ÷ 8760 h = 1301.9 kW
    self::assertSame(1301.9, $this->providerWith([$this->unit(2000.0), $this->unit(760.0)])->meanKw());
}

public function testNoUnitsMeanNoBand(): void
{
    self::assertSame(0.0, $this->providerWith([])->meanKw());
    self::assertNull($this->providerWith([])->onDay(new DateTimeImmutable('2025-12-31')));
}
```

Functional (`HydroApiTest`, `ReviewApiTest`), seeding `HydroUnit` rows through the existing helpers of those tests:

```php
public function testReviewCountsUnitsOperatingAtYearEnd(): void
{
    // A: no commissioning date, operating            -> counts
    // B: commissioned 2026-03-01                     -> not in 2025
    // C: decommissioned 2026-06-30, status decomm.   -> counts in 2025
    // D: status decommissioned, no date              -> never
    // E: planned                                     -> never
    $review = $this->getJson('/api/review/2025');
    self::assertSame(2, $review['hydro']['units']);
    self::assertSame(4132, $review['hydro']['fullLoadHours']);
    self::assertArrayHasKey('hydroTonnes', $review['co2']);
    // the sun figures are untouched
    self::assertSame($this->expectedSunMwh, $review['energyMwh']);
}

public function testReviewWithoutHydropower(): void
{
    $review = $this->getJson('/api/review/2025');
    self::assertNull($review['hydro']);
    self::assertNull($review['co2']['hydroTonnes']);
}
```

Scenario test: `current.hydroKw` equals `HydroProvider::meanKw()`; without units `hydroKw === 0.0` and `assumptions.hydro === null`. Hydro API test: `co2Tonnes` = `annualMwh × 400 g/kWh ÷ 1000` in the test config (factor 400).

- [ ] **Step 2: Run, expect failures** (`php bin/phpunit --filter 'Hydro|Review|Scenario'` with the SQLite `DATABASE_URL`)
- [ ] **Step 3: Implement** the interfaces above. `ReviewProvider` gets `HydroProvider` injected; the year-end day is `new DateTimeImmutable(sprintf('%d-12-31', $year), $this->time->zone)`.
- [ ] **Step 4: Run the backend check block, all green**
- [ ] **Step 5: Commit** `feat(api): add hydropower to the year review, the scenario input and the co2 of the tile`

---

### Task 2: Hydropower frontend (simulation band, review line, tile, methodology)

**Files:**
- Modify: `frontend/src/api/types.ts`, `frontend/src/lib/scenario.ts`, `frontend/src/pages/ScenarioPage.tsx`, `frontend/src/pages/ReviewPage.tsx`, `frontend/src/components/dashboard/HydroCard.tsx`, `frontend/src/pages/MethodologyPage.tsx`, `frontend/src/test/fixtures.ts`
- Test: `frontend/src/lib/scenario.test.ts`, `ScenarioPage.test.tsx`, `ReviewPage.test.tsx`, `HydroCard.test.tsx`, `MethodologyPage.test.tsx`

**Interfaces:**
- Consumes: the API fields of Task 1
- Changes: `Hydro.co2Tonnes: number | null`; `Review.hydro: { units: number; capacityKw: number; annualMwh: number; fullLoadHours: number } | null`; `Review.co2: { tonnes: number; hydroTonnes: number | null; factorYear: number } | null`; `Scenario.current.hydroKw: number`; `Scenario.assumptions.hydro: { fullLoadHours: number; source: string; constant: true } | null`
- Changes: `SimulationInput.hydroKw?: number` (default 0); `SimulationResult.hydroMwh: number`

- [ ] **Step 1: Failing tests**

```ts
// scenario.test.ts
it('adds hydropower as a constant band to every hour', () => {
  const base = { year: 2025, pvPerKwp: [0, 0], consumptionKw: [10, 10], kwp: 0, storageKwh: 0, efficiency: 0.9 };
  const result = simulate({ ...base, hydroKw: 4 });
  expect(result.hydroMwh).toBeCloseTo(0.008);
  expect(result.coveredShare).toBeCloseTo(0.4);
  expect(result.balanceShare).toBeCloseTo(0.4);
});

it('is unchanged without hydropower', () => {
  const input = { year: 2025, pvPerKwp: [1, 0], consumptionKw: [5, 5], kwp: 3, storageKwh: 0, efficiency: 0.9 };
  expect(simulate({ ...input, hydroKw: 0 })).toEqual({ ...simulate(input) });
  expect(simulate(input).hydroMwh).toBe(0);
});

it('lets surplus hydropower charge the storage', () => {
  const result = simulate({ year: 2025, pvPerKwp: [0, 0], consumptionKw: [0, 20], kwp: 0, storageKwh: 100, efficiency: 1, hydroKw: 10 });
  // hour 1: 10 kWh stored; hour 2: 10 direct + 10 from storage
  expect(result.coveredShare).toBeCloseTo(1);
});
```

Component tests:
- `ReviewPage`: with `hydro` the text „Wasserkraft: rund 11.404 MWh erwartet“ and „2.760 kW × 4.132 Volllaststunden“ and „keine Monatswerte“ are present; CO₂ sentence shows the sum of `tonnes` and `hydroTonnes` and „davon Wasserkraft“; with `hydro: null` neither the line nor „davon Wasserkraft“.
- `HydroCard`: with `co2Tonnes: 3923` shows „vermeidet rund 3.923 t CO₂ im Jahr (geschätzt)“; with `null` no CO₂ text.
- `ScenarioPage`: both `simulate` calls pass `hydroKw: data.current.hydroKw`; with `hydroKw > 0` the yield line names „Wasserkraft“ and the hint „Wasserkraft ist als gleichmäßiges Band eingerechnet. In Wirklichkeit schwankt sie mit dem Abfluss.“ is shown; with 0 neither.
- `MethodologyPage`: section `#wasserkraft` mentions Rückblick, Gedankenspiel („gleichmäßiges Band“) and CO₂.

- [ ] **Step 2: Run, expect failures**
- [ ] **Step 3: Implement.** In `simulate()`: `const hydro = hydroKw;` `const generation = pv + wind + hydro;` `hydroSum += hydro;` `balanceShare = (pvSum + windSum + hydroSum) / loadSum`. `ReviewPage`: the hydropower line sits in the first card under the best/worst month sentence, with `data-testid="review-hydro"`. Keep `energyMwh`, the equivalents and the month chart on the sun only.
- [ ] **Step 4: Run the frontend check block, all green**
- [ ] **Step 5: Commit** `feat(frontend): show hydropower in the year review, the scenario and the co2 of the tile`

---

### Task 3: Solar share backend (`GET /api/solar-share`)

**Files:**
- Create: `src/Grid/SolarShareProvider.php`
- Modify: `src/Controller/Api/GridController.php`, the OpenAPI document
- Test: `tests/Functional/Api/GridApiTest.php` (extend) or new `tests/Functional/Api/SolarShareApiTest.php`

**Interfaces:**
- Consumes: `GridMixRepository::findLatest()`, `GridMix::$mix['solar']`, `GridMix::$loadMw`, `GenerationEstimateRepository::findBetween($from, $to)`, `ConsumptionEstimator::kw(DateTimeImmutable)`, `%app.grid.mix_max_age_hours%`
- Produces: `SolarShareProvider::share(): array{timestamp: ?string, city: ?array{share: float}, germany: ?array{share: float}, source: string}`; shares rounded to 3 decimals, not capped at 1
- Produces: route `api_solar_share`, public, `max-age=300` with data, `60` without

All three of `timestamp`, `city`, `germany` are `null` when: no row; the row is older than `mix_max_age_hours`; `loadMw` is `null` or `<= 0`; no `generation_estimate` row with the timestamp of the mix row; `ConsumptionEstimator::kw()` throws `RuntimeException` or returns `<= 0`. `source` is always `'Energy-Charts / Fraunhofer ISE (CC BY 4.0), eigene Schätzung'`.

- [ ] **Step 1: Failing tests**

```php
public function testSharesOfTheSameQuarterHour(): void
{
    // mix row 11:45 UTC: solar 12000 MW, load 50000 MW; estimate at 11:45 UTC: 3800 kW
    $share = $this->getJson('/api/solar-share');
    self::assertSame(0.24, $share['germany']['share']);
    self::assertEqualsWithDelta(3800.0 / $this->consumptionKwAt('11:45'), $share['city']['share'], 0.001);
    self::assertStringContainsString('max-age=300', $this->cacheControl());
}

public function testCityShareAboveOneIsNotCapped(): void { /* estimate 50 MW against a few MW of load: share > 1 */ }

#[DataProvider('noData')]
public function testNoData(callable $seed): void
{
    // no row | row 4 h old | loadMw null | loadMw 0.0 | no estimate for that quarter hour
    $share = $this->getJson('/api/solar-share');
    self::assertNull($share['timestamp']);
    self::assertNull($share['city']);
    self::assertNull($share['germany']);
    self::assertStringContainsString('max-age=60', $this->cacheControl());
}
```

- [ ] **Step 2: Run, expect failures**
- [ ] **Step 3: Implement**
- [ ] **Step 4: Backend check block, all green**
- [ ] **Step 5: Commit** `feat(api): add the solar share of the city next to germany's`

---

### Task 4: Solar share in the live tile

**Files:**
- Modify: `frontend/src/api/types.ts` (`SolarShare`), `frontend/src/components/dashboard/LiveTile.tsx`, `frontend/src/pages/HomePage.tsx`, `frontend/src/pages/MethodologyPage.tsx`, `frontend/src/test/fixtures.ts`
- Test: `LiveTile.test.tsx`, `HomePage.test.tsx`, `MethodologyPage.test.tsx`

**Interfaces:**
- Produces: `export interface SolarShare { timestamp: string | null; city: { share: number } | null; germany: { share: number } | null; source: string }`
- Changes: `LiveTile` prop `solarShare?: SolarShare | null`; `HomePage` loads `useApi<SolarShare>('/api/solar-share', POLL_MS)`

Sentence, under the self-sufficiency paragraph, `data-testid="solar-share"`: „Sonne deckt 38 % des Verbrauchs in Schwabmünchen, in Deutschland 24 % (Stand 13:45 Uhr).“ Hidden when the prop is missing, any of the three fields is `null`, or both shares are `< 0.01`.

- [ ] **Step 1: Failing tests:** sentence with both values and the clock time; hidden for `null` fields; hidden at night (`0` and `0.004`); shown when only one is below 1 % (`0.3` and `0.004` → „0 %“ for Germany); `HomePage` still renders the tile when `/api/solar-share` fails. Methodology: section `#stromnetz` or a new paragraph explains both values as generation ÷ consumption.
- [ ] **Step 2: Run, expect failures**
- [ ] **Step 3: Implement**
- [ ] **Step 4: Frontend check block, all green**
- [ ] **Step 5: Commit** `feat(frontend): show the solar share of the city next to germany's`

---

### Task 5: Forecast backend (`grid_forecast`, `GET /api/grid/forecast`)

**Files:**
- Modify: `src/Grid/EnergyChartsGridClient.php`, `src/Controller/Internal/CronController.php`, `src/Controller/Api/GridController.php`, `src/Monitoring/SourceStatus.php`, `config/packages/singoldstrom.yaml`, the OpenAPI document
- Create: `src/Entity/GridForecast.php`, `src/Repository/GridForecastRepository.php`, `src/Migrations/Version20261220700000.php`, `src/Grid/ForecastUpdater.php`, `src/Grid/ForecastProvider.php`
- Create: `tests/Fixtures/energy-charts/public_power_forecast_solar.json`, `public_power_forecast_load.json` (hand-written in the assumed shape: 96 quarter hours of one UTC day for solar with trailing `null`s; 24 hourly steps for load)
- Test: `tests/Unit/Grid/EnergyChartsGridClientTest.php` (extend), `tests/Functional/Grid/ForecastUpdaterTest.php`, `tests/Functional/Api/GridApiTest.php` (extend), the `SourceStatus` test, the cron controller test

**Config:**

```yaml
    # Prognose Deutschland (Energy-Charts /public_power_forecast) als Hintergrund der Tageskurve: Reihen und Prognosetyp.
    # Parameter und Antwortformat sind in der Sandbox nicht gegen die echte API geprüft
    app.grid.forecast_series:
        solar: { production_type: 'solar', forecast_type: 'current' }
        load: { production_type: 'load', forecast_type: 'day-ahead' }
    # Abruf, wenn der letzte älter ist (Minuten); ältere Daten gelten als „keine Daten“ (Stunden)
    app.grid.forecast_refresh_minutes: 60
    app.grid.forecast_max_age_hours: 24
```

**Interfaces:**
- Produces: `EnergyChartsGridClient::FORECAST_PATH = '/public_power_forecast'`, `FORECAST_KEY = 'forecast_values'`; `publicPowerForecast(string $productionType, string $forecastType): array{times: list<int>, values: list<?float>}`; query `country=de`, `production_type`, `forecast_type`; throws `RuntimeException` naming the missing key when `unix_seconds` or `forecast_values` is missing, empty or not an array, or the lengths differ; non-numeric values become `null`
- Produces: entity `GridForecast(DateTimeImmutable $timestamp, DateTimeImmutable $fetchedAt)` with `public private(set) ?float $solarMw`, `?float $loadMw` and `record(?float $solarMw, ?float $loadMw, DateTimeImmutable $at)`: a `null` argument keeps the stored value
- Produces: `GridForecastRepository::findLatestFetchedAt(): ?DateTimeImmutable`, `findIndexedBetween(from, to): array<int, GridForecast>`, `findBetweenOrdered(from, to): list<GridForecast>`, `deleteBefore(DateTimeImmutable): int` (same UTC handling as `GridMixRepository`)
- Produces: `ForecastUpdater::updateIfDue(): string`: `''` when not due; `'forecast updated'`; `'forecast partly failed: load: <message>'` when one series failed and the other was stored; `'forecast failed: <messages>'` when both failed or nothing was stored. Catches `HttpClientException|RuntimeException` per series (this includes `RateLimitedException`). Deletes rows older than 2 days.
- Produces: `ForecastProvider::today(): array{date: string, fetchedAt: ?string, points: list<array{time: string, solarMw: ?float, loadMw: ?float}>, source: string}`: rows of the local day `[today 00:00, tomorrow 00:00)`; `points` empty and `fetchedAt` `null` when the latest fetch is older than `forecast_max_age_hours` or there is none
- Produces: route `api_grid_forecast`, public, `max-age=900` with points, `60` without
- Changes: `CronController::irradiance()` calls `ForecastUpdater::updateIfDue()` in its own `try` after the power mix and logs every result containing `failed` with `LoggerInterface::error`
- Changes: `SourceStatus::sources()` gets an entry after `powerMix`: key `gridForecast`, label `Prognose Deutschland (Energy-Charts)`, level `unknown` without fetch, `red` when the latest fetch is older than `forecast_max_age_hours`, else `green`; `dataUntil` = newest stored timestamp

Migration SQL:

```sql
CREATE TABLE grid_forecast (id INT AUTO_INCREMENT NOT NULL, timestamp DATETIME NOT NULL, fetched_at DATETIME NOT NULL, solar_mw DOUBLE PRECISION DEFAULT NULL, load_mw DOUBLE PRECISION DEFAULT NULL, UNIQUE INDEX uniq_grid_forecast_timestamp (timestamp), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4
```

`down()`: `DROP TABLE grid_forecast`.

- [ ] **Step 1: Failing tests**

```php
// EnergyChartsGridClientTest
public function testForecastReadsTimesAndValues(): void
{
    $client = $this->clientAnswering('public_power_forecast_solar.json', $request);
    $forecast = $client->publicPowerForecast('solar', 'current');
    self::assertCount(96, $forecast['times']);
    self::assertNull($forecast['values'][95]);
    self::assertSame(['country' => 'de', 'production_type' => 'solar', 'forecast_type' => 'current'], $request->query);
}

#[TestWith(['{"unix_seconds":[1,2]}', 'forecast_values'])]
#[TestWith(['{"forecast_values":[1,2]}', 'unix_seconds'])]
#[TestWith(['{"unix_seconds":[1,2],"forecast_values":[1]}', 'length'])]
#[TestWith(['{"unix_seconds":[],"forecast_values":[]}', 'unix_seconds'])]
public function testForecastRejectsAnotherShape(string $body, string $expectedInMessage): void { /* expect RuntimeException containing $expectedInMessage */ }

// ForecastUpdaterTest
public function testStoresBothSeriesOnTheirOwnGrids(): void
{
    // solar: 96 quarter hours, load: 24 hours -> 96 rows, 24 of them with loadMw, solar nulls stay null
}
public function testOneFailingSeriesKeepsTheOther(): void
{
    // load answers HTTP 500 -> 'forecast partly failed: load: …', solar rows stored
}
public function testRateLimitOnBothIsAFailureWithoutRows(): void { /* 429 twice -> 'forecast failed: …', table empty */ }
public function testNotDueWithinTheRefreshWindow(): void { /* second call returns '' and makes no request */ }
public function testASecondFetchKeepsValuesTheNewAnswerLacks(): void { /* null in the new answer does not erase the stored value */ }
public function testDeletesRowsOlderThanTwoDays(): void {}
```

API test: points of the local day only (a row at 22:30 UTC of the previous day in summer belongs to today), ISO times with offset, empty `points` when the fetch is 25 h old. Cron test: with the forecast upstream failing, the response of `/api/internal/cron/irradiance` is unchanged and an error is logged. Status test: the three levels.

- [ ] **Step 2: Run, expect failures**
- [ ] **Step 3: Implement.** `ForecastUpdater::update()` builds `array<int, array{solar: ?float, load: ?float}>` over the union of both time lists, loads existing rows with `findIndexedBetween(min, max + 1)`, upserts, flushes once.
- [ ] **Step 4: Backend check block, all green** (the migration is not validated against MariaDB here; `tests/Unit/Migrations` shows how migrations are covered, follow it)
- [ ] **Step 5: Commit** `feat(api): fetch germany's solar and load forecast and serve it for the day curve`

---

### Task 6: Forecast lines in the day curve

Invoke the `dataviz` skill before writing chart code.

**Files:**
- Modify: `frontend/src/api/types.ts` (`GridForecast`), `frontend/src/components/dashboard/dayChartData.ts`, `frontend/src/components/dashboard/DayChart.tsx`, `frontend/src/pages/HomePage.tsx`, `frontend/src/pages/MethodologyPage.tsx`, `frontend/src/pages/StatusPage.tsx` only if labels are mapped there, `frontend/src/test/fixtures.ts`
- Modify only if no existing token fits: `frontend/src/styles/app.css`, `frontend/src/hooks/useThemeColors.ts`, `docs/DESIGN.md` (two muted line colours on the hero surface, light and dark, contrast ≥ 3:1 against `--sg-hero-chart`)
- Test: `dayChartData.test.ts`, `DayChart.test.tsx`, `HomePage.test.tsx`

**Interfaces:**
- Produces: `export interface GridForecast { date: string; fetchedAt: string | null; points: { time: string; solarMw: number | null; loadMw: number | null }[]; source: string }`
- Changes: `DayRow` gains `germanySolar: number | null` and `germanyLoad: number | null` (0–1, share of the series' day maximum)
- Changes: `buildDayRows(generation: Generation, forecast?: GridForecast | null): DayRow[]`
- Changes: `DayChart` props `{ generation: Generation; forecast?: GridForecast | null }`; `HomePage` loads `useApi<GridForecast>('/api/grid/forecast', POLL_MS)` and passes the data when `status === 'ok'`, else `null`

Behaviour:
- A series is used only if its maximum over the day is `> 0`; otherwise every row keeps `null` for it.
- Second `YAxis` with `yAxisId="share"`, `orientation="right"`, `domain={[0, 1]}`, `ticks={[0, 1]}`, formatter „0 %“ / „100 %“; the existing axis gets `yAxisId="kw"` and every existing series references it.
- Two `Line`s, `strokeWidth={1.25}`, no dots, `connectNulls`, `isAnimationActive={false}`, drawn before the `Area` so they lie behind it.
- Legend: two `<button type="button" aria-pressed>` items „Solar Deutschland“ and „Last Deutschland“ (min. 44 px touch target), default pressed, `useState`; they appear only if the series exists. The existing legend container loses `aria-hidden` for these two buttons only.
- Tooltip lines: „Solar Deutschland: 82 % der Tagesspitze“, „Last Deutschland: 91 % der Tagesspitze“ (hidden series are left out).
- `ChartTable` gets the columns „Solar Deutschland (% der Tagesspitze)“ and „Last Deutschland (% der Tagesspitze)“ when the series exist; the `aria-label` gains „dazu die Prognose für Solarstrom und Last in Deutschland“.
- Under the chart, only with at least one series: „Dünne Linien: Prognose für Deutschland, jeweils im Verhältnis zur eigenen Tagesspitze. Quelle: Energy-Charts.“
- Widget and kiosk do not pass `forecast`.

- [ ] **Step 1: Failing tests**

```ts
// dayChartData.test.ts
it('normalises each German series to its own day maximum', () => {
  const rows = buildDayRows(generation, forecast([
    ['2026-06-20T12:00:00+02:00', 40000, 60000],
    ['2026-06-20T13:00:00+02:00', 50000, 30000],
  ]));
  expect(row(rows, '12:00')).toMatchObject({ germanySolar: 0.8, germanyLoad: 1 });
  expect(row(rows, '13:00')).toMatchObject({ germanySolar: 1, germanyLoad: 0.5 });
});

it('merges an hourly load forecast with quarter-hourly solar values', () => {
  // 12:15 has solar only: germanyLoad stays null, the row exists
});

it('drops a series that is all null or all zero', () => {
  // solarMw 0 all day (winter night fixture) -> germanySolar null in every row, germanyLoad still set
});

it('adds rows for slots the generation does not have and keeps them sorted', () => {});

it('keeps both 02:00 hours apart from index-based merging on the October DST day', () => {
  // two points at 02:00 local (+02:00 and +01:00): one row "02:00", the later value wins, no crash
});

it('equals the old result without forecast', () => {
  expect(buildDayRows(generation).map(({ germanySolar, germanyLoad, ...rest }) => rest)).toEqual(expectedOldRows);
});
```

`DayChart.test.tsx`: without forecast no buttons and no note; with forecast two pressed buttons and the note; clicking „Last Deutschland“ sets `aria-pressed="false"` and removes the column from the table; with a forecast whose solar series is all zero only the load button exists. `HomePage.test.tsx`: a failing `/api/grid/forecast` leaves the day curve rendered.

- [ ] **Step 2: Run, expect failures**
- [ ] **Step 3: Implement**
- [ ] **Step 4: Frontend check block, all green**
- [ ] **Step 5: Commit** `feat(frontend): draw germany's solar and load forecast behind the day curve`

---

### Task 7: Comparison sums in the MaStR extract

**Files:**
- Modify: `config/packages/singoldstrom.yaml`, `src/Mastr/MastrExtractor.php`, `src/Mastr/ExtractResult.php`, `src/Command/MastrExtractCommand.php` (print the sums)
- Create: `src/Mastr/ComparisonAreas.php`, `tests/Fixtures/mastr/EinheitenSolar_3.xml`
- Test: `tests/Unit/Mastr/ComparisonAreasTest.php`, `tests/Unit/Mastr/MastrExtractorTest.php` (extend), the extract command test

**Config:**

```yaml
    # Vergleich „kWp pro Einwohner“. Schlüssel mit acht Stellen = Gemeinde, mit fünf Stellen = Landkreis (Präfix des
    # Gemeindeschlüssels). „own“ markiert die eigene Stadt. Leere Liste = kein Vergleich.
    # Einwohner: Stand 31.12.2025. VORLÄUFIG, vom Betreiber gegen den Bericht A1210C 202500 zu prüfen: Schwabmünchen aus
    # einem Suchtreffer auf den Bericht, die anderen drei aus dem Wikipedia-Artikel „Landkreis Augsburg“
    app.comparison.population_date: '2025-12-31'
    app.comparison.population_source: 'Bayerisches Landesamt für Statistik, Einwohnerzahlen am 31. Dezember 2025 (A1210C 202500)'
    app.comparison.areas:
        - { key: '09772200', name: 'Schwabmünchen', population: 15512, own: true }
        - { key: '09772125', name: 'Bobingen', population: 18108 }
        - { key: '09772163', name: 'Königsbrunn', population: 27847 }
        - { key: '09772', name: 'Landkreis Augsburg', population: 263381 }
```

In `when@test` override `app.comparison.areas` with the same four keys and round populations (10000, 20000, 30000, 250000) so tests do not depend on the provisional figures.

**Interfaces:**
- Produces: `ComparisonAreas` (final readonly, autowired from `%app.comparison.areas%`): `keys(): list<string>`; `mightMatch(string $xml): bool` (`str_contains` for any key); `matching(?string $municipalityKey): list<string>` returning every configured key that equals the Gemeindeschlüssel (8 digits) or is a prefix of it (5 digits); `null` or `''` matches nothing; `all(): list<array{key: string, name: string, population: int, own: bool}>` (`own` defaults to `false`)
- Changes: `ExtractResult::$comparison: array<string, array{kwp: float, units: int}>` (initialised by the extractor with every configured key at zero); `addToComparison(string $key, float $kwp): void`; `toArray()` adds `'comparison' => list<array{key: string, kwp: float, units: int}>` with `kwp` rounded to 1 decimal
- Changes: `MastrExtractor::extractSolar()`: the prefilter becomes a closure that remembers whether the own filter matched and lets a row through if either the own filter or `ComparisonAreas::mightMatch()` matches. For every row let through: if the status counts (`$mapper->status($fields['EinheitBetriebsstatus'] ?? null)->counts()`), add `XmlElementStream::float($fields, 'Bruttoleistung') ?? 0.0` to every key from `matching($fields['Gemeindeschluessel'] ?? null)`. Rows that passed only because of the comparison prefilter skip all existing statistics and the existing matching, so today's `stats` and units stay byte-identical.

`EinheitenSolar_3.xml` (same structure and catalog ids as `EinheitenSolar_1.xml`, no personal fields): Bobingen `09772125` operating 10,0 kWp; Bobingen decommissioned 7,0 kWp; another municipality of the Landkreis `09772999` operating 5,5 kWp; a unit of `09771111` (other Landkreis) operating 99 kWp whose postal code contains no configured key; a unit without `Gemeindeschluessel` whose text contains `09772` elsewhere.

- [ ] **Step 1: Failing tests**

```php
// ComparisonAreasTest
public function testMunicipalityAndDistrictKeys(): void
{
    self::assertSame(['09772125', '09772'], $this->areas->matching('09772125'));
    self::assertSame(['09772'], $this->areas->matching('09772999'));
    self::assertSame([], $this->areas->matching('09771111'));
    self::assertSame([], $this->areas->matching(null));
    self::assertSame([], $this->areas->matching(''));
}

// MastrExtractorTest
public function testCountsOperatingCapacityPerComparisonArea(): void
{
    $result = $this->extractor->extract(self::FIXTURES);
    $own = $this->operatingKwpByKeyOnly($result); // units of 09772200 matched by key, operating
    self::assertSame(['kwp' => 10.0, 'units' => 1], $result->comparison['09772125']);
    self::assertEqualsWithDelta($own['kwp'] + 10.0 + 5.5, $result->comparison['09772']['kwp'], 0.001);
    self::assertSame(['kwp' => 0.0, 'units' => 0], $result->comparison['09772163']);
}

public function testComparisonRowsDoNotTouchUnitsAndStatistics(): void
{
    // stats and pvUnits equal the values the existing assertions expect; no unit of Bobingen in pvUnits
}
```

Also: with an empty `app.comparison.areas` the result has `comparison === []` and the prefilter behaves as before.

- [ ] **Step 2: Run, expect failures**
- [ ] **Step 3: Implement**
- [ ] **Step 4: Backend check block, all green**
- [ ] **Step 5: Commit** `feat(mastr): count pv capacity of neighbouring municipalities and the district`

---

### Task 8: Comparison import and `GET /api/comparison`

**Files:**
- Create: `src/Entity/ComparisonCapacity.php`, `src/Repository/ComparisonCapacityRepository.php`, `src/Migrations/Version20261220800000.php`, `src/Import/ComparisonImporter.php`, `src/Api/ComparisonProvider.php`, `src/Controller/Api/ComparisonController.php`
- Modify: `src/Import/MastrImporter.php`, the OpenAPI document
- Test: `tests/Functional/Api/ComparisonApiTest.php`, the MaStR import functional test (find with `grep -rln MastrImporter tests`), `tests/Unit/Api/ComparisonProviderTest.php`

**Interfaces:**
- Consumes: payload key `comparison` from Task 7, `ComparisonAreas::all()`
- Produces: entity `ComparisonCapacity(string $areaKey, float $kwp, int $units, DateTimeImmutable $importedAt)`, table `comparison_capacity`, unique `area_key`
- Produces: `ComparisonImporter::parse(array $payload): ?array` (`list<array{key: string, kwp: float, units: int}>`; `null` when the key `comparison` is absent; `ImportRejectedException` when it is not a list or a row lacks a string `key`, a numeric non-negative `kwp` or an int non-negative `units`); `store(?array $rows): void` replaces all rows in one transaction, does nothing for `null`
- Changes: `MastrImporter::import()` calls `parse()` next to the hydropower parse (before the plausibility check, so a bad payload rejects the whole import) and `store()` after the generation units
- Produces: `ComparisonProvider::comparison(): array{areas: list<array{name: string, own: bool, kwp: float, units: int, population: int, kwpPerCapita: float}>, populationDate: string, populationSource: string, importedAt: ?string}`; areas in config order; an area without row or with `population <= 0` is skipped; `kwpPerCapita` rounded to 2 decimals; `importedAt` = newest `importedAt` of the rows or `null`
- Produces: route `api_comparison` (`GET /api/comparison`), `#[Cache(maxage: 3600, public: true)]`, `JSON_PRESERVE_ZERO_FRACTION` like `HydroController`

Migration SQL:

```sql
CREATE TABLE comparison_capacity (id INT AUTO_INCREMENT NOT NULL, area_key VARCHAR(8) NOT NULL, kwp DOUBLE PRECISION NOT NULL, units INT NOT NULL, imported_at DATETIME NOT NULL, UNIQUE INDEX uniq_comparison_capacity_area_key (area_key), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4
```

- [ ] **Step 1: Failing tests**

```php
public function testKwpPerCapitaInConfigOrder(): void
{
    // rows: 09772200 20000 kWp, 09772125 30000 kWp, 09772 400000 kWp; no row for Königsbrunn
    $data = $this->getJson('/api/comparison');
    self::assertSame(['Schwabmünchen', 'Bobingen', 'Landkreis Augsburg'], array_column($data['areas'], 'name'));
    self::assertSame(2.0, $data['areas'][0]['kwpPerCapita']);   // 20000 / 10000
    self::assertTrue($data['areas'][0]['own']);
    self::assertSame(1.5, $data['areas'][1]['kwpPerCapita']);   // 30000 / 20000
    self::assertSame('2025-12-31', $data['populationDate']);
}

public function testEmptyBeforeTheFirstImport(): void
{
    $data = $this->getJson('/api/comparison');
    self::assertSame([], $data['areas']);
    self::assertNull($data['importedAt']);
}

// import
public function testImportWithoutComparisonLeavesTheTableAlone(): void {}   // tests/Fixtures/mastr/mastr-schwabmuenchen.json stays without the key
public function testImportReplacesAllComparisonRows(): void {}              // a key missing in the new payload disappears
public function testImportRejectsABrokenComparisonAndStoresNothing(): void {} // 'comparison' => 'x', [['key' => 1]], negative kwp: run failed, PV units unchanged
```

Unit test of the provider: population 0 skipped.

- [ ] **Step 2: Run, expect failures**
- [ ] **Step 3: Implement**
- [ ] **Step 4: Backend check block, all green**
- [ ] **Step 5: Commit** `feat(api): import the comparison sums and serve kwp per inhabitant`

---

### Task 9: Card „Sonnenstrom pro Kopf“

Invoke the `dataviz` skill before writing chart code.

**Files:**
- Create: `frontend/src/components/dashboard/ComparisonCard.tsx`, `ComparisonCard.test.tsx`
- Modify: `frontend/src/api/types.ts` (`Comparison`), `frontend/src/pages/HomePage.tsx` (directly after the buildout chart), `frontend/src/pages/MethodologyPage.tsx` (new section `id="vergleich"`), `frontend/src/pages/DeveloperPage.tsx` if endpoints are listed there by hand, `frontend/src/test/fixtures.ts`
- Test: `ComparisonCard.test.tsx`, `HomePage.test.tsx`, `MethodologyPage.test.tsx`

**Interfaces:**
- Produces: `export interface Comparison { areas: { name: string; own: boolean; kwp: number; units: number; population: number; kwpPerCapita: number }[]; populationDate: string; populationSource: string; importedAt: string | null }`
- Produces: `ComparisonCard({ data }: { data: Comparison })`, returns `null` for fewer than two areas

Card: heading „Sonnenstrom pro Kopf“, link „So rechnen wir“ to `/methodik#vergleich`. One row per area, sorted by `kwpPerCapita` descending: name, a horizontal bar (plain `div`, width = value ÷ largest value, no Recharts), value „2,01 kWp“ at the bar. The own city uses the accent colour and bold name, the others the neutral bar colour from `docs/DESIGN.md`; the distinction must not rely on colour alone: the own row also has a bold name and `aria-current="true"`. Below: „Installierte Solarleistung laut Marktstammdatenregister (Stand 17.12.2026) je Einwohner (Stand 31.12.2025, Bayerisches Landesamt für Statistik). Der Landkreis enthält die drei Städte.“ with the dates formatted from the data; the MaStR date is left out when `importedAt` is `null`. `ChartTable` with the columns Gebiet, kWp je Einwohner, Solarleistung (kWp), Einwohner.

- [ ] **Step 1: Failing tests:** four areas sorted descending with formatted values; the own row has `aria-current`; one area or none renders nothing; `importedAt: null` omits the MaStR date; the widest bar has `width: 100%`; `HomePage` shows no card when `/api/comparison` fails or has no areas; methodology section names the source, the cut-off date, that Schwabmünchen is counted by key only and may differ slightly from the total on the start page, and that the Landkreis includes the three towns.
- [ ] **Step 2: Run, expect failures**
- [ ] **Step 3: Implement**
- [ ] **Step 4: Frontend check block, all green**
- [ ] **Step 5: Commit** `feat(frontend): compare kwp per inhabitant with the neighbours`

---

### Task 10: Real data, browser check, documentation

**Files:**
- Modify: `docs/PLAN.md`, `docs/DECISIONS.md`, the spec (section „Abweichungen bei der Umsetzung“ if anything deviated; already known: the comparison rows are stored by their own importer in their own transaction, like hydropower and generation units, not inside the PV transaction)

- [ ] **Step 1: Real extract.** Follow the memory note `sandbox-shares-project-dir`: unzip the needed XML files from `var/mastr/Gesamtdatenexport_*.zip` into an empty `/tmp` directory, run `app:mastr:extract` from a `/tmp` copy of the app. Record the four sums (kWp, units) and kWp per inhabitant. Plausibility: Schwabmünchen by key within 1 % of the operating kWp of the normal extract; Landkreis larger than the three towns together. If the zip is absent, say so and skip.
- [ ] **Step 2: Browser check** in the `/tmp/sgapp` copy with SQLite (same memory note): import the JSON from Step 1, seed synthetic `grid_mix` and `grid_forecast` rows (Energy-Charts is unreachable; say so in the report). Screenshots, light and dark, desktop and 390 px wide, into `var/screenshots/`: live tile with the solar share, day curve with both lines and with one line switched off, year review with the hydropower line, scenario with the hint, hydropower tile with CO₂, comparison card. Check keyboard focus on the two legend buttons.
- [ ] **Step 3: `docs/PLAN.md`:** tick the Phase 9 item; remove the three built ideas from section 9 and add them to its „Umgesetzt … und hier gestrichen“ line; add a block „Schritte des Betreibers“ with the list from the spec (population figures against A1210C 202500, both migrations, MaStR import, the two `curl` calls for `/public_power_forecast`, licence of that endpoint, what to look at).
- [ ] **Step 4: `docs/DECISIONS.md`:** the four decisions of the operator of 20.12.2026 with reasons, the unverified forecast endpoint, the provisional population figures and where they come from, the real sums from Step 1.
- [ ] **Step 5: Full checks:** both check blocks, the Vite build in the Linux copy, commitlint over the new commits.
- [ ] **Step 6: Commit** `docs: record hydropower in the review, solar share, forecast and comparison`
