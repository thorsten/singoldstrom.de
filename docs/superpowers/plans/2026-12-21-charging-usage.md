# Ladesäulen: Auslastung, Review-Punkte, Ad-hoc-Preis – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Publish averaged utilisation and availability per charging station, show the ad hoc price per charge point,
and fix the six review findings of 2026-12-21.

**Architecture:** The charging cron condenses the status history once a day into `charging_usage_hour`; a provider
averages it for `GET /api/charging-usage`. Tariffs are extracted in GitHub Actions (throttled paging through the
OCPDB), posted to an internal import endpoint, stored in `charge_point_tariff` and delivered inside
`/api/charging-stations`. The review findings are small changes in the existing live updater, matcher, provider and
list component.

**Tech Stack:** Symfony 8, PHP 8.5, Doctrine ORM, MariaDB (tests on SQLite in the sandbox), PHPUnit 13, React 19,
TypeScript strict, Tailwind 4, Recharts, Vitest.

**Spec:** `docs/superpowers/specs/2026-12-21-charging-usage-design.md`

## Global Constraints

- UI and docs in German; code, identifiers and commits in English. Conventional Commits, scopes only from
  `CLAUDE.md` (`charging`, `frontend`, `api`, `import`, `deploy`, …), no `Co-Authored-By`.
- No `any` in the frontend. No cookies, no third-party requests. External HTTP always mocked in tests.
- Coverage ≥ 80 % in backend and frontend.
- Published figures only as averages over at least `app.charging.usage_min_days` (14) days; nothing for stations with
  `origin: live`; no history of single charge points.
- Timestamps in the database are UTC wall time in zone-less DATETIME columns; local time is Europe/Berlin
  (`App\Api\LocalTime`).
- Migrations are written for MariaDB by hand (`abortIf` on other platforms), one migration `Version20261221200000`
  for both new tables; every `CREATE TABLE` gets a line in `tests/Unit/Migrations/MigrationsTest.php`.
- Internal endpoints stay behind the token firewall (`/api/internal/*`, `IMPORT_TOKEN`).
- Sandbox: no Docker. Backend tests with
  `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php bin/phpunit`; Mago with `vendor/bin/mago lint`,
  `format --check`, `analyze`; frontend checks in a Linux copy under `/tmp` (see memory
  `sandbox-shares-project-dir`). Never create `.env*.local` in the project. Commits with `--no-verify` after the
  manual checks; the final report names what could not run (migration against MariaDB).

## Review Focus

1. A charge point that changes its register station between aggregation days (matcher result differs): its seconds go
   to the station of the aggregation day; no double count, no crash. Test in Task 3.
2. Status history with two rows at the same `changed_at` (old data from before the fix): order by `id`, the later row
   wins, zero-length segment adds nothing. Test in Task 2.
3. Cron did not run for several days: `aggregatePending` catches up at most 14 days per run and continues on the next
   run; the live update itself is not slowed down beyond that. Test in Task 3.
4. Tariff payload names an EVSE id we do not know (point dropped after 30 days): stored anyway, never delivered,
   no error. Test in Task 9.
5. `/api/charging-usage` fails or is slow in the browser: the page with map and list still renders, the card is left
   out. Test in Task 6.

---

## File Structure

Backend, new:
- `src/Entity/ChargingUsageHour.php`, `src/Repository/ChargingUsageHourRepository.php`
- `src/Charging/Usage/UsageIntervals.php` – pure: status changes of one point → seconds per local hour
- `src/Charging/Usage/ChargingUsageAggregator.php` – pending days → rows
- `src/Api/ChargingUsageProvider.php` – averages for the API
- `src/Entity/ChargePointTariff.php`, `src/Repository/ChargePointTariffRepository.php`
- `src/Charging/Tariff/TariffRecord.php` – one tariff per EVSE (value object, `fromArray`/`toArray`)
- `src/Charging/Tariff/OcpiTariffParser.php` – pure: OCPI tariff JSON → price fields
- `src/Charging/Tariff/ChargingTariffExtractor.php` – throttled paging (GitHub Actions only)
- `src/Command/ChargingTariffExtractCommand.php`
- `src/Import/ChargingTariffImporter.php`
- `src/Migrations/Version20261221200000.php`
- `.github/workflows/import-ladetarife.yml`

Backend, modified: `ChargingLiveUpdater`, `ChargingLiveClient`, `StationMatcher`, `OcpiLocationParser` (none needed
for `uid`: the extractor reads it itself), `ChargePointStatusChangeRepository`, `ChargingProvider`,
`DashboardController`, `ImportController`, `ImportType`, `SourceStatus`, `config/packages/singoldstrom.yaml`.

Frontend, new: `components/charging/ChargingUsageCard.tsx` (+ test), `components/charging/usageText.ts` (+ test),
`components/charging/priceText.ts` (+ test). Modified: `api/types.ts`, `pages/ChargingPage.tsx`,
`components/charging/ChargingSection.tsx`, `StationDetails.tsx`, `StationMap.tsx` (passes usage through),
`pages/MethodologyPage.tsx`, `pages/StatusPage.tsx`.

Docs: `docs/PLAN.md`, `docs/DECISIONS.md`, `docs/DEPLOYMENT.md`.

---

### Task 1: Review findings in the live updater and matcher

**Files:**
- Modify: `src/Charging/Live/ChargingLiveUpdater.php`, `src/Charging/Live/ChargingLiveClient.php`,
  `src/Charging/Live/StationMatcher.php`, `src/Api/ChargingProvider.php`
- Test: `tests/Functional/Charging/ChargingLiveUpdaterTest.php`, `tests/Unit/Charging/StationMatcherTest.php`,
  `tests/Unit/Charging/ChargingLiveClientTest.php`, `tests/Functional/Api/` (existing charging stations test)

**Interfaces:**
- Produces: `StationMatcher::match()` returns `null` when every candidate station already has
  `chargePointCount` assigned points (only when `$assigned` is passed; signature unchanged).
  `ChargingLiveUpdater::changedAt(?ChargePointLive $row, LiveChargePoint $point, DateTimeImmutable $now): DateTimeImmutable`
  (private static).

- [ ] **Step 1: Failing tests**
  - Updater, status time: known point fetched at 11:00 with status free; next run at 11:10 delivers `occupied` with
    `last_updated` 09:00 (before our last fetch) → new history row has `changedAt` 11:10. Same with `last_updated`
    11:05 → 11:05. `last_updated` in the future (12:00) → 11:10. New point → `changedAt` = fetch time (adjust the
    existing assertion `'2026-12-17 10:30:00'` in `testStoresAndMatchesPoints` to `'2026-12-17 11:00:00'`).
  - Updater, duplicates: a page with the same `evse_id` twice (`AVAILABLE` with `last_updated` 10:00, `CHARGING`
    with 10:30) → one live row with `occupied`, one history row, `rowCount` counts the point once.
  - Updater, database error: replace `ChargePointStatusChangeRepository` in the container by a subclass whose
    `deleteBefore()` throws `Doctrine\DBAL\Exception\ConnectionLost` (or the simplest constructible
    `Doctrine\DBAL\Exception`) → `update()` returns a run with `ImportStatus::Failed`, message starts with
    `Database: `, and a row for it exists in `import_run`.
  - Matcher: station with `chargePointCount` 2 and `$assigned = [id => 2]`, a third point 10 m away, no other station
    → `null`. Without `$assigned` (default `[]`) and count 0 assigned → the station.
  - Client: every request carries `max_duration` 45.0 (assert on the options the `MockHttpClient` callback receives).
  - Provider `withoutHouseNumber` via `/api/charging-stations`: live-only point with street `12 Lindenweg` →
    `Lindenweg`; `Lindenweg 7a` → `Lindenweg`; `Lindenweg 7-9` → `Lindenweg`; `86830` → `''`;
    `Straße des 17. Juni 5` → `Straße des 17. Juni`.

- [ ] **Step 2: Run, expect failures**

Run: `DATABASE_URL='sqlite:///%kernel.project_dir%/var/test.db' php bin/phpunit tests/Functional/Charging tests/Unit/Charging tests/Functional/Api`

- [ ] **Step 3: Implement**

`ChargingLiveUpdater`:

```php
/** The reported time only if it lies after our last fetch of this point and not in the future */
private static function changedAt(?ChargePointLive $row, LiveChargePoint $point, DateTimeImmutable $now): DateTimeImmutable
{
    $since = $point->statusSince;
    if (null === $row || null === $since || $since <= $row->fetchedAt || $since > $now) {
        return $now;
    }

    return $since;
}

/**
 * @param list<LiveChargePoint> $points
 *
 * @return list<LiveChargePoint> one per EVSE id; the one with the latest status time wins, the first on a tie
 */
private static function unique(array $points): array
{
    $byId = [];
    foreach ($points as $point) {
        $kept = $byId[$point->evseId] ?? null;
        if (null === $kept || ($point->statusSince ?? null) > ($kept->statusSince ?? null)) {
            $byId[$point->evseId] = $point;
        }
    }

    return array_values($byId);
}
```

In `update()`: `$points = self::unique($result['points']);` and use `$points` for store, count and message. Wrap
`store()` + `cleanUp()`:

```php
try {
    $unmatched = $this->store($points, $now);
    $this->cleanUp($now, $staleBefore);
} catch (DbalException|ORMException $exception) {
    $this->registry->resetManager();
    $this->logger->error('Charging live update failed: {message}', ['message' => $exception->getMessage()]);
    $failed = new ImportRun(ImportType::ChargingLive, $now);
    $failed->fail('Database: ' . $exception->getMessage(), $now);
    $this->importRuns->save($failed);

    return $failed;
}
```

(`Doctrine\DBAL\Exception as DbalException`, `Doctrine\ORM\Exception\ORMException`, inject
`Doctrine\Persistence\ManagerRegistry $registry`; a fresh `ImportRun` because the first one belonged to the closed
manager.) In `store()` the history row uses `self::changedAt($row, $point, $now)`.

`ChargingLiveClient::page()`: add `'max_duration' => self::MAX_DURATION_S` with
`private const float MAX_DURATION_S = 45.0;`.

`StationMatcher::match()`: track whether the caller passed capacity (`[] !== $assigned` is not enough on the first
point, so add a nullable parameter default: change the parameter to `?array $assigned = null`; the updater passes its
array, tests without it pass nothing). When `$assigned` is not null: candidates with
`($assigned[$id] ?? 0) >= chargePointCount` are removed after ranking (both in the near and in the same-address
list); no candidate left → `null`. The existing "fitting kind with a free point" preference stays; its last line
becomes `return ($fitting[0] ?? $nearest)->externalId;` on the already filtered list.

`ChargingProvider::withoutHouseNumber()`:

```php
/** "Lindenweg 7a", "12 Lindenweg", "Lindenweg 7-9" → "Lindenweg"; only a number → "" */
private static function withoutHouseNumber(string $street): string
{
    $number = '\d+\s?[a-zA-Z]?(?:\s?[-\/]\s?\d+\s?[a-zA-Z]?)?';
    $street = (string) preg_replace('/^\s*' . $number . '[\s,]+(?=\p{L})/u', '', $street);
    $street = (string) preg_replace('/[\s,]+' . $number . '\s*$/u', '', $street);

    return 1 === preg_match('/^\s*' . $number . '\s*$/u', $street) ? '' : trim($street);
}
```

- [ ] **Step 4: Run tests, Mago** – all green.
- [ ] **Step 5: Commit** – `fix(charging): harden the live update against stale times, duplicates and database errors`
  and `fix(charging): cap live points per register station and strip house numbers on both ends` (two commits).

### Task 2: `UsageIntervals`

**Files:**
- Create: `src/Charging/Usage/UsageIntervals.php`
- Test: `tests/Unit/Charging/UsageIntervalsTest.php`

**Interfaces:**
- Produces:

```php
/**
 * @param list<array{status: ChargePointStatus, at: DateTimeImmutable}> $changes ascending, UTC; may start before the day
 * @param DateTimeImmutable $dayStart local midnight as an instant, $dayEnd the next local midnight
 *
 * @return array<int, array{available: int, occupied: int, outOfService: int}> keyed by local hour 0–23, hours without seconds left out
 */
public static function perHour(array $changes, DateTimeImmutable $dayStart, DateTimeImmutable $dayEnd, DateTimeZone $zone): array
```

- [ ] **Step 1: Failing tests** (zone Europe/Berlin, day 2026-12-22, i.e. 2026-12-21 23:00 UTC – 2026-12-22 23:00 UTC)
  - No changes → `[]`.
  - One change `available` on 2026-12-20 → 24 hours each `available: 3600`.
  - `available` before the day, `occupied` at 08:20 local, `available` at 09:10 local → hour 8:
    `available 1200, occupied 2400`; hour 9: `occupied 600, available 3000`; hour 7: `available 3600`.
  - First change at 10:30 local (`outOfService`), nothing before → hours 0–9 absent, hour 10: `outOfService 1800`.
  - `unknown` from 12:00 to 14:00 local → hours 12 and 13 absent.
  - Two changes at the same instant (free then occupied) → occupied counts from there, no negative seconds.
  - 2027-03-28 (23 hours): `available` all day → hour 2 absent, sum 82800.
  - 2027-10-31 (25 hours): `available` all day → hour 2 has 7200, sum 90000.

- [ ] **Step 2: Run** – `php bin/phpunit tests/Unit/Charging/UsageIntervalsTest.php`, fails (class missing).

- [ ] **Step 3: Implement**

```php
public static function perHour(array $changes, DateTimeImmutable $dayStart, DateTimeImmutable $dayEnd, DateTimeZone $zone): array
{
    $hours = [];
    $count = count($changes);
    foreach ($changes as $index => $change) {
        $from = max($change['at'], $dayStart);
        $to = min($index + 1 < $count ? $changes[$index + 1]['at'] : $dayEnd, $dayEnd);
        if ($from >= $to || ChargePointStatus::Unknown === $change['status']) {
            continue;
        }
        $key = match ($change['status']) {
            ChargePointStatus::Available => 'available',
            ChargePointStatus::Occupied => 'occupied',
            default => 'outOfService',
        };
        for ($cursor = $from; $cursor < $to; $cursor = $next) {
            // Next full hour as an instant: correct on days with 23 or 25 hours and for zones with :30 offsets
            $seconds = $cursor->getTimestamp();
            $next = min($to, new DateTimeImmutable('@' . ($seconds - ($seconds % 3600) + 3600)));
            $hour = (int) $cursor->setTimezone($zone)->format('G');
            $hours[$hour] ??= ['available' => 0, 'occupied' => 0, 'outOfService' => 0];
            $hours[$hour][$key] += $next->getTimestamp() - $cursor->getTimestamp();
        }
    }
    ksort($hours);

    return $hours;
}
```

- [ ] **Step 4: Run** – green. **Step 5: Commit** – `feat(charging): split status history into seconds per local hour`

### Task 3: Storage and aggregation

**Files:**
- Create: `src/Entity/ChargingUsageHour.php`, `src/Repository/ChargingUsageHourRepository.php`,
  `src/Charging/Usage/ChargingUsageAggregator.php`, `src/Migrations/Version20261221200000.php`
- Modify: `src/Repository/ChargePointStatusChangeRepository.php`, `src/Charging/Live/ChargingLiveUpdater.php`,
  `tests/Unit/Migrations/MigrationsTest.php`
- Test: `tests/Functional/Charging/ChargingUsageAggregatorTest.php`,
  `tests/Functional/Charging/ChargingLiveUpdaterTest.php`

**Interfaces:**
- Consumes: `UsageIntervals::perHour()`.
- Produces:
  - `ChargingUsageHour::__construct(string $stationExternalId, DateTimeImmutable $day, int $hour, int $availableSeconds, int $occupiedSeconds, int $outOfServiceSeconds)`,
    public readable properties of the same names; table `charging_usage_hour`, unique
    `uniq_charging_usage_hour (station_external_id, day, hour)`, index `idx_charging_usage_hour_day (day)`,
    `day` as `Types::DATE_IMMUTABLE`, `hour` as `Types::SMALLINT`.
  - `ChargingUsageHourRepository::latestDay(): ?DateTimeImmutable`, `deleteDay(DateTimeImmutable $day): int`,
    `findBetween(DateTimeImmutable $from, DateTimeImmutable $to): list<ChargingUsageHour>` (inclusive).
  - `ChargePointStatusChangeRepository::earliestChange(): ?DateTimeImmutable`,
    `findUntil(DateTimeImmutable $before): list<ChargePointStatusChange>` ordered by `evseId, changedAt, id`
    (the aggregator needs the last row before the day; reading everything up to the day end is at most 90 days of
    rows), and `deleteBefore()` keeping the newest row per EVSE.
  - `ChargingUsageAggregator::aggregatePending(DateTimeImmutable $now): int` (days written or retried, max
    `MAX_DAYS = 14`).

- [ ] **Step 1: Failing tests**
  - Aggregator: seed `charge_point_live` (two points on station `900001`, one on `900002`, one without station) and
    history; `aggregatePending(2026-12-24 00:10 local)` with earliest change 2026-12-21 → days 21, 22, 23 written,
    returns 3; sums of two points on one station add up (hour fully free for both → `available 7200`).
  - Point without station and EVSE without live row → no rows, no error.
  - Second call the same day → returns 0, row count unchanged. Call with `latestDay` = yesterday → 0.
  - `deleteDay` + rerun of one day (delete rows of the 22nd by hand, set nothing else) is not triggered while a later
    day exists (documented behaviour: only days after `latestDay`).
  - Catch-up: earliest change 30 days ago, empty usage table → first call writes 14 days, second call the next 14.
  - Review focus 1: point matched to `900001` on the first call, `stationExternalId` changed to `900002` before the
    next day's call → day 1 seconds on `900001`, day 2 on `900002`.
  - `deleteBefore`: EVSE A with rows at −100 d and −95 d, EVSE B with rows at −100 d and −1 d, cut at −90 d →
    A keeps the −95 d row, B keeps only −1 d.
  - Updater: after a successful update at 00:10 local with history from the day before, `charging_usage_hour` has
    rows and the run message ends with `, 1 days aggregated`; an aggregator that throws leaves the run successful
    with `, usage aggregation failed` in the message.
  - `MigrationsTest`: add `yield 'charging usage hour' => ['CREATE TABLE charging_usage_hour'];`.

- [ ] **Step 2: Run, fails.**

- [ ] **Step 3: Implement**

Aggregator core:

```php
public function aggregatePending(DateTimeImmutable $now): int
{
    $zone = $this->time->zone();
    $today = $now->setTimezone($zone)->setTime(0, 0);
    $latest = $this->usage->latestDay();
    $first = null !== $latest
        ? new DateTimeImmutable($latest->format('Y-m-d'), $zone)->modify('+1 day')
        : $this->changes->earliestChange()?->setTimezone(new DateTimeZone('UTC'))->setTimezone($zone)->setTime(0, 0);
    if (null === $first) {
        return 0;
    }
    $stations = [];
    foreach ($this->points->findAll() as $point) {
        if (null !== $point->stationExternalId) {
            $stations[$point->evseId] = $point->stationExternalId;
        }
    }
    $days = 0;
    for ($day = $first; $day < $today && $days < self::MAX_DAYS; $day = $day->modify('+1 day')) {
        $this->aggregateDay($day, $day->modify('+1 day'), $stations, $zone);
        $days++;
    }

    return $days;
}
```

`aggregateDay()`: `deleteDay`, `findUntil(dayEnd in UTC)`, group by EVSE, skip EVSEs without station, call
`UsageIntervals::perHour` (stored times are UTC wall time: build instants with
`new DateTimeImmutable($row->changedAt->format('Y-m-d H:i:s'), new DateTimeZone('UTC'))`), sum per
`station|hour`, persist `ChargingUsageHour` rows, flush once. Check how `LocalTime` exposes the zone
(`src/Api/LocalTime.php`) and use its accessor instead of `zone()` if it is named differently.

`deleteBefore()` with DQL subquery is awkward on MariaDB (same table in a subselect of DELETE); use two steps: read
`MAX(c.id)` per `evseId` (`SELECT MAX(c.id) FROM … GROUP BY c.evseId`), then
`DELETE … WHERE c.changedAt < :before AND c.id NOT IN (:keep)` (skip the `NOT IN` clause when the list is empty).

Migration:

```php
$this->addSql('CREATE TABLE charging_usage_hour (id INT AUTO_INCREMENT NOT NULL, station_external_id VARCHAR(64) NOT NULL, day DATE NOT NULL, hour SMALLINT NOT NULL, available_seconds INT NOT NULL, occupied_seconds INT NOT NULL, out_of_service_seconds INT NOT NULL, INDEX idx_charging_usage_hour_day (day), UNIQUE INDEX uniq_charging_usage_hour (station_external_id, day, hour), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
```

Compare with `php bin/console doctrine:schema:create --dump-sql` output for MariaDB (set
`DATABASE_URL='mysql://u:p@127.0.0.1:3306/x?serverVersion=11.8.2-MariaDB'`; `--dump-sql` does not connect) and take
column order and names from there.

Updater: after `cleanUp()` inside its own `try { $days = $this->aggregator->aggregatePending($now); } catch (Throwable $e) { log; $note = ', usage aggregation failed'; }`; append `sprintf(', %d days aggregated', $days)` only when
`$days > 0`.

- [ ] **Step 4: Run tests and Mago.** **Step 5: Commit** – `feat(charging): condense the status history into hourly usage per station`

### Task 4: `ChargingUsageProvider` and `GET /api/charging-usage`

**Files:**
- Create: `src/Api/ChargingUsageProvider.php`
- Modify: `src/Controller/Api/DashboardController.php`, `config/packages/singoldstrom.yaml`
- Test: `tests/Functional/Api/ChargingUsageTest.php`

**Interfaces:**
- Consumes: `ChargingUsageHourRepository::findBetween()`, `ChargingStationRepository::findAll()` (type per station).
- Produces: `ChargingUsageProvider::usage(): array` with exactly the JSON of spec section 4; route
  `api_charging_usage`, same cache headers as `chargingStations()`. Config `app.charging.usage_window_days: 90`,
  `app.charging.usage_min_days: 14`.

- [ ] **Step 1: Failing tests** (seed rows directly)
  - Empty table → `{"ready": false, "readyFrom": null, "from": null, "to": null, "days": 0, "minDays": 14, "groups": {}, "stations": {}}`.
  - 5 days of data starting 2026-12-21 → `ready: false`, `readyFrom: "2027-01-04"`, `days: 5`.
  - 14 days, fast station `F` (per day hour 17: occupied 1800, available 1800; hour 3: available 3600), normal
    station `N` (all hours available, one hour out of service 3600 on one day) →
    `groups.fast.occupancy` = 1800·14 ÷ (7200·14) = `0.25`, `groups.fast.hours[17]` = `0.5`, `hours[3]` = `0.0`,
    `hours[0]` = `null`; `stations.F.busiestHour` = 17; `stations.N.occupancy` = `0.0`, `busiestHour` = `null`,
    `availability` rounded to three places.
  - Station with rows on only 5 of the 14 days → missing in `stations`, still part of its group.
  - Rows of a station that no longer exists in the register → ignored.
  - Rows older than the window → ignored; `from` is the first day inside the window.
  - Only normal stations have data → no `fast` key.

- [ ] **Step 2: Run, fails.** **Step 3: Implement** – one pass over the rows building
  `['group'][type]['total'|hour]` and `['station'][id]['total'|hour|days]` sums; helpers
  `ratio(int $part, int $whole): ?float` (`null` on 0, `round(…, 3)`). `days` = distinct days in the window.
  `to` = last day with data. Window end = yesterday local, start = end − (window_days − 1).
- [ ] **Step 4: Run tests and Mago.** **Step 5: Commit** – `feat(api): add averaged charging usage per group and station`

### Task 5: Frontend – list button, address line, "X von Y"

**Files:**
- Modify: `frontend/src/components/charging/ChargingSection.tsx`, `StationDetails.tsx`
- Test: `ChargingSection.test.tsx`

**Interfaces:**
- Produces: `StationDetails` gets an optional prop `heading?: 'text' | 'none'` (default `'text'`); with `'none'` it
  leaves out the operator line because the list button carries it.

- [ ] **Step 1: Failing tests**
  - Inside every list `button` there is no `p`, `ul`, `div` (`button.querySelector('p, ul, div')` is `null`); the
    button's accessible name contains the operator.
  - Click on the button selects the station (`aria-pressed`), as before.
  - Feature with `street: ''` and `postalCode: ''` → text `ohne Straßenangabe`.
  - (Coverage text) existing test for "Live-Status für X von Y" stays; backend cap from Task 1 makes X ≤ Y.

- [ ] **Step 2: Run** – in the Linux copy: `NODE_PATH=/tmp/nb/node_modules npx vitest run src/components/charging`.

- [ ] **Step 3: Implement**

```tsx
<li key={station.id} className={`relative rounded-tile border p-3 transition-colors ${selected === station.id ? 'border-normal' : 'border-line hover:border-muted'}`}>
  <button
    type="button"
    onClick={() => setSelected(station.id)}
    aria-pressed={selected === station.id}
    className="mb-1 flex w-full flex-wrap items-center gap-2 text-left text-sm font-semibold after:absolute after:inset-0 after:rounded-tile"
  >
    <PowerBadge station={station} />
    <span>{station.properties.operator}</span>
  </button>
  <StationDetails station={station} live={{ stale, now }} heading="none" />
</li>
```

Address line in `StationDetails`: `properties.street === '' && properties.postalCode === '' ? 'ohne Straßenangabe' : …`.

- [ ] **Step 4: Run vitest and tsc.** **Step 5: Commit** – `fix(frontend): keep block elements out of the station list button`

### Task 6: Frontend – usage card and station line

**Files:**
- Create: `frontend/src/components/charging/usageText.ts`, `usageText.test.ts`, `ChargingUsageCard.tsx`,
  `ChargingUsageCard.test.tsx`
- Modify: `frontend/src/api/types.ts`, `pages/ChargingPage.tsx`, `ChargingPage.test.tsx`, `ChargingSection.tsx`,
  `StationDetails.tsx`, `StationMap.tsx`, `pages/MethodologyPage.tsx` (+ test)

**Interfaces:**
- Consumes: `GET /api/charging-usage`.
- Produces:

```ts
export interface ChargingUsageGroup { occupancy: number; availability: number; hours: (number | null)[] }
export interface ChargingUsageStation { occupancy: number; availability: number; busiestHour: number | null }
export interface ChargingUsage {
  ready: boolean;
  readyFrom: string | null;
  from: string | null;
  to: string | null;
  days: number;
  minDays: number;
  groups: Partial<Record<ChargingType, ChargingUsageGroup>>;
  stations: Record<string, ChargingUsageStation>;
}
// usageText.ts
export function groupSentence(type: ChargingType, group: ChargingUsageGroup): string;
export function stationLines(usage: ChargingUsageStation): string[];
```

- [ ] **Step 1: Failing tests**
  - `groupSentence('fast', {occupancy: 0.18, availability: 0.97, …})` →
    `Schnelllader sind im Schnitt zu 18 % belegt und an 97 % der Zeit betriebsbereit.`; `'normal'` → `Normallader …`.
  - `stationLines({occupancy: 0.21, availability: 0.98, busiestHour: 17})` →
    `['Im Schnitt zu 21 % belegt, am vollsten gegen 17 Uhr']`; `busiestHour: null` → without the second part;
    `availability: 0.88` → second line `an 88 % der Zeit betriebsbereit`.
  - Card, `ready: true`: both sentences, `role="img"` with label `Auslastung nach Tageszeit`, table with 24 rows,
    footer `Mittel aus 31 Tagen seit dem 21.12.2026`, link to `/methodik#ladesaeulen`.
  - Card, `ready: false` with `readyFrom: '2027-01-04'` → `Die Auswertung erscheint ab dem 04.01.2027, sobald 14 Tage Daten vorliegen.`; `readyFrom: null` → sentence without date; no chart.
  - Page: usage request rejected → heading `Auslastung` absent, heading `Karte und Liste` present (review focus 5).
  - Station details: register station with entry → line shown in the list; `origin: 'live'` → never.
  - Methodology: section `#ladesaeulen` contains `belegt ÷ (frei + belegt)`.

- [ ] **Step 2: Run, fails.**
- [ ] **Step 3: Implement** – invoke the `dataviz` skill before writing the chart. Line chart with Recharts like
  `ChargePointsCard` (same axis, grid and tooltip styling via `useThemeColors`), two `Line`s (`fast` in the fast
  colour, `normal` in the normal colour from `docs/DESIGN.md`/theme tokens), `connectNulls={false}`, y axis 0–100 %
  (`formatPercent`), x axis ticks every 3 hours as `0 Uhr`, legend with `Schnell`/`Normal`, `ChartTable` with head
  `['Uhrzeit', 'Schnell', 'Normal']` and `–` for `null`. `ChargingPage` loads `/api/charging-usage` with `useApi`,
  renders the card lazily only when `status === 'ok'`, and passes `usage.stations` (or `{}`) down to
  `ChargingSection` → `StationDetails`/`StationMap`. Methodology paragraph per spec section 5.
- [ ] **Step 4: vitest with coverage, tsc.** **Step 5: Commit** – `feat(frontend): show charging utilisation by time of day`

### Task 7: Tariff parsing and extraction

**Files:**
- Create: `src/Charging/Tariff/TariffRecord.php`, `OcpiTariffParser.php`, `ChargingTariffExtractor.php`,
  `src/Command/ChargingTariffExtractCommand.php`
- Modify: `config/packages/singoldstrom.yaml` (`app.charging.tariff_pause_seconds: 3`,
  `app.charging.tariff_max_age_months: 12`)
- Test: `tests/Unit/Charging/OcpiTariffParserTest.php`, `tests/Unit/Charging/ChargingTariffExtractorTest.php`,
  `tests/Functional/Command/ChargingTariffExtractCommandTest.php`, fixtures
  `tests/Fixtures/mobidata/tariff-ecomovement.json`, `tariff-chargecloud.json`, `tariff-associations-page1.json`,
  `tariff-associations-page2.json` (cut down from the operator's output of 2026-12-21, EVSE lists shortened)

**Interfaces:**
- Produces:

```php
final readonly class TariffRecord
{
    public function __construct(
        public string $evseId,
        public float $energyPrice,
        public ?float $vatPercent,
        public bool $taxIncluded,
        public bool $timeFee,
        public DateTimeImmutable $updatedAt,
    ) {}
    /** @param array<array-key, mixed> $row @throws InvalidRecordException */
    public static function fromArray(array $row): self;
    /** @return array{evseId: string, energyPrice: float, vatPercent: ?float, taxIncluded: bool, timeFee: bool, updatedAt: string} */
    public function toArray(): array;
}

// OcpiTariffParser
/** @return ?array{energyPrice: float, vatPercent: ?float, taxIncluded: bool, timeFee: bool, updatedAt: DateTimeImmutable} null without ENERGY, without EUR or without last_updated */
public static function parse(mixed $tariff): ?array;

// ChargingTariffExtractor
/** @return array{tariffs: list<TariffRecord>, livePoints: int, pages: int} @throws RuntimeException after six 429 answers in a row */
public function extract(): array;
```

  The extractor takes `HttpClientInterface`, base URL, latitude, longitude, radius, sources, pause seconds and a
  `Symfony\Component\Clock\ClockInterface` (uses `$clock->sleep()`, so tests with `MockClock` do not wait).

- [ ] **Step 1: Failing tests**
  - Parser, Eco-Movement fixture (`0.66`, VAT `"19"`, `tax_included: false`) → `energyPrice 0.66, vatPercent 19.0, taxIncluded false, timeFee false`.
  - VAT `"0.190000000000000002220446049250313080847263336181640625"` → `19.0`; `"7"` → `7.0`; `"16"` → `null`;
    no `taxes` → `null`; `tax_included: true` on the component → `taxIncluded true`.
  - chargecloud fixture (ENERGY 0.56, TIME 0, TIME 3.0) → `vatPercent null, timeFee true`; only TIME 0 → `false`.
  - No ENERGY component, `currency: "CHF"`, not an array → `null`.
  - Extractor: locations page (uids 1–3, one of a non-live source) + two association pages (one association with
    `audience: "CONTRACT"` ignored; uid 1 in two AD_HOC associations → the tariff with the later `last_updated`)
    + tariff answers → two records keyed by EVSE id; `pages` 2.
  - 429 with `Retry-After: 7` → clock advanced by 7 s plus the pause, request repeated, result complete;
    429 without header → 30 s; six times 429 → `RuntimeException`.
  - Tariff detail answers 404 → that tariff skipped, others kept.
  - Command: writes the file with `fetchedAt` and `tariffs`, exit code 0; extractor exception → exit code 1 and no
    file.

- [ ] **Step 2: Run, fails.** **Step 3: Implement** per spec section 8 "Abruf"; `next_path` handling like
  `ChargingLiveClient` (origin + `next_path`). Command name `app:charging:tariffs:extract`, option `--output`
  (required), modelled on `ChargingExtractCommand`.
- [ ] **Step 4: Run tests and Mago.** **Step 5: Commit** – `feat(charging): extract ad hoc tariffs of the live charge points`

### Task 8: Tariff storage, import endpoint, workflow

**Files:**
- Create: `src/Entity/ChargePointTariff.php`, `src/Repository/ChargePointTariffRepository.php`,
  `src/Import/ChargingTariffImporter.php`, `.github/workflows/import-ladetarife.yml`
- Modify: `src/Migrations/Version20261221200000.php`, `src/Enum/ImportType.php`,
  `src/Controller/Internal/ImportController.php`, `src/Monitoring/SourceStatus.php`,
  `frontend/src/api/types.ts`, `frontend/src/pages/StatusPage.tsx` (+ tests),
  `tests/Unit/Migrations/MigrationsTest.php`, `docs/DEPLOYMENT.md`
- Test: `tests/Functional/Internal/ChargingTariffImportTest.php`, existing status tests

**Interfaces:**
- Consumes: `TariffRecord::fromArray()`.
- Produces: `ImportType::ChargingTariff = 'charging-tariff'`;
  `ChargePointTariffRepository::findAllIndexedByEvseId(): array<string, ChargePointTariff>`;
  entity properties `evseId`, `energyPrice`, `vatPercent`, `taxIncluded`, `timeFee`, `updatedAt`, `fetchedAt`;
  `ChargingTariffImporter::import(array $payload): ImportRun`; route
  `POST /api/internal/import/charging-tariffs` (`internal_import_charging_tariffs`); status key `chargingTariff`
  with label `Ladetarife (MobiData BW)`.

- [ ] **Step 1: Failing tests**
  - Valid payload with two tariffs → 200, two rows, run `success` with message `2 tariffs, 0 skipped`.
  - Second import with one tariff → the other row is gone.
  - Entry without `evseId`, with price `0`, with price `5.01` → skipped and counted, the rest stored.
  - `tariffs` empty or all invalid while rows exist → 422, rows unchanged, run `failed`. Empty with empty table →
    success with 0 rows.
  - Unknown EVSE id → stored (review focus 4).
  - Without token → 401/403 like the other import routes (`InternalAccessTest` data provider gets the new path).
  - `/api/status` (or the status provider test) lists `chargingTariff`; yellow after 8, red after 14 days.
  - `MigrationsTest`: `yield 'charge point tariff' => ['CREATE TABLE charge_point_tariff'];`.

- [ ] **Step 2: Run, fails.** **Step 3: Implement** – importer modelled on `ChargingImporter` (transaction: delete
  all, insert; `ImportFinishedEvent` dispatched). Migration statement from `doctrine:schema:create --dump-sql` as in
  Task 3. Workflow: copy of `import-ladesaeulen.yml` with cron `'30 3 * * 0'`, step
  `php bin/console app:charging:tariffs:extract --output charging-tariffs.json`, artifact, POST to
  `${APP_URL}/api/internal/import/charging-tariffs`. `docs/DEPLOYMENT.md`: new workflow in the list of scheduled
  jobs.
- [ ] **Step 4: Run tests and Mago, vitest for the status page.** **Step 5: Commit** –
  `feat(import): store ad hoc tariffs from the weekly extraction` and `ci: add the weekly charging tariff workflow`

### Task 9: Price in the API and in the station details

**Files:**
- Create: `frontend/src/components/charging/priceText.ts`, `priceText.test.ts`
- Modify: `src/Api/ChargingProvider.php`, `frontend/src/api/types.ts`, `StationDetails.tsx`,
  `pages/MethodologyPage.tsx`
- Test: existing charging stations API test, `ChargingSection.test.tsx`

**Interfaces:**
- Consumes: `ChargePointTariffRepository::findAllIndexedByEvseId()`, `app.charging.tariff_max_age_months`.
- Produces: every entry of `live.points` gets
  `price: { energy: number; vatPercent: number | null; taxIncluded: boolean; timeFee: boolean; updatedAt: string } | null`
  (`updatedAt` as `Y-m-d`); for `origin: live` always `null`.

```ts
export interface ChargePointPrice { energy: number; vatPercent: number | null; taxIncluded: boolean; timeFee: boolean; updatedAt: string }
/** Eine Zeile je unterschiedlichem Preis, in der Reihenfolge der Ladepunkte */
export function priceLines(points: { price: ChargePointPrice | null }[]): { text: string; note: string }[];
```

- [ ] **Step 1: Failing tests**
  - API: point with tariff updated 2026-11-18 → `price.energy 0.66`; tariff updated 2025-01-13 with now 2026-12-21 →
    `null`; exactly 12 months old → delivered; live-only location → `null`; unknown EVSE id in the tariff table →
    no effect.
  - `priceLines`: net 0.66 with 19 % → `Ad-hoc: 0,79 €/kWh (0,66 € netto + 19 % MwSt.)`; `taxIncluded` →
    `Ad-hoc: 0,79 €/kWh`; `vatPercent: null` → `Ad-hoc: 0,56 €/kWh (Steuer nicht angegeben)`; `timeFee` → text ends
    with `, zuzüglich Zeitgebühr laut Betreiber`; note `Stand 18.11.2026, Quelle: MobiData BW, ohne Gewähr`;
    two points with the same price → one line; 0.56 and 0.57 → two lines; all `null` → `[]`.
  - Details: price line also shown when the live status is stale (`stale: true`).

- [ ] **Step 2: Run, fails.** **Step 3: Implement** – gross = `energy × (1 + vatPercent / 100)`, two decimals with
  the existing number formatter (`de-DE`, comma). Price block rendered in `StationDetails` outside `LiveDetails`'
  stale branches. Methodology paragraph per spec section 8.
- [ ] **Step 4: Full checks** – phpunit with coverage (`php -d pcov.enabled=1 -d xdebug.mode=off bin/phpunit --coverage-clover var/coverage/clover.xml` + `php bin/coverage-check.php var/coverage/clover.xml 80`), Mago, vitest with
  coverage, tsc, vite build in the Linux copy, commitlint over the new commits.
- [ ] **Step 5: Commit** – `feat(charging): show the ad hoc price per charge point`

### Task 10: Docs and plan

**Files:** `docs/PLAN.md`, `docs/DECISIONS.md`, `docs/DEPLOYMENT.md`

- [ ] Tick step 5, the ad hoc price and the review items in `docs/PLAN.md` (with date and the spec path); add
  "Schritte des Betreibers": start `import-ladetarife` once by hand after the deploy, check `/status`
  ("Ladetarife (MobiData BW)" green), migration `Version20261221200000` not run against MariaDB in the sandbox,
  look at `/ladesaeulen` (prices, list keyboard use), usage card appears from 2027-01-04.
- [ ] `docs/DECISIONS.md`: sections "Ladesäulen: Auslastung" (formulas, window, threshold, no live-only stations,
  10-minute grid, keep newest history row) and "Ladesäulen: Ad-hoc-Preis" (findings of 2026-12-21, net/gross rule,
  age limit, time fees only as a hint, extraction in GitHub Actions because of HTTP 429).
- [ ] Commit – `docs: record charging usage and ad hoc price`
- [ ] Browser check in the `/tmp/sgapp` copy with seeded usage rows and tariffs, light and dark, 375 px and desktop;
  screenshots to `var/screenshots/`.

## Self-Review

- Spec sections 1–2 → Tasks 2, 3; section 3–4 → Task 4; section 5 → Task 6; section 6 → Tasks 1 and 5; section 7 →
  tests in each task; section 8 → Tasks 7–9; docs → Task 10.
- Names checked across tasks: `ChargingUsageHour`, `findBetween`, `aggregatePending`, `TariffRecord`,
  `ChargePointTariff`, `ImportType::ChargingTariff`, `price`, `priceLines`, `stationLines`.
- Not covered by any automated check: the migration against MariaDB, and the real OCPDB answers beyond the
  operator's output of 2026-12-21.
