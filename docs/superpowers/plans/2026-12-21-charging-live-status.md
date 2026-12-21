# Ladesäulen live: Status aus MobiData BW – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Fetch the live status of the public charge points around Schwabmünchen from the open MobiData BW OCPDB every 10 minutes, keep a status history, and show free/occupied/out of service on `/ladesaeulen`.

**Architecture:** A new client (`ChargingLiveClient`) reads `/ocpdb/api/ocpi/3.0/locations` around the town centre and keeps only configured live sources. A new updater (`ChargingLiveUpdater`), called by its own cron route, writes one row per charge point into `charge_point_live`, matches it to the nearest register station within 50 m, and appends status changes to `charge_point_status_change`. `ChargingProvider::featureCollection()` adds a `live` block to register features and adds rounded features for live points without a register station; all key figures keep counting the register only. The frontend colours the marker ring, lists the status per point, adds a "jetzt frei" filter and a stale banner.

**Tech Stack:** Symfony 8, PHP 8.5, Doctrine, MariaDB; React 19, TypeScript strict, Tailwind 4, react-leaflet, Vitest; PHPUnit 13, Mago.

**Spec:** `docs/superpowers/specs/2026-12-21-charging-live-status-design.md`

## Global Constraints

- UI and docs in German; code, identifiers and commits in English. Conventional Commits, allowed scopes only (`api`, `import`, `mastr`, `charging`, `estimation`, `frontend`, `ui`, `docker`, `deploy`, `deps`), no `Co-Authored-By`.
- No cookies, no tracking, no third-party scripts. The browser only talks to singoldstrom.de; MobiData BW is called by the server only.
- No new Composer or npm packages. No `any` in the frontend.
- No personal data: live-only locations without house number and with coordinates rounded to 3 decimals; no history of single charge points is published.
- Thresholds in `config/packages/singoldstrom.yaml` under `app.charging.live_*`; explained on `/methodik#ladesaeulen`.
- External HTTP calls always mocked in tests. Fixtures in `tests/Fixtures/mobidata/`.
- Stored times are UTC wall time in zone-less `DATETIME` columns (the kernel sets `date_default_timezone_set('UTC')`); API output goes through `LocalTime::format()`.
- Key figures (`summary()`, `byYear()`, KPI row on `/ladesaeulen`, the charging layer on `/anlagen`) count register stations only.
- Coverage ≥ 80 % backend and frontend. Before each commit `make precommit`, before "done" `make check`. Where Docker is missing (sandbox), run the nearest substitute and say what was not checked.

## Review Focus

1. **Live answer with a station 49–51 m from a register station** – expected: matched at ≤ 50 m only. Test in Task 3 (`StationMatcherTest`).
2. **MobiData answers 0 live points while stored points are fresh** (feed hiccup) – expected: run `failed`, stored state untouched. Test in Task 4.
3. **Stored rows from an older run never come back** (station removed from the feed) – expected: `unknown` after 24 h with a history row, deleted after 30 days. Test in Task 4.
4. **Live-only location at a private house (eCarUp)** – expected: API never returns house number or more than 3 decimals. Test in Task 6.
5. **Cron stops running** – expected: page shows "Live-Status veraltet" after 30 minutes, filter disabled, all rings grey. Test in Task 7/8.

---

## File Structure

Backend, new:
- `src/Enum/ChargePointStatus.php` – status enum and OCPI mapping
- `src/Charging/Live/LiveChargePoint.php` – value object from one EVSE
- `src/Charging/Live/ChargingLiveClient.php` – HTTP + parsing
- `src/Charging/Live/StationMatcher.php` – nearest register station within a distance
- `src/Charging/Live/ChargingLiveUpdater.php` – store, match, history, clean up, ImportRun
- `src/Entity/ChargePointLive.php`, `src/Entity/ChargePointStatusChange.php`
- `src/Repository/ChargePointLiveRepository.php`, `src/Repository/ChargePointStatusChangeRepository.php`
- `src/Migrations/Version20261221100000.php`
- `src/Controller/Internal/ChargingCronController.php`

Backend, modified:
- `src/Enum/ImportType.php` – `ChargingLive`
- `config/packages/singoldstrom.yaml` – `app.charging.live_*`
- `src/Api/ChargingProvider.php` – `live`, `origin`, live-only features, `liveSource`
- `src/Controller/Api/DashboardController.php` – cache 300 s
- `src/Monitoring/SourceStatus.php` – entry "Ladesäulen-Status (MobiData BW)"
- `src/Api/MetaProvider.php` – source `charging-live`

Frontend, new:
- `frontend/src/components/charging/liveStatus.ts` (+ test) – pure helpers

Frontend, modified:
- `frontend/src/api/types.ts`, `frontend/src/test/fixtures.ts`
- `frontend/src/hooks/useThemeColors.ts` – `signalGreen`, `signalYellow`
- `frontend/src/components/charging/StationMap.tsx`, `StationDetails.tsx`, `ChargingSection.tsx` (+ test), `chargingFigures.ts`
- `frontend/src/pages/ChargingPage.tsx`, `PlantMapPage.tsx`, `MethodologyPage.tsx` (+ tests)
- `frontend/src/components/layout/Footer.tsx` (+ test)

Docs: `docs/PLAN.md`, `docs/DEPLOYMENT.md`.

---

### Task 1: Status enum, value object and config

**Files:**
- Create: `src/Enum/ChargePointStatus.php`, `src/Charging/Live/LiveChargePoint.php`
- Modify: `src/Enum/ImportType.php`, `config/packages/singoldstrom.yaml` (after `app.charging.download_page`)
- Test: `tests/Unit/Charging/ChargePointStatusTest.php`

**Interfaces:**
- Produces: `ChargePointStatus` cases `Available='available'`, `Occupied='occupied'`, `OutOfService='out_of_service'`, `Unknown='unknown'`; `ChargePointStatus::fromOcpi(string): self`; `->key(): string` (`available|occupied|outOfService|unknown`). `LiveChargePoint` readonly with `evseId, source, locationId, operator, street: string; latitude, longitude: float; maxPowerKw: ?float; status: ChargePointStatus; statusSince: ?DateTimeImmutable`. `ImportType::ChargingLive = 'charging-live'`. Parameters `app.charging.live_url`, `live_sources`, `live_match_m`, `live_stale_hours`, `live_drop_days`, `live_history_days`, `live_fast_kw`.

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Charging;

use App\Enum\ChargePointStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ChargePointStatusTest extends TestCase
{
    /** @return iterable<string, array{string, ChargePointStatus}> */
    public static function ocpi(): iterable
    {
        yield 'available' => ['AVAILABLE', ChargePointStatus::Available];
        yield 'charging' => ['CHARGING', ChargePointStatus::Occupied];
        yield 'reserved' => ['RESERVED', ChargePointStatus::Occupied];
        yield 'blocked' => ['BLOCKED', ChargePointStatus::Occupied];
        yield 'inoperative' => ['INOPERATIVE', ChargePointStatus::OutOfService];
        yield 'out of order' => ['OUTOFORDER', ChargePointStatus::OutOfService];
        yield 'unknown' => ['UNKNOWN', ChargePointStatus::Unknown];
        yield 'removed' => ['REMOVED', ChargePointStatus::Unknown];
        yield 'planned' => ['PLANNED', ChargePointStatus::Unknown];
        yield 'empty' => ['', ChargePointStatus::Unknown];
        yield 'lower case' => ['available', ChargePointStatus::Available];
    }

    #[DataProvider('ocpi')]
    public function testMapsOcpiStatus(string $ocpi, ChargePointStatus $expected): void
    {
        static::assertSame($expected, ChargePointStatus::fromOcpi($ocpi));
    }

    public function testApiKeys(): void
    {
        static::assertSame('available', ChargePointStatus::Available->key());
        static::assertSame('occupied', ChargePointStatus::Occupied->key());
        static::assertSame('outOfService', ChargePointStatus::OutOfService->key());
        static::assertSame('unknown', ChargePointStatus::Unknown->key());
    }
}
```

- [ ] **Step 2: Run it to see it fail**

Run: `docker compose exec -T php vendor/bin/phpunit tests/Unit/Charging/ChargePointStatusTest.php`
Expected: FAIL, class `App\Enum\ChargePointStatus` not found.

- [ ] **Step 3: Implement**

`src/Enum/ChargePointStatus.php`:

```php
<?php

declare(strict_types=1);

namespace App\Enum;

/** Live status of one charge point, mapped from OCPI (MobiData BW OCPDB) */
enum ChargePointStatus: string
{
    case Available = 'available';
    case Occupied = 'occupied';
    case OutOfService = 'out_of_service';
    case Unknown = 'unknown';

    public static function fromOcpi(string $status): self
    {
        return match (strtoupper($status)) {
            'AVAILABLE' => self::Available,
            'CHARGING', 'RESERVED', 'BLOCKED' => self::Occupied,
            'INOPERATIVE', 'OUTOFORDER' => self::OutOfService,
            default => self::Unknown,
        };
    }

    /** Key in the JSON API */
    public function key(): string
    {
        return match ($this) {
            self::OutOfService => 'outOfService',
            default => $this->value,
        };
    }
}
```

`src/Charging/Live/LiveChargePoint.php`:

```php
<?php

declare(strict_types=1);

namespace App\Charging\Live;

use App\Enum\ChargePointStatus;
use DateTimeImmutable;

/** One charge point (EVSE) with live status from the OCPDB of MobiData BW */
final readonly class LiveChargePoint
{
    public function __construct(
        public string $evseId,
        public string $source,
        public string $locationId,
        public string $operator,
        public string $street,
        public float $latitude,
        public float $longitude,
        public ?float $maxPowerKw,
        public ChargePointStatus $status,
        /** Last status change (OCPI last_updated), UTC */
        public ?DateTimeImmutable $statusSince,
    ) {}
}
```

`src/Enum/ImportType.php`: add `case ChargingLive = 'charging-live';` after `Charging`.

`config/packages/singoldstrom.yaml`, after `app.charging.download_page`:

```yaml
    # Live-Status der Ladepunkte aus der offenen Ladesäulen-Datenbank (OCPDB) von MobiData BW, ohne Konto und Token.
    # Nur Quellen mit Echtzeitdaten; bnetza_api ist das Ladesäulenregister und hat keinen Status. Siehe docs/DECISIONS.md
    app.charging.live_url: 'https://api.mobidata-bw.de/ocpdb'
    app.charging.live_sources: ['datex2_ecomovement', 'datex2_ewe']
    # Live-Punkt gehört zum Register-Standort, wenn er höchstens so weit entfernt liegt
    app.charging.live_match_m: 50.0
    # Ohne Abruf seit so vielen Stunden gilt ein Ladepunkt als „unbekannt“, nach so vielen Tagen wird er gelöscht
    app.charging.live_stale_hours: 24
    app.charging.live_drop_days: 30
    # Statushistorie (für spätere Auswertungen, nicht veröffentlicht)
    app.charging.live_history_days: 90
    # Schnellladen über dieser Leistung, wie im Ladesäulenregister
    app.charging.live_fast_kw: 22.0
```

- [ ] **Step 4: Run the test, it passes**

Run: `docker compose exec -T php vendor/bin/phpunit tests/Unit/Charging/ChargePointStatusTest.php`
Expected: OK (12 tests).

- [ ] **Step 5: Commit**

```bash
make precommit
git add src/Enum/ChargePointStatus.php src/Charging/Live/LiveChargePoint.php src/Enum/ImportType.php config/packages/singoldstrom.yaml tests/Unit/Charging/ChargePointStatusTest.php
git commit -m "feat(charging): add the live charge point status and its settings"
```

---

### Task 2: Client for the MobiData BW OCPDB

**Files:**
- Create: `src/Charging/Live/ChargingLiveClient.php`
- Create: `tests/Fixtures/mobidata/locations-page1.json`, `tests/Fixtures/mobidata/locations-page2.json`
- Test: `tests/Unit/Charging/ChargingLiveClientTest.php`

**Interfaces:**
- Consumes: `LiveChargePoint`, `ChargePointStatus::fromOcpi()` (Task 1)
- Produces: `ChargingLiveClient::fetch(): array{points: list<LiveChargePoint>, skipped: int}`; throws `RuntimeException` on HTTP ≠ 200, non-JSON or missing `items`; transport errors surface as `Symfony\Contracts\HttpClient\Exception\ExceptionInterface`.

Fixtures are synthetic in the real OCPI shape (see the answers pasted on 21.12.2026). Coordinates line up with `tests/Fixtures/charging/charging-schwabmuenchen.json`: station `900001` at 48.17912/10.75803, `900002` at 48.1895/10.7651.

- [ ] **Step 1: Write the fixtures**

`tests/Fixtures/mobidata/locations-page1.json`:

```json
{
  "items": [
    {
      "id": "70001", "source": "bnetza_api", "original_id": "900001", "address": "Fuggerstr. 1",
      "postal_code": "86830", "city": "Schwabmünchen",
      "coordinates": {"latitude": 48.17912, "longitude": 10.75803},
      "operator": {"name": "Beispiel Energie GmbH"},
      "evses": [{"uid": "1", "evse_id": "BNETZA*900001*1", "status": "STATIC", "last_updated": "2026-12-16T09:33:38Z",
                 "connectors": [{"max_electric_power": 22000}]}]
    },
    {
      "id": "80001", "source": "datex2_ewe", "address": "Fuggerstr. 1",
      "postal_code": "86830", "city": "Schwabmünchen",
      "coordinates": {"latitude": 48.1792, "longitude": 10.7581},
      "operator": {"name": "DE*EWE"},
      "evses": [
        {"uid": "2", "evse_id": "DE*EWE*E012853S01*01", "status": "AVAILABLE", "last_updated": "2026-12-17T10:30:00Z",
         "connectors": [{"max_electric_power": 150000}, {"max_electric_power": 50000}]},
        {"uid": "3", "evse_id": "DE*EWE*E012853S01*02", "status": "CHARGING", "last_updated": "2026-12-17T10:50:00Z",
         "connectors": [{"max_electric_power": 150000}]}
      ]
    },
    {
      "id": "80002", "source": "datex2_ecomovement", "address": "Lindenweg 7",
      "postal_code": "86830", "city": "Schwabmünchen",
      "coordinates": {"latitude": 48.185123, "longitude": 10.770456},
      "operator": {"name": "eCarUp AG"},
      "evses": [
        {"uid": "4", "evse_id": "CH*ECUEAAA", "status": "AVAILABLE", "last_updated": "2026-12-16T08:00:00Z",
         "connectors": [{"max_electric_power": 11000}]},
        {"uid": "5", "evse_id": "CH*ECUEBBB", "status": "OUTOFORDER", "last_updated": "2026-12-15T08:00:00Z",
         "connectors": [{"max_electric_power": 11000}]}
      ]
    }
  ],
  "total_count": 6,
  "next_offset": 3,
  "next_path": "/ocpdb/api/public/ocpi/3.0/locations?limit=3&offset=3"
}
```

`tests/Fixtures/mobidata/locations-page2.json`:

```json
{
  "items": [
    {
      "id": "80003", "source": "datex2_ecomovement", "address": "Bahnhofstr. 20",
      "postal_code": "86830", "city": "Schwabmünchen",
      "coordinates": {"latitude": 48.18952, "longitude": 10.76515},
      "operator": {"name": "reev GmbH"},
      "evses": [
        {"uid": "6", "evse_id": "DE*ONE*EB36E", "status": "RESERVED", "last_updated": "2026-12-17T09:00:00Z",
         "connectors": [{"max_electric_power": 50000}]},
        {"uid": "7", "status": "AVAILABLE", "last_updated": "2026-12-17T09:00:00Z", "connectors": []}
      ]
    },
    {
      "id": "80004", "source": "datex2_other", "address": "Irgendwo 1",
      "coordinates": {"latitude": 48.18, "longitude": 10.76},
      "operator": {"name": "Andere GmbH"},
      "evses": [{"uid": "8", "evse_id": "DE*XYZ*E1", "status": "AVAILABLE", "last_updated": "2026-12-17T09:00:00Z"}]
    },
    {
      "id": "80005", "source": "datex2_ecomovement", "address": "Ohne Lage 1",
      "operator": {"name": "Ohne Koordinaten GmbH"},
      "evses": [{"uid": "9", "evse_id": "DE*NOC*E1", "status": "AVAILABLE", "last_updated": "2026-12-17T09:00:00Z"}]
    }
  ],
  "total_count": 6,
  "next_offset": null,
  "next_path": null
}
```

- [ ] **Step 2: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Charging;

use App\Charging\Live\ChargingLiveClient;
use App\Enum\ChargePointStatus;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ChargingLiveClientTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/mobidata/';

    /** @param list<string> $urls */
    private static function client(array &$urls, ?callable $answer = null): ChargingLiveClient
    {
        $answer ??= static fn(string $url): MockResponse => new MockResponse((string) file_get_contents(
            self::FIXTURES . (str_contains($url, 'offset=3') ? 'locations-page2.json' : 'locations-page1.json'),
        ));
        $http = new MockHttpClient(static function (string $_method, string $url) use (&$urls, $answer): MockResponse {
            $urls[] = $url;

            return $answer($url);
        });

        return new ChargingLiveClient(
            $http,
            'https://api.mobidata-bw.de/ocpdb',
            48.1789,
            10.7578,
            5.0,
            ['datex2_ecomovement', 'datex2_ewe'],
        );
    }

    public function testQueriesAroundTheTownAndFollowsNextPath(): void
    {
        $urls = [];
        self::client($urls)->fetch();

        static::assertCount(2, $urls);
        static::assertStringStartsWith('https://api.mobidata-bw.de/ocpdb/api/ocpi/3.0/locations?', $urls[0]);
        static::assertStringContainsString('lat=48.1789', $urls[0]);
        static::assertStringContainsString('lon=10.7578', $urls[0]);
        static::assertStringContainsString('radius=5000', $urls[0]);
        static::assertStringContainsString('limit=100', $urls[0]);
        static::assertSame('https://api.mobidata-bw.de/ocpdb/api/public/ocpi/3.0/locations?limit=3&offset=3', $urls[1]);
    }

    public function testKeepsOnlyLiveSourcesAndSkipsIncompletePoints(): void
    {
        $urls = [];
        $result = self::client($urls)->fetch();

        $ids = array_map(static fn($point): string => $point->evseId, $result['points']);
        static::assertSame(
            ['DE*EWE*E012853S01*01', 'DE*EWE*E012853S01*02', 'CH*ECUEAAA', 'CH*ECUEBBB', 'DE*ONE*EB36E'],
            $ids,
        );
        // One EVSE without evse_id, one location without coordinates
        static::assertSame(2, $result['skipped']);
    }

    public function testMapsFields(): void
    {
        $urls = [];
        $point = self::client($urls)->fetch()['points'][0];

        static::assertSame('datex2_ewe', $point->source);
        static::assertSame('80001', $point->locationId);
        static::assertSame('DE*EWE', $point->operator);
        static::assertSame('Fuggerstr. 1', $point->street);
        static::assertSame(48.1792, $point->latitude);
        static::assertSame(10.7581, $point->longitude);
        static::assertSame(150.0, $point->maxPowerKw);
        static::assertSame(ChargePointStatus::Available, $point->status);
        static::assertSame('2026-12-17 10:30:00 UTC', $point->statusSince?->format('Y-m-d H:i:s T'));
    }

    public function testStopsAfterFivePages(): void
    {
        $urls = [];
        $loop = static fn(string $_url): MockResponse => new MockResponse(json_encode([
            'items' => [],
            'next_path' => '/ocpdb/api/public/ocpi/3.0/locations?limit=100&offset=100',
        ], JSON_THROW_ON_ERROR));
        self::client($urls, $loop)->fetch();

        static::assertCount(5, $urls);
    }

    public function testRejectsHttpErrors(): void
    {
        $urls = [];
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HTTP 500');
        self::client($urls, static fn(): MockResponse => new MockResponse('oops', ['http_code' => 500]))->fetch();
    }

    public function testRejectsNonJson(): void
    {
        $urls = [];
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('not JSON');
        self::client($urls, static fn(): MockResponse => new MockResponse('<html>'))->fetch();
    }

    public function testRejectsAnswerWithoutItems(): void
    {
        $urls = [];
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no items');
        self::client($urls, static fn(): MockResponse => new MockResponse('{"data": []}'))->fetch();
    }
}
```

- [ ] **Step 3: Run it to see it fail**

Run: `docker compose exec -T php vendor/bin/phpunit tests/Unit/Charging/ChargingLiveClientTest.php`
Expected: FAIL, class `App\Charging\Live\ChargingLiveClient` not found.

- [ ] **Step 4: Implement**

```php
<?php

declare(strict_types=1);

namespace App\Charging\Live;

use App\Enum\ChargePointStatus;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use JsonException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Open charging database (OCPDB) of MobiData BW: locations around the town centre via OCPI 3.0, without account or
 * token. Only sources with real-time status are kept (app.charging.live_sources); bnetza_api is the register and
 * carries the status STATIC. Licence: Datenlizenz Deutschland – Namensnennung 2.0, plus the licence of each source.
 */
final readonly class ChargingLiveClient
{
    private const int MAX_PAGES = 5;
    private const int PAGE_SIZE = 100;
    private const float TIMEOUT_S = 20.0;

    /**
     * @param list<string> $sources
     */
    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%app.charging.live_url%')]
        private string $baseUrl,
        #[Autowire('%app.city.latitude%')]
        private float $latitude,
        #[Autowire('%app.city.longitude%')]
        private float $longitude,
        #[Autowire('%app.charging.radius_km%')]
        private float $radiusKm,
        #[Autowire('%app.charging.live_sources%')]
        private array $sources,
    ) {}

    /**
     * @return array{points: list<LiveChargePoint>, skipped: int} skipped: EVSEs without id or without coordinates
     */
    public function fetch(): array
    {
        $points = [];
        $skipped = 0;
        $url = rtrim($this->baseUrl, '/') . '/api/ocpi/3.0/locations';
        $query = [
            'lat' => $this->latitude,
            'lon' => $this->longitude,
            'radius' => (int) round($this->radiusKm * 1000),
            'limit' => self::PAGE_SIZE,
        ];
        for ($page = 0; $page < self::MAX_PAGES && null !== $url; $page++) {
            $data = $this->page($url, $query);
            foreach ($data['items'] as $item) {
                array_push($points, ...$this->points($item, $skipped));
            }
            // next_path is absolute from the host and already carries the query
            $url = is_string($data['next_path']) && '' !== $data['next_path'] ? $this->origin() . $data['next_path'] : null;
            $query = [];
        }

        return ['points' => $points, 'skipped' => $skipped];
    }

    /**
     * @param array<string, int|float> $query
     *
     * @return array{items: list<mixed>, next_path: mixed}
     */
    private function page(string $url, array $query): array
    {
        $response = $this->httpClient->request('GET', $url, ['query' => $query, 'timeout' => self::TIMEOUT_S]);
        $status = $response->getStatusCode();
        if (200 !== $status) {
            throw new RuntimeException(sprintf('MobiData BW answered HTTP %d', $status));
        }
        try {
            $data = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('MobiData BW answer is not JSON', previous: $exception);
        }
        $items = is_array($data) ? $data['items'] ?? null : null;
        if (!is_array($items)) {
            throw new RuntimeException('MobiData BW answer has no items');
        }

        return ['items' => array_values($items), 'next_path' => $data['next_path'] ?? null];
    }

    /**
     * @return list<LiveChargePoint>
     */
    private function points(mixed $item, int &$skipped): array
    {
        if (!is_array($item)) {
            return [];
        }
        $source = $item['source'] ?? null;
        if (!is_string($source) || !in_array($source, $this->sources, true)) {
            return [];
        }
        $evses = is_array($item['evses'] ?? null) ? array_values($item['evses']) : [];
        $coordinates = is_array($item['coordinates'] ?? null) ? $item['coordinates'] : [];
        $latitude = $coordinates['latitude'] ?? null;
        $longitude = $coordinates['longitude'] ?? null;
        if (!is_numeric($latitude) || !is_numeric($longitude)) {
            $skipped += count($evses);

            return [];
        }
        $operator = is_array($item['operator'] ?? null) ? $item['operator']['name'] ?? '' : '';
        $points = [];
        foreach ($evses as $evse) {
            if (!is_array($evse) || 'STATIC' === ($evse['status'] ?? null)) {
                continue;
            }
            $evseId = $evse['evse_id'] ?? null;
            if (!is_string($evseId) || '' === $evseId) {
                $skipped++;
                continue;
            }
            $points[] = new LiveChargePoint(
                evseId: $evseId,
                source: $source,
                locationId: self::text($item['id'] ?? null),
                operator: self::text($operator),
                street: self::text($item['address'] ?? null),
                latitude: (float) $latitude,
                longitude: (float) $longitude,
                maxPowerKw: self::maxPowerKw($evse['connectors'] ?? null),
                status: ChargePointStatus::fromOcpi(self::text($evse['status'] ?? null)),
                statusSince: self::time($evse['last_updated'] ?? null),
            );
        }

        return $points;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) || is_int($value) ? (string) $value : '';
    }

    private static function maxPowerKw(mixed $connectors): ?float
    {
        if (!is_array($connectors)) {
            return null;
        }
        $watts = array_filter(
            array_map(static fn(mixed $c): mixed => is_array($c) ? $c['max_electric_power'] ?? null : null, $connectors),
            is_numeric(...),
        );

        return [] === $watts ? null : max(array_map(floatval(...), $watts)) / 1000;
    }

    private static function time(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || '' === $value) {
            return null;
        }
        try {
            return new DateTimeImmutable($value)->setTimezone(new DateTimeZone('UTC'));
        } catch (Exception) {
            return null;
        }
    }

    private function origin(): string
    {
        $parts = parse_url($this->baseUrl);

        return ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '');
    }
}
```

- [ ] **Step 5: Run the test, it passes**

Run: `docker compose exec -T php vendor/bin/phpunit tests/Unit/Charging/ChargingLiveClientTest.php`
Expected: OK (7 tests). If Mago flags a `mixed` access, narrow with `is_array`/`is_string` as above, do not suppress.

- [ ] **Step 6: Commit**

```bash
make precommit
git add src/Charging/Live/ChargingLiveClient.php tests/Fixtures/mobidata tests/Unit/Charging/ChargingLiveClientTest.php
git commit -m "feat(charging): read live charge points from the mobidata bw ocpdb"
```

---

### Task 3: Entities, migration and station matcher

**Files:**
- Create: `src/Entity/ChargePointLive.php`, `src/Entity/ChargePointStatusChange.php`
- Create: `src/Repository/ChargePointLiveRepository.php`, `src/Repository/ChargePointStatusChangeRepository.php`
- Create: `src/Migrations/Version20261221100000.php`
- Create: `src/Charging/Live/StationMatcher.php`
- Test: `tests/Unit/Charging/StationMatcherTest.php`

**Interfaces:**
- Consumes: `LiveChargePoint`, `ChargePointStatus` (Task 1); `ChargingStation` (`externalId`, `latitude`, `longitude`); `GeoDistance::km()`
- Produces:
  - `ChargePointLive(string $evseId, DateTimeImmutable $fetchedAt)`; public read props `evseId, source, locationId, operator, street, latitude, longitude, maxPowerKw, status, statusSince, fetchedAt, stationExternalId`; `record(LiveChargePoint $point, ?string $stationExternalId, DateTimeImmutable $fetchedAt): void`; `markUnknown(): void`
  - `ChargePointStatusChange(string $evseId, ChargePointStatus $status, DateTimeImmutable $changedAt)`
  - `ChargePointLiveRepository::findAllIndexedByEvseId(): array<string, ChargePointLive>`, `findAllOrdered(): list<ChargePointLive>` (by `evseId`), `findFetchedBefore(DateTimeImmutable): list<ChargePointLive>`, `countFetchedSince(DateTimeImmutable): int`, `deleteFetchedBefore(DateTimeImmutable): int`
  - `ChargePointStatusChangeRepository::deleteBefore(DateTimeImmutable): int`, `findByEvseId(string): list<ChargePointStatusChange>` (ordered by `changedAt`, for tests and step 5)
  - `StationMatcher::nearest(float $lat, float $lon, iterable<ChargingStation> $stations, float $maxMeters): ?string`

- [ ] **Step 1: Write the failing matcher test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Charging;

use App\Charging\Live\StationMatcher;
use App\Entity\ChargingStation;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class StationMatcherTest extends TestCase
{
    private static function station(string $id, float $lat, float $lon): ChargingStation
    {
        $station = new ChargingStation($id, new DateTimeImmutable('2026-12-17'));
        new ReflectionProperty(ChargingStation::class, 'latitude')->setValue($station, $lat);
        new ReflectionProperty(ChargingStation::class, 'longitude')->setValue($station, $lon);

        return $station;
    }

    public function testMatchesWithin50MetresOnly(): void
    {
        // 0.00044° latitude ≈ 48.9 m, 0.00046° ≈ 51.2 m
        $near = [self::station('A', 48.17956, 10.75803)];
        $far = [self::station('A', 48.17958, 10.75803)];

        static::assertSame('A', StationMatcher::nearest(48.17912, 10.75803, $near, 50.0));
        static::assertNull(StationMatcher::nearest(48.17912, 10.75803, $far, 50.0));
    }

    public function testNearestWins(): void
    {
        $stations = [self::station('far', 48.17940, 10.75803), self::station('near', 48.17920, 10.75803)];

        static::assertSame('near', StationMatcher::nearest(48.17912, 10.75803, $stations, 50.0));
    }

    public function testNoStations(): void
    {
        static::assertNull(StationMatcher::nearest(48.17912, 10.75803, [], 50.0));
    }
}
```

If `ChargingStation` has a factory that sets coordinates (`fromRecord(ChargingStationRecord, …)`), use it instead of reflection.

- [ ] **Step 2: Run it to see it fail**

Run: `docker compose exec -T php vendor/bin/phpunit tests/Unit/Charging/StationMatcherTest.php`
Expected: FAIL, class not found.

- [ ] **Step 3: Implement matcher, entities, repositories, migration**

`src/Charging/Live/StationMatcher.php`:

```php
<?php

declare(strict_types=1);

namespace App\Charging\Live;

use App\Charging\GeoDistance;
use App\Entity\ChargingStation;

/** Finds the register station a live charge point belongs to */
final class StationMatcher
{
    /**
     * @param iterable<ChargingStation> $stations
     *
     * @return ?string externalId of the nearest station within $maxMeters
     */
    public static function nearest(float $latitude, float $longitude, iterable $stations, float $maxMeters): ?string
    {
        $best = null;
        $bestMeters = $maxMeters;
        foreach ($stations as $station) {
            $meters = GeoDistance::km($latitude, $longitude, $station->latitude, $station->longitude) * 1000;
            if ($meters <= $bestMeters) {
                $best = $station->externalId;
                $bestMeters = $meters;
            }
        }

        return $best;
    }
}
```

`src/Entity/ChargePointLive.php`:

```php
<?php

declare(strict_types=1);

namespace App\Entity;

use App\Charging\Live\LiveChargePoint;
use App\Enum\ChargePointStatus;
use App\Repository\ChargePointLiveRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Current status of one public charge point from MobiData BW (OCPDB). Coordinates are stored as delivered; the API
 * rounds them for points without a register station.
 */
#[ORM\Entity(repositoryClass: ChargePointLiveRepository::class)]
#[ORM\Table(name: 'charge_point_live')]
#[ORM\UniqueConstraint(name: 'uniq_charge_point_live_evse', columns: ['evse_id'])]
class ChargePointLive
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(length: 64)]
    public private(set) string $source = '';

    #[ORM\Column(length: 64)]
    public private(set) string $locationId = '';

    #[ORM\Column(length: 255)]
    public private(set) string $operator = '';

    #[ORM\Column(length: 255)]
    public private(set) string $street = '';

    #[ORM\Column]
    public private(set) float $latitude = 0.0;

    #[ORM\Column]
    public private(set) float $longitude = 0.0;

    #[ORM\Column(nullable: true)]
    public private(set) ?float $maxPowerKw = null;

    #[ORM\Column(length: 16, enumType: ChargePointStatus::class)]
    public private(set) ChargePointStatus $status = ChargePointStatus::Unknown;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public private(set) ?DateTimeImmutable $statusSince = null;

    #[ORM\Column(length: 64, nullable: true)]
    public private(set) ?string $stationExternalId = null;

    public function __construct(
        #[ORM\Column(length: 64)]
        public private(set) string $evseId,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public private(set) DateTimeImmutable $fetchedAt,
    ) {}

    public function record(LiveChargePoint $point, ?string $stationExternalId, DateTimeImmutable $fetchedAt): void
    {
        $this->source = $point->source;
        $this->locationId = $point->locationId;
        $this->operator = mb_substr($point->operator, 0, 255);
        $this->street = mb_substr($point->street, 0, 255);
        $this->latitude = $point->latitude;
        $this->longitude = $point->longitude;
        $this->maxPowerKw = $point->maxPowerKw;
        $this->status = $point->status;
        $this->statusSince = $point->statusSince;
        $this->stationExternalId = $stationExternalId;
        $this->fetchedAt = $fetchedAt;
    }

    /** No answer for too long: the stored status is no longer meaningful */
    public function markUnknown(): void
    {
        $this->status = ChargePointStatus::Unknown;
        $this->statusSince = null;
    }
}
```

`src/Entity/ChargePointStatusChange.php`:

```php
<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ChargePointStatus;
use App\Repository\ChargePointStatusChangeRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** One status change of a charge point; kept for app.charging.live_history_days, never published per point */
#[ORM\Entity(repositoryClass: ChargePointStatusChangeRepository::class)]
#[ORM\Table(name: 'charge_point_status_change')]
#[ORM\Index(name: 'idx_charge_point_status_change_evse', columns: ['evse_id', 'changed_at'])]
class ChargePointStatusChange
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 64)]
        public private(set) string $evseId,
        #[ORM\Column(length: 16, enumType: ChargePointStatus::class)]
        public private(set) ChargePointStatus $status,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public private(set) DateTimeImmutable $changedAt,
    ) {}
}
```

`src/Repository/ChargePointLiveRepository.php` (pattern of `GridForecastRepository`):

```php
<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ChargePointLive;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ChargePointLive> */
final class ChargePointLiveRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChargePointLive::class);
    }

    /** @return array<string, ChargePointLive> */
    public function findAllIndexedByEvseId(): array
    {
        $rows = [];
        foreach ($this->findAll() as $row) {
            $rows[$row->evseId] = $row;
        }

        return $rows;
    }

    /** @return list<ChargePointLive> */
    public function findAllOrdered(): array
    {
        return $this->findBy([], ['evseId' => 'ASC']);
    }

    /** @return list<ChargePointLive> */
    public function findFetchedBefore(DateTimeImmutable $before): array
    {
        /** @var list<ChargePointLive> */
        return $this->createQueryBuilder('p')
            ->where('p.fetchedAt < :before')
            ->setParameter('before', $before)
            ->getQuery()
            ->getResult();
    }

    public function countFetchedSince(DateTimeImmutable $since): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.fetchedAt >= :since')
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function deleteFetchedBefore(DateTimeImmutable $before): int
    {
        return (int) $this->createQueryBuilder('p')
            ->delete()
            ->where('p.fetchedAt < :before')
            ->setParameter('before', $before)
            ->getQuery()
            ->execute();
    }
}
```

`src/Repository/ChargePointStatusChangeRepository.php`:

```php
<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ChargePointStatusChange;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ChargePointStatusChange> */
final class ChargePointStatusChangeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChargePointStatusChange::class);
    }

    /** @return list<ChargePointStatusChange> */
    public function findByEvseId(string $evseId): array
    {
        return $this->findBy(['evseId' => $evseId], ['changedAt' => 'ASC', 'id' => 'ASC']);
    }

    public function deleteBefore(DateTimeImmutable $before): int
    {
        return (int) $this->createQueryBuilder('c')
            ->delete()
            ->where('c.changedAt < :before')
            ->setParameter('before', $before)
            ->getQuery()
            ->execute();
    }
}
```

`src/Migrations/Version20261221100000.php`:

```php
<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Live status of public charge points (MobiData BW) and its history';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');
        $this->addSql('CREATE TABLE charge_point_live (id INT AUTO_INCREMENT NOT NULL, source VARCHAR(64) NOT NULL, location_id VARCHAR(64) NOT NULL, operator VARCHAR(255) NOT NULL, street VARCHAR(255) NOT NULL, latitude DOUBLE PRECISION NOT NULL, longitude DOUBLE PRECISION NOT NULL, max_power_kw DOUBLE PRECISION DEFAULT NULL, status VARCHAR(16) NOT NULL, status_since DATETIME DEFAULT NULL, station_external_id VARCHAR(64) DEFAULT NULL, evse_id VARCHAR(64) NOT NULL, fetched_at DATETIME NOT NULL, UNIQUE INDEX uniq_charge_point_live_evse (evse_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE charge_point_status_change (id INT AUTO_INCREMENT NOT NULL, evse_id VARCHAR(64) NOT NULL, status VARCHAR(16) NOT NULL, changed_at DATETIME NOT NULL, INDEX idx_charge_point_status_change_evse (evse_id, changed_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE charge_point_status_change');
        $this->addSql('DROP TABLE charge_point_live');
    }
}
```

If `tests/Unit/Migrations` has a test that lists or checks every migration (look at it), extend it the same way as for `Version20261220800000`.

- [ ] **Step 4: Run the tests and validate the schema**

Run: `docker compose exec -T php vendor/bin/phpunit tests/Unit/Charging tests/Unit/Migrations`
Expected: OK.
Run: `make check` (includes migrations against MariaDB and `doctrine:schema:validate`). Expected: schema in sync. If `schema:validate` reports a diff, adjust the migration SQL to what `bin/console doctrine:migrations:diff` would generate, never the mapping.

- [ ] **Step 5: Commit**

```bash
make precommit
git add src/Entity/ChargePointLive.php src/Entity/ChargePointStatusChange.php src/Repository/ChargePointLiveRepository.php src/Repository/ChargePointStatusChangeRepository.php src/Migrations/Version20261221100000.php src/Charging/Live/StationMatcher.php tests/Unit/Charging/StationMatcherTest.php
git commit -m "feat(charging): store live charge points and their status changes"
```

---

### Task 4: Updater

**Files:**
- Create: `src/Charging/Live/ChargingLiveUpdater.php`
- Test: `tests/Functional/Charging/ChargingLiveUpdaterTest.php`

**Interfaces:**
- Consumes: everything from Tasks 1–3; `ChargingStationRepository::findAll()`; `ImportRunRepository::save()`; `LocalTime::now()`
- Produces: `ChargingLiveUpdater::update(): ImportRun` (type `ImportType::ChargingLive`)

Test setup: `EstimationTestCase` (time via `static::mockTime(self::NOW)`, NOW = `2026-12-17 11:00:00 UTC`). Register stations from `tests/Fixtures/charging/charging-schwabmuenchen.json` via `ChargingImporter` as in `ChargingApiTest::importCharging()`. The client is replaced in the container with one built on a `MockHttpClient`.

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Functional\Charging;

use App\Charging\Live\ChargingLiveClient;
use App\Charging\Live\ChargingLiveUpdater;
use App\Entity\ChargePointLive;
use App\Enum\ChargePointStatus;
use App\Enum\ImportStatus;
use App\Import\ChargingImporter;
use App\Repository\ChargePointLiveRepository;
use App\Repository\ChargePointStatusChangeRepository;
use App\Tests\Functional\EstimationTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ChargingLiveUpdaterTest extends EstimationTestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/mobidata/';

    /** @var list<MockResponse|string> answers in order; a string is a fixture file */
    private static array $answers = [];

    /** @param list<MockResponse|string> $answers */
    private static function boot(array $answers, string $now = self::NOW): void
    {
        static::mockTime($now);
        static::bootKernel();
        self::$answers = $answers;
        $http = new MockHttpClient(static function (): MockResponse {
            $answer = array_shift(self::$answers) ?? new MockResponse('', ['http_code' => 500]);

            return is_string($answer) ? new MockResponse((string) file_get_contents(self::FIXTURES . $answer)) : $answer;
        });
        static::getContainer()->set(ChargingLiveClient::class, new ChargingLiveClient(
            $http, 'https://api.mobidata-bw.de/ocpdb', 48.1789, 10.7578, 5.0, ['datex2_ecomovement', 'datex2_ewe'],
        ));
        $importer = static::getContainer()->get(ChargingImporter::class);
        static::assertInstanceOf(ChargingImporter::class, $importer);
        $importer->import(json_decode(
            (string) file_get_contents(__DIR__ . '/../../Fixtures/charging/charging-schwabmuenchen.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        ));
    }

    private static function updater(): ChargingLiveUpdater
    {
        $updater = static::getContainer()->get(ChargingLiveUpdater::class);
        static::assertInstanceOf(ChargingLiveUpdater::class, $updater);

        return $updater;
    }

    private static function points(): ChargePointLiveRepository
    {
        $repository = static::getContainer()->get(ChargePointLiveRepository::class);
        static::assertInstanceOf(ChargePointLiveRepository::class, $repository);

        return $repository;
    }

    private static function changes(): ChargePointStatusChangeRepository
    {
        $repository = static::getContainer()->get(ChargePointStatusChangeRepository::class);
        static::assertInstanceOf(ChargePointStatusChangeRepository::class, $repository);

        return $repository;
    }

    private static function point(string $evseId): ChargePointLive
    {
        $point = self::points()->findAllIndexedByEvseId()[$evseId] ?? null;
        static::assertInstanceOf(ChargePointLive::class, $point);

        return $point;
    }

    public function testStoresAndMatchesPoints(): void
    {
        self::boot(['locations-page1.json', 'locations-page2.json']);

        $run = self::updater()->update();

        static::assertSame(ImportStatus::Success, $run->status);
        static::assertSame(5, $run->rowCount);
        static::assertSame('5 live charge points, 2 without a register station, 2 skipped', $run->message);
        static::assertSame('900001', self::point('DE*EWE*E012853S01*01')->stationExternalId);
        static::assertSame('900002', self::point('DE*ONE*EB36E')->stationExternalId);
        static::assertNull(self::point('CH*ECUEAAA')->stationExternalId);
        static::assertSame(ChargePointStatus::Occupied, self::point('DE*EWE*E012853S01*02')->status);
        static::assertSame('2026-12-17 11:00:00', self::point('CH*ECUEAAA')->fetchedAt->format('Y-m-d H:i:s'));
        // A new point gets its first history row at its last status change
        $history = self::changes()->findByEvseId('DE*EWE*E012853S01*01');
        static::assertCount(1, $history);
        static::assertSame('2026-12-17 10:30:00', $history[0]->changedAt->format('Y-m-d H:i:s'));
    }

    public function testAddsHistoryOnlyOnChange(): void
    {
        $changed = str_replace(
            '"status": "CHARGING", "last_updated": "2026-12-17T10:50:00Z"',
            '"status": "AVAILABLE", "last_updated": "2026-12-17T11:05:00Z"',
            (string) file_get_contents(self::FIXTURES . 'locations-page1.json'),
        );
        self::boot(['locations-page1.json', 'locations-page2.json', new MockResponse($changed), 'locations-page2.json']);
        self::updater()->update();

        self::updater()->update();

        static::assertCount(1, self::changes()->findByEvseId('DE*EWE*E012853S01*01'));
        $history = self::changes()->findByEvseId('DE*EWE*E012853S01*02');
        static::assertSame(
            [ChargePointStatus::Occupied, ChargePointStatus::Available],
            array_map(static fn($c) => $c->status, $history),
        );
    }

    public function testFailureKeepsStoredState(): void
    {
        self::boot(['locations-page1.json', 'locations-page2.json', new MockResponse('', ['http_code' => 503])]);
        self::updater()->update();

        $run = self::updater()->update();

        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertStringContainsString('HTTP 503', (string) $run->message);
        static::assertCount(5, self::points()->findAll());
    }

    public function testEmptyAnswerKeepsFreshState(): void
    {
        self::boot([
            'locations-page1.json',
            'locations-page2.json',
            new MockResponse('{"items": [], "next_path": null}'),
        ]);
        self::updater()->update();

        $run = self::updater()->update();

        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertSame('0 live charge points, keeping the stored state', $run->message);
        static::assertSame(ChargePointStatus::Available, self::point('DE*EWE*E012853S01*01')->status);
    }

    public function testStalePointsTurnUnknownAndOldOnesAreDropped(): void
    {
        $empty = new MockResponse('{"items": [], "next_path": null}');
        self::boot(['locations-page1.json', 'locations-page2.json', $empty, clone $empty]);
        self::updater()->update();

        // 25 hours later: nothing fresh is stored any more, so an empty answer is accepted
        static::mockTime('2026-12-18 12:00:00 UTC');
        $run = self::updater()->update();
        static::assertSame(ImportStatus::Success, $run->status);
        static::assertSame(ChargePointStatus::Unknown, self::point('DE*EWE*E012853S01*01')->status);
        $history = self::changes()->findByEvseId('DE*EWE*E012853S01*01');
        static::assertSame(ChargePointStatus::Unknown, $history[array_key_last($history)]->status);

        // 31 days after the last fetch: gone
        static::mockTime('2027-01-17 12:00:00 UTC');
        self::updater()->update();
        static::assertCount(0, self::points()->findAll());
    }

    public function testHistoryOlderThan90DaysIsDeleted(): void
    {
        self::boot([
            'locations-page1.json',
            'locations-page2.json',
            'locations-page1.json',
            'locations-page2.json',
        ]);
        self::updater()->update();

        static::mockTime('2027-03-20 12:00:00 UTC');
        self::updater()->update();

        // The first rows (17.12.2026) are older than 90 days; the points themselves are fresh again
        static::assertCount(0, self::changes()->findByEvseId('DE*EWE*E012853S01*01'));
        static::assertCount(5, self::points()->findAll());
    }
}
```

If `mockTime()` after `bootKernel()` does not reach the clock in the container, follow how `ForecastUpdaterTest` moves time between runs and use the same mechanism.

- [ ] **Step 2: Run it to see it fail**

Run: `docker compose exec -T php vendor/bin/phpunit tests/Functional/Charging/ChargingLiveUpdaterTest.php`
Expected: FAIL, class `ChargingLiveUpdater` not found.

- [ ] **Step 3: Implement**

```php
<?php

declare(strict_types=1);

namespace App\Charging\Live;

use App\Api\LocalTime;
use App\Entity\ChargePointLive;
use App\Entity\ChargePointStatusChange;
use App\Entity\ImportRun;
use App\Enum\ChargePointStatus;
use App\Enum\ImportType;
use App\Repository\ChargePointLiveRepository;
use App\Repository\ChargePointStatusChangeRepository;
use App\Repository\ChargingStationRepository;
use App\Repository\ImportRunRepository;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;

/**
 * Called every 10 minutes by its own cron: stores the live status of the charge points around the town, matches them
 * to the register stations and keeps every status change for app.charging.live_history_days.
 */
final readonly class ChargingLiveUpdater
{
    public function __construct(
        private ChargingLiveClient $client,
        private ChargePointLiveRepository $points,
        private ChargePointStatusChangeRepository $changes,
        private ChargingStationRepository $stations,
        private ImportRunRepository $importRuns,
        private EntityManagerInterface $entityManager,
        private LocalTime $time,
        private LoggerInterface $logger,
        #[Autowire('%app.charging.live_match_m%')]
        private float $matchMeters,
        #[Autowire('%app.charging.live_stale_hours%')]
        private int $staleHours,
        #[Autowire('%app.charging.live_drop_days%')]
        private int $dropDays,
        #[Autowire('%app.charging.live_history_days%')]
        private int $historyDays,
    ) {}

    public function update(): ImportRun
    {
        // Stored like every other timestamp: UTC wall time in a zone-less DATETIME column
        $now = $this->time->now()->setTimezone(new DateTimeZone('UTC'));
        $run = new ImportRun(ImportType::ChargingLive, $now);
        try {
            $result = $this->client->fetch();
        } catch (RuntimeException|HttpException $exception) {
            $run->fail('MobiData BW: ' . $exception->getMessage(), $now);
            $this->importRuns->save($run);

            return $run;
        }
        $staleBefore = $now->modify(sprintf('-%d hours', $this->staleHours));
        if ([] === $result['points'] && $this->points->countFetchedSince($staleBefore) > 0) {
            $run->fail('0 live charge points, keeping the stored state', $now);
            $this->importRuns->save($run);

            return $run;
        }

        $stations = $this->stations->findAll();
        $existing = $this->points->findAllIndexedByEvseId();
        $unmatched = 0;
        foreach ($result['points'] as $point) {
            $row = $existing[$point->evseId] ?? null;
            $changed = null === $row || $row->status !== $point->status;
            if (null === $row) {
                $row = new ChargePointLive($point->evseId, $now);
                $this->entityManager->persist($row);
                $existing[$point->evseId] = $row;
            }
            $stationId = StationMatcher::nearest($point->latitude, $point->longitude, $stations, $this->matchMeters);
            $row->record($point, $stationId, $now);
            if ($changed) {
                $this->entityManager->persist(new ChargePointStatusChange(
                    $point->evseId,
                    $point->status,
                    $point->statusSince ?? $now,
                ));
            }
            if (null === $stationId) {
                $unmatched++;
                $this->logger->info('Live charge point without register station: {evse} ({operator}, {street})', [
                    'evse' => $point->evseId,
                    'operator' => $point->operator,
                    'street' => $point->street,
                ]);
            }
        }
        foreach ($this->points->findFetchedBefore($staleBefore) as $row) {
            if (ChargePointStatus::Unknown !== $row->status) {
                $row->markUnknown();
                $this->entityManager->persist(new ChargePointStatusChange($row->evseId, ChargePointStatus::Unknown, $now));
            }
        }
        $this->entityManager->flush();
        $this->points->deleteFetchedBefore($now->modify(sprintf('-%d days', $this->dropDays)));
        $this->changes->deleteBefore($now->modify(sprintf('-%d days', $this->historyDays)));

        $count = count($result['points']);
        $run->succeed($count, $now, sprintf(
            '%d live charge points, %d without a register station, %d skipped',
            $count,
            $unmatched,
            $result['skipped'],
        ));
        $this->importRuns->save($run);

        return $run;
    }
}
```

Note: two EVSEs with the same id in one answer would create two rows; `$existing[...] = $row` above prevents that.

- [ ] **Step 4: Run the test, it passes**

Run: `docker compose exec -T php vendor/bin/phpunit tests/Functional/Charging/ChargingLiveUpdaterTest.php`
Expected: OK (6 tests).

- [ ] **Step 5: Commit**

```bash
make precommit
git add src/Charging/Live/ChargingLiveUpdater.php tests/Functional/Charging/ChargingLiveUpdaterTest.php
git commit -m "feat(charging): update the live status and keep its history"
```

---

### Task 5: Cron route and status page entry

**Files:**
- Create: `src/Controller/Internal/ChargingCronController.php`
- Modify: `src/Monitoring/SourceStatus.php` (constructor, `sources()` after the `charging` entry)
- Test: `tests/Functional/Internal/ChargingCronTest.php`, extend `tests/Functional/Monitoring/*SourceStatus*Test.php` (the existing test of `SourceStatus`; find it with `grep -rl SourceStatus tests/Functional/Monitoring`)

**Interfaces:**
- Consumes: `ChargingLiveUpdater::update()` (Task 4)
- Produces: route `internal_cron_charging` at `/api/internal/cron/charging` (GET, POST); status entry key `chargingLive`, label `Ladesäulen-Status (MobiData BW)`

- [ ] **Step 1: Write the failing tests**

`tests/Functional/Internal/ChargingCronTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Functional\Internal;

use App\Charging\Live\ChargingLiveClient;
use App\Tests\Functional\EstimationTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ChargingCronTest extends EstimationTestCase
{
    private static function mockMobiData(MockResponse ...$responses): void
    {
        static::getContainer()->set(ChargingLiveClient::class, new ChargingLiveClient(
            new MockHttpClient($responses),
            'https://api.mobidata-bw.de/ocpdb',
            48.1789,
            10.7578,
            5.0,
            ['datex2_ecomovement', 'datex2_ewe'],
        ));
    }

    public function testRequiresCronToken(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/internal/cron/charging?token=wrong');
        static::assertResponseStatusCodeSame(401);
        $client->request('GET', '/api/internal/cron/charging?token=test-import-token');
        static::assertResponseStatusCodeSame(401);
    }

    public function testRunsTheUpdate(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        $fixtures = __DIR__ . '/../../Fixtures/mobidata/';
        self::mockMobiData(
            new MockResponse((string) file_get_contents($fixtures . 'locations-page1.json')),
            new MockResponse((string) file_get_contents($fixtures . 'locations-page2.json')),
        );

        $client->request('GET', '/api/internal/cron/charging?token=test-cron-token');

        static::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        static::assertSame('success', $data['status']);
        static::assertSame(5, $data['rowCount']);
    }

    public function testReportsFailureWith502(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        self::mockMobiData(new MockResponse('', ['http_code' => 500]));

        $client->request('GET', '/api/internal/cron/charging?token=test-cron-token');

        static::assertResponseStatusCodeSame(502);
    }
}
```

Use the exact 401 behaviour `CronTest::testCronRequiresToken()` asserts for the irradiance cron.

In the existing `SourceStatus` test add: no run → `unknown`; success 20 minutes ago → `green`; success 45 minutes ago → `yellow`; success 3 hours ago → `red`; last run failed but success 20 minutes ago → `yellow`. Build the `ImportRun` rows with `ImportType::ChargingLive` the way the test already does for `Irradiance`.

- [ ] **Step 2: Run them to see them fail**

Run: `docker compose exec -T php vendor/bin/phpunit tests/Functional/Internal/ChargingCronTest.php tests/Functional/Monitoring`
Expected: FAIL (404 for the route, missing status entry).

- [ ] **Step 3: Implement**

`src/Controller/Internal/ChargingCronController.php`:

```php
<?php

declare(strict_types=1);

namespace App\Controller\Internal;

use App\Charging\Live\ChargingLiveUpdater;
use App\Enum\ImportStatus;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Called by its own all-inkl cronjob every 10 minutes (cron token as query parameter): live status of the charge
 * points from MobiData BW. Kept apart from the irradiance cron so a failure here never touches the estimate.
 */
final readonly class ChargingCronController
{
    public function __construct(
        private ChargingLiveUpdater $updater,
    ) {}

    #[Route('/api/internal/cron/charging', name: 'internal_cron_charging', methods: ['GET', 'POST'])]
    public function __invoke(): JsonResponse
    {
        ignore_user_abort(true);
        $run = $this->updater->update();

        return new JsonResponse(
            ['status' => $run->status->value, 'rowCount' => $run->rowCount, 'message' => $run->message],
            ImportStatus::Success === $run->status ? 200 : 502,
        );
    }
}
```

`config/packages/singoldstrom.yaml`, next to the other `app.status.*` values:

```yaml
    # Ladesäulen-Status (Cron alle 10 Minuten): gelb nach 30 Minuten ohne Erfolg, rot nach 2 Stunden
    app.status.charging_live_warn_minutes: 30
    app.status.charging_live_error_minutes: 120
```

`src/Monitoring/SourceStatus.php`: two constructor parameters

```php
        #[Autowire('%app.status.charging_live_warn_minutes%')]
        private int $chargingLiveWarnMinutes,
        #[Autowire('%app.status.charging_live_error_minutes%')]
        private int $chargingLiveErrorMinutes,
```

and in `sources()` after the `charging` entry:

```php
            $this->import(
                'chargingLive',
                'Ladesäulen-Status (MobiData BW)',
                ImportType::ChargingLive,
                $this->chargingLiveWarnMinutes * 60,
                $this->chargingLiveErrorMinutes * 60,
                false,
            ),
```

If the frontend `StatusPage` has a fixed list of keys or a test with the number of sources, add `chargingLive` there and in `frontend/src/test/fixtures.ts`.

- [ ] **Step 4: Run the tests, they pass**

Run: `docker compose exec -T php vendor/bin/phpunit tests/Functional/Internal tests/Functional/Monitoring`
Expected: OK.

- [ ] **Step 5: Commit**

```bash
make precommit
git add src/Controller/Internal/ChargingCronController.php src/Monitoring/SourceStatus.php config/packages/singoldstrom.yaml tests/Functional/Internal/ChargingCronTest.php tests/Functional/Monitoring
git commit -m "feat(charging): add the cron route and status entry for the live status"
```

---

### Task 6: API: live block, live-only stations, source

**Files:**
- Modify: `src/Api/ChargingProvider.php`, `src/Controller/Api/DashboardController.php:109`, `src/Api/MetaProvider.php` (after the `charging` source)
- Test: `tests/Functional/Api/ChargingApiTest.php`, the existing meta test (find with `grep -rl "'/api/meta'" tests`)

**Interfaces:**
- Consumes: `ChargePointLiveRepository::findAllOrdered()`, `ImportRunRepository::findLatestSuccessful(ImportType::ChargingLive)`, `LocalTime::format()`
- Produces (JSON, consumed by Task 7):
  - every feature: `properties.origin: 'register' | 'live'`, `properties.live: null | { available, occupied, outOfService, unknown: int, points: list<{status: 'available'|'occupied'|'outOfService'|'unknown', since: ?string, powerKw: ?float}>, fetchedAt: string }`
  - live-only feature: `id: 'live-<locationId>'`, coordinates rounded to 3 decimals, `street` without house number, `postalCode: ''`, `city: ''`, `connectors: []`, `commissionedAt: null`
  - root: `liveSource: { name: 'MobiData BW', fetchedAt: ?string }`
  - `/api/meta` source `{ key: 'charging-live', name: 'Ladesäulen-Status (OCPDB)', publisher: 'MobiData BW', url: 'https://www.mobidata-bw.de/dataset/e-ladesaulen', license: 'Datenlizenz Deutschland – Namensnennung 2.0; Eco-Movement, CC BY 4.0; EWE, CC0' }`

- [ ] **Step 1: Write the failing tests**

Add to `tests/Functional/Api/ChargingApiTest.php` (reuse `importCharging()`; create live rows directly through the entity manager):

```php
    private static function live(
        string $evseId,
        string $locationId,
        float $lat,
        float $lon,
        ChargePointStatus $status,
        ?string $stationId,
        string $fetchedAt = '2026-12-17 10:55:00',
        string $street = 'Lindenweg 7',
        ?float $powerKw = 11.0,
    ): void {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);
        $row = new ChargePointLive($evseId, new DateTimeImmutable($fetchedAt));
        $row->record(new LiveChargePoint(
            $evseId, 'datex2_ecomovement', $locationId, 'eCarUp AG', $street, $lat, $lon, $powerKw, $status,
            new DateTimeImmutable('2026-12-17 09:00:00'),
        ), $stationId, new DateTimeImmutable($fetchedAt));
        $em->persist($row);
        $em->flush();
    }

    private static function successfulLiveRun(string $at): void
    {
        $runs = static::getContainer()->get(ImportRunRepository::class);
        static::assertInstanceOf(ImportRunRepository::class, $runs);
        $run = new ImportRun(ImportType::ChargingLive, new DateTimeImmutable($at));
        $run->succeed(3, new DateTimeImmutable($at));
        $runs->save($run);
    }

    public function testLiveBlockOnRegisterStations(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importCharging();
        self::live('E1', 'L1', 48.1792, 10.7581, ChargePointStatus::Available, '900001');
        self::live('E2', 'L1', 48.1792, 10.7581, ChargePointStatus::Occupied, '900001');
        // Not fetched for more than 24 hours: counts as unknown
        self::live('E3', 'L1', 48.1792, 10.7581, ChargePointStatus::Available, '900001', '2026-12-16 09:00:00');
        self::successfulLiveRun('2026-12-17 10:55:00');

        $client->request('GET', '/api/charging-stations');
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        $byId = array_column($data['features'], null, 'id');

        $live = $byId['900001']['properties']['live'];
        static::assertSame('register', $byId['900001']['properties']['origin']);
        static::assertSame([1, 1, 0, 1], [$live['available'], $live['occupied'], $live['outOfService'], $live['unknown']]);
        static::assertSame('unknown', $live['points'][2]['status']);
        static::assertNull($live['points'][2]['since']);
        static::assertSame('2026-12-16T10:00:00+01:00', $live['fetchedAt']);
        static::assertNull($byId['900002']['properties']['live']);
        static::assertSame(['name' => 'MobiData BW', 'fetchedAt' => '2026-12-17T11:55:00+01:00'], $data['liveSource']);
        static::assertResponseHeaderSame('Cache-Control', 'max-age=300, public');
    }

    public function testLiveOnlyStationIsRoundedAndHasNoHouseNumber(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importCharging();
        self::live('E4', 'L2', 48.185123, 10.770456, ChargePointStatus::Available, null, street: 'Lindenweg 7a', powerKw: 50.0);
        self::live('E5', 'L2', 48.185123, 10.770456, ChargePointStatus::OutOfService, null, street: 'Lindenweg 7a');

        $client->request('GET', '/api/charging-stations');
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        $byId = array_column($data['features'], null, 'id');

        $feature = $byId['live-L2'];
        static::assertSame([10.77, 48.185], $feature['geometry']['coordinates']);
        static::assertSame('live', $feature['properties']['origin']);
        static::assertSame('Lindenweg', $feature['properties']['street']);
        static::assertSame('', $feature['properties']['postalCode']);
        static::assertSame(2, $feature['properties']['chargePoints']);
        static::assertSame(50.0, $feature['properties']['powerKw']);
        static::assertSame('fast', $feature['properties']['type']);
        static::assertNull($data['liveSource']['fetchedAt']);
    }

    public function testSummaryCountsTheRegisterOnly(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        self::importCharging();
        $client->request('GET', '/api/summary');
        $before = $client->getResponse()->getContent();
        self::live('E4', 'L2', 48.185123, 10.770456, ChargePointStatus::Available, null);
        $client->request('GET', '/api/summary');

        static::assertSame($before, $client->getResponse()->getContent());
    }
```

In `testSummaryCountsTheRegisterOnly` use the summary route that `testSummaryAndBuildoutContainCharging()` already calls if it is not `/api/summary`. Imports: `ChargePointLive`, `LiveChargePoint`, `ChargePointStatus`, `ImportRun`, `ImportType`, `ImportRunRepository`, `EntityManagerInterface`, `DateTimeImmutable`. Check the exact `Cache-Control` string Symfony emits with `assertResponseHeaderSame` against the existing 3600 value first and keep the same order.

In the meta test add an assertion that a source with key `charging-live` and publisher `MobiData BW` exists.

- [ ] **Step 2: Run them to see them fail**

Run: `docker compose exec -T php vendor/bin/phpunit tests/Functional/Api/ChargingApiTest.php`
Expected: FAIL (missing `live`, `origin`, `liveSource`).

- [ ] **Step 3: Implement**

`src/Controller/Api/DashboardController.php:109`: `#[Cache(maxage: 300, public: true)]`.

`src/Api/ChargingProvider.php` — constructor and `featureCollection()`; keep `summary()` and `byYear()` untouched:

```php
    public function __construct(
        private ChargingStationRepository $stations,
        private ChargePointLiveRepository $livePoints,
        private ImportRunRepository $importRuns,
        private LocalTime $time,
        #[Autowire('%app.charging.live_stale_hours%')]
        private int $staleHours,
        #[Autowire('%app.charging.live_fast_kw%')]
        private float $fastKw,
    ) {}

    /**
     * Register stations with their live status, plus live charge points without a register station. Those are
     * grouped by OCPDB location, without house number and with the position rounded to about 100 m: the operator can
     * be a sharing platform behind which a private wallbox stands.
     *
     * @return array{type: 'FeatureCollection', features: list<array<string, mixed>>, liveSource: array{name: string, fetchedAt: ?string}}
     */
    public function featureCollection(): array
    {
        $staleBefore = $this->time->now()->setTimezone(new DateTimeZone('UTC'))->modify(sprintf('-%d hours', $this->staleHours));
        $byStation = [];
        $byLocation = [];
        foreach ($this->livePoints->findAllOrdered() as $point) {
            if (null !== $point->stationExternalId) {
                $byStation[$point->stationExternalId][] = $point;
            } else {
                $byLocation[$point->locationId][] = $point;
            }
        }
        $features = array_map(fn(ChargingStation $station): array => [
            'type' => 'Feature',
            'id' => $station->externalId,
            'geometry' => ['type' => 'Point', 'coordinates' => [$station->longitude, $station->latitude]],
            'properties' => [
                'operator' => $station->operator,
                'street' => $station->street,
                'postalCode' => $station->postalCode,
                'city' => $station->city,
                'powerKw' => $station->totalPowerKw,
                'chargePoints' => $station->chargePointCount,
                'connectors' => $station->connectorTypes,
                'type' => $station->type->value,
                'commissionedAt' => $station->commissionedAt?->format('Y-m-d'),
                'origin' => 'register',
                'live' => $this->live($byStation[$station->externalId] ?? [], $staleBefore),
            ],
        ], $this->stations->findAllOrdered());
        ksort($byLocation);
        foreach ($byLocation as $locationId => $points) {
            $features[] = $this->liveOnly((string) $locationId, $points, $staleBefore);
        }
        $run = $this->importRuns->findLatestSuccessful(ImportType::ChargingLive);

        return [
            'type' => 'FeatureCollection',
            'features' => $features,
            'liveSource' => [
                'name' => 'MobiData BW',
                'fetchedAt' => null === $run ? null : $this->time->format($run->finishedAt ?? $run->startedAt),
            ],
        ];
    }

    /**
     * @param list<ChargePointLive> $points
     *
     * @return ?array{available: int, occupied: int, outOfService: int, unknown: int, points: list<array{status: string, since: ?string, powerKw: ?float}>, fetchedAt: string}
     */
    private function live(array $points, DateTimeImmutable $staleBefore): ?array
    {
        if ([] === $points) {
            return null;
        }
        $counts = ['available' => 0, 'occupied' => 0, 'outOfService' => 0, 'unknown' => 0];
        $list = [];
        $oldest = $points[0]->fetchedAt;
        foreach ($points as $point) {
            $status = $point->fetchedAt < $staleBefore ? ChargePointStatus::Unknown : $point->status;
            $counts[$status->key()]++;
            $list[] = [
                'status' => $status->key(),
                'since' => ChargePointStatus::Unknown === $status || null === $point->statusSince
                    ? null
                    : $this->time->format($point->statusSince),
                'powerKw' => $point->maxPowerKw,
            ];
            $oldest = min($oldest, $point->fetchedAt);
        }

        return [...$counts, 'points' => $list, 'fetchedAt' => $this->time->format($oldest)];
    }

    /**
     * @param non-empty-list<ChargePointLive> $points
     *
     * @return array<string, mixed>
     */
    private function liveOnly(string $locationId, array $points, DateTimeImmutable $staleBefore): array
    {
        $count = count($points);
        $latitude = array_sum(array_map(static fn(ChargePointLive $p): float => $p->latitude, $points)) / $count;
        $longitude = array_sum(array_map(static fn(ChargePointLive $p): float => $p->longitude, $points)) / $count;
        $power = max(array_map(static fn(ChargePointLive $p): float => $p->maxPowerKw ?? 0.0, $points));

        return [
            'type' => 'Feature',
            'id' => 'live-' . $locationId,
            'geometry' => ['type' => 'Point', 'coordinates' => [round($longitude, 3), round($latitude, 3)]],
            'properties' => [
                'operator' => $points[0]->operator,
                'street' => self::withoutHouseNumber($points[0]->street),
                'postalCode' => '',
                'city' => '',
                'powerKw' => $power,
                'chargePoints' => $count,
                'connectors' => [],
                'type' => ($power > $this->fastKw ? ChargingType::Fast : ChargingType::Normal)->value,
                'commissionedAt' => null,
                'origin' => 'live',
                'live' => $this->live($points, $staleBefore),
            ],
        ];
    }

    /** "Lindenweg 7a" → "Lindenweg" */
    private static function withoutHouseNumber(string $street): string
    {
        return trim((string) preg_replace('/\s*\d.*$/u', '', $street));
    }
```

`DateTimeImmutable` comparisons with `min()` work on objects of the same class; if Mago objects, replace with an explicit `if ($point->fetchedAt < $oldest)`.

`src/Api/MetaProvider.php`, after the `charging` source:

```php
                [
                    'key' => 'charging-live',
                    'name' => 'Ladesäulen-Status (OCPDB)',
                    'publisher' => 'MobiData BW',
                    'url' => 'https://www.mobidata-bw.de/dataset/e-ladesaulen',
                    'license' => 'Datenlizenz Deutschland – Namensnennung 2.0; Eco-Movement, CC BY 4.0; EWE, CC0',
                ],
```

If `OpenApiTest` or an OpenAPI document describes `/api/charging-stations` or `/api/meta`, add `origin`, `live` and `liveSource` there.

- [ ] **Step 4: Run the tests, they pass**

Run: `docker compose exec -T php vendor/bin/phpunit tests/Functional/Api`
Expected: OK.

- [ ] **Step 5: Commit**

```bash
make precommit
git add src/Api/ChargingProvider.php src/Controller/Api/DashboardController.php src/Api/MetaProvider.php tests/Functional/Api
git commit -m "feat(api): add the live status to the charging stations"
```

---

### Task 7: Frontend types and live helpers

**Files:**
- Modify: `frontend/src/api/types.ts:260-280`, `frontend/src/test/fixtures.ts` (`chargingStations`)
- Create: `frontend/src/components/charging/liveStatus.ts`, `frontend/src/components/charging/liveStatus.test.ts`

**Interfaces:**
- Consumes: JSON from Task 6
- Produces:
  - types `ChargePointStatus = 'available' | 'occupied' | 'outOfService' | 'unknown'`, `ChargingLive`, `ChargingLiveSource`; `ChargingStationFeature.properties.origin: 'register' | 'live'`, `.live: ChargingLive | null`; `ChargingStations.liveSource: ChargingLiveSource`
  - `liveLevel(live: ChargingLive | null): 'available' | 'occupied' | 'inactive' | null`
  - `isLiveStale(source: ChargingLiveSource, now: Date, maxMinutes?: number): boolean` (default 30)
  - `minutesSince(iso: string, now: Date): number`
  - `STATUS_LABEL: Record<ChargePointStatus, string>`
  - `sinceText(status: ChargePointStatus, since: string | null, now: Date): string`
  - `livePointCount(stations: ChargingStations): { live: number; total: number }`

- [ ] **Step 1: Types**

In `frontend/src/api/types.ts`:

```ts
/** Live-Status eines Ladepunkts (MobiData BW); unknown auch, wenn der Ladepunkt seit 24 Stunden fehlt */
export type ChargePointStatus = 'available' | 'occupied' | 'outOfService' | 'unknown';

export interface ChargingLive {
  available: number;
  occupied: number;
  outOfService: number;
  unknown: number;
  /** since: letzte Statusänderung, null bei unknown */
  points: { status: ChargePointStatus; since: string | null; powerKw: number | null }[];
  /** ältester Abruf der Ladepunkte dieses Standorts */
  fetchedAt: string;
}

export interface ChargingLiveSource {
  name: string;
  /** letzter erfolgreicher Abruf, null wenn es noch keinen gab */
  fetchedAt: string | null;
}
```

Extend `ChargingStationFeature.properties` with `origin: 'register' | 'live';` and `live: ChargingLive | null;`, and `ChargingStations` with `liveSource: ChargingLiveSource;`. Update `chargingStations` in `frontend/src/test/fixtures.ts`: every existing feature gets `origin: 'register', live: null`; give the first feature a `live` block with one `available` and one `occupied` point (`fetchedAt` 5 minutes before the fixture's "now" — check which date the other fixtures use and stay consistent); add one feature `id: 'live-L2'`, `origin: 'live'`, `street: 'Lindenweg'`, `postalCode: ''`, `city: ''`, `connectors: []`, `commissionedAt: null`, `live` with one `outOfService` point; `liveSource: { name: 'MobiData BW', fetchedAt: <same as first live block> }`.

Run `docker compose exec -T node npx tsc --noEmit` (or the `typecheck` target of `make precommit`); fix every place the compiler names.

- [ ] **Step 2: Write the failing helper test**

```ts
import { describe, expect, it } from 'vitest';
import type { ChargingLive, ChargingStations } from '../../api/types';
import { isLiveStale, liveLevel, livePointCount, minutesSince, sinceText, STATUS_LABEL } from './liveStatus';

const live = (counts: Partial<ChargingLive>): ChargingLive => ({
  available: 0,
  occupied: 0,
  outOfService: 0,
  unknown: 0,
  points: [],
  fetchedAt: '2026-12-21T10:00:00+01:00',
  ...counts,
});

const NOW = new Date('2026-12-21T10:10:00+01:00');

describe('liveLevel', () => {
  it('is null without live data', () => expect(liveLevel(null)).toBeNull());
  it('is available when one point is free', () => expect(liveLevel(live({ available: 1, occupied: 3 }))).toBe('available'));
  it('is occupied when none is free and one is occupied', () => expect(liveLevel(live({ occupied: 1, outOfService: 1 }))).toBe('occupied'));
  it('is inactive otherwise', () => expect(liveLevel(live({ outOfService: 1, unknown: 1 }))).toBe('inactive'));
});

describe('isLiveStale', () => {
  it('is stale without any fetch', () => expect(isLiveStale({ name: 'MobiData BW', fetchedAt: null }, NOW)).toBe(true));
  it('is fresh at 30 minutes', () =>
    expect(isLiveStale({ name: 'MobiData BW', fetchedAt: '2026-12-21T09:40:00+01:00' }, NOW)).toBe(false));
  it('is stale after 30 minutes', () =>
    expect(isLiveStale({ name: 'MobiData BW', fetchedAt: '2026-12-21T09:39:00+01:00' }, NOW)).toBe(true));
});

describe('texts', () => {
  it('counts minutes', () => expect(minutesSince('2026-12-21T10:06:00+01:00', NOW)).toBe(4));
  it('labels status', () => expect(STATUS_LABEL.outOfService).toBe('außer Betrieb'));
  it('shows the time for today', () => expect(sinceText('available', '2026-12-21T08:05:00+01:00', NOW)).toBe('frei seit 08:05 Uhr'));
  it('shows the date for earlier days', () => expect(sinceText('occupied', '2026-12-18T23:47:00+01:00', NOW)).toBe('belegt seit 18.12.'));
  it('shows the label alone without time', () => expect(sinceText('unknown', null, NOW)).toBe('unbekannt'));
});

describe('livePointCount', () => {
  it('counts register points and those with live data', () => {
    const stations = {
      type: 'FeatureCollection',
      liveSource: { name: 'MobiData BW', fetchedAt: null },
      features: [
        { properties: { origin: 'register', chargePoints: 4, live: live({ available: 2 }) } },
        { properties: { origin: 'register', chargePoints: 2, live: null } },
        { properties: { origin: 'live', chargePoints: 3, live: live({ available: 3 }) } },
      ],
    } as unknown as ChargingStations;
    expect(livePointCount(stations)).toEqual({ live: 5, total: 9 });
  });
});
```

`livePointCount`: `total` = register charge points + charge points of live-only features; `live` = sum of `available + occupied + outOfService + unknown` over all features with `live`.

- [ ] **Step 3: Run it to see it fail**

Run: `docker compose exec -T node npx vitest run src/components/charging/liveStatus.test.ts`
Expected: FAIL, module not found.

- [ ] **Step 4: Implement**

```ts
import type { ChargePointStatus, ChargingLive, ChargingLiveSource, ChargingStations } from '../../api/types';

export type LiveLevel = 'available' | 'occupied' | 'inactive';

export const STATUS_LABEL: Record<ChargePointStatus, string> = {
  available: 'frei',
  occupied: 'belegt',
  outOfService: 'außer Betrieb',
  unknown: 'unbekannt',
};

/** Farbe des Markers: frei vor belegt vor allem anderen */
export function liveLevel(live: ChargingLive | null): LiveLevel | null {
  if (!live) return null;
  if (live.available > 0) return 'available';
  if (live.occupied > 0) return 'occupied';
  return 'inactive';
}

export function minutesSince(iso: string, now: Date): number {
  return Math.max(0, Math.floor((now.getTime() - new Date(iso).getTime()) / 60_000));
}

/** Ohne erfolgreichen Abruf in den letzten 30 Minuten zeigt die Seite keinen Live-Status mehr an */
export function isLiveStale(source: ChargingLiveSource, now: Date, maxMinutes = 30): boolean {
  return source.fetchedAt === null || minutesSince(source.fetchedAt, now) > maxMinutes;
}

const DAY = new Intl.DateTimeFormat('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'Europe/Berlin' });
const TIME = new Intl.DateTimeFormat('de-DE', { hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Berlin' });
const SHORT_DATE = new Intl.DateTimeFormat('de-DE', { day: '2-digit', month: '2-digit', timeZone: 'Europe/Berlin' });

/** „frei seit 08:05 Uhr“ für heute, „belegt seit 18.12.“ für frühere Tage */
export function sinceText(status: ChargePointStatus, since: string | null, now: Date): string {
  const label = STATUS_LABEL[status];
  if (since === null) return label;
  const date = new Date(since);
  return DAY.format(date) === DAY.format(now) ? `${label} seit ${TIME.format(date)} Uhr` : `${label} seit ${SHORT_DATE.format(date)}.`;
}

export function livePointCount(stations: ChargingStations): { live: number; total: number } {
  let live = 0;
  let total = 0;
  for (const { properties } of stations.features) {
    total += properties.chargePoints;
    if (properties.live) {
      live += properties.live.available + properties.live.occupied + properties.live.outOfService + properties.live.unknown;
    }
  }
  return { live, total };
}
```

Check: `SHORT_DATE.format` returns `18.12.` already in some ICU versions; if the test shows `18.12..`, drop the trailing `.` in the template.

- [ ] **Step 5: Run the test, it passes**

Run: `docker compose exec -T node npx vitest run src/components/charging/liveStatus.test.ts`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
make precommit
git add frontend/src/api/types.ts frontend/src/test/fixtures.ts frontend/src/components/charging/liveStatus.ts frontend/src/components/charging/liveStatus.test.ts
git commit -m "feat(frontend): add types and helpers for the live charging status"
```

---

### Task 8: Map, details, filter and notices on `/ladesaeulen`

**Files:**
- Modify: `frontend/src/hooks/useThemeColors.ts`, `frontend/src/components/charging/StationMap.tsx`, `StationDetails.tsx`, `ChargingSection.tsx`, `chargingFigures.ts`, `frontend/src/pages/ChargingPage.tsx`, `frontend/src/pages/PlantMapPage.tsx`
- Test: `frontend/src/components/charging/ChargingSection.test.tsx`, `frontend/src/pages/ChargingPage.test.tsx`, `frontend/src/pages/PlantMapPage.test.tsx`

**Interfaces:**
- Consumes: Task 7 helpers and types
- Produces: `ChargingSection` props `{ stations: ChargingStations; now?: Date }` (`now` for tests; default `new Date()`); `StationDetails` props `{ station; stale: boolean; now: Date }`; `StationMap` props add `stale: boolean`

Marker: the spec asks for "a small colour dot at the marker". Leaflet `CircleMarker` cannot draw a second dot at a pixel offset without a custom icon, so the status is shown as the marker's ring (`pathOptions.color`, weight 3); fill stays the charging type colour. Record this in the spec (section 5) in the same commit.

- [ ] **Step 1: Write the failing tests**

In `ChargingSection.test.tsx` (render with the fixture from Task 7 and `now` 5 minutes after its `fetchedAt`):

```tsx
it('shows the live status per charge point', () => {
  render(<ChargingSection stations={chargingStations} now={FRESH} />);
  const list = screen.getByRole('list', { name: 'Liste der Ladestandorte' });
  expect(within(list).getAllByText(/frei seit/).length).toBeGreaterThan(0);
  expect(within(list).getAllByText('Stand vor 5 Minuten').length).toBeGreaterThan(0);
  expect(within(list).getAllByText('kein Live-Status').length).toBeGreaterThan(0);
  expect(within(list).getByText('Standort nur aus den Live-Daten, Lage gerundet')).toBeInTheDocument();
});

it('filters to stations with a free charge point', async () => {
  render(<ChargingSection stations={chargingStations} now={FRESH} />);
  await userEvent.click(screen.getByRole('button', { name: 'jetzt frei' }));
  const items = within(screen.getByRole('list', { name: 'Liste der Ladestandorte' })).getAllByRole('listitem');
  expect(items).toHaveLength(1);
});

it('marks a stale live status and disables the filter', () => {
  render(<ChargingSection stations={chargingStations} now={STALE} />);
  expect(screen.getByText('Live-Status veraltet')).toBeInTheDocument();
  expect(screen.getByRole('button', { name: 'jetzt frei' })).toBeDisabled();
  expect(screen.queryByText(/frei seit/)).not.toBeInTheDocument();
});

it('says when no live status exists yet', () => {
  render(<ChargingSection stations={{ ...chargingStations, liveSource: { name: 'MobiData BW', fetchedAt: null } }} now={FRESH} />);
  expect(screen.getByText('Live-Status derzeit nicht verfügbar')).toBeInTheDocument();
});

it('names coverage and source below the map', () => {
  render(<ChargingSection stations={chargingStations} now={FRESH} />);
  expect(screen.getByText(/Live-Status für \d+ von \d+ Ladepunkten/)).toBeInTheDocument();
  expect(screen.getByRole('link', { name: 'Wie der Live-Status entsteht' })).toHaveAttribute('href', '/methodik#ladesaeulen');
});
```

Define `FRESH` and `STALE` (`fetchedAt` + 5 min, + 45 min) at the top of the test file. If the existing tests use another helper than `userEvent`, follow them.

In `ChargingPage.test.tsx`: the KPI "Ladepunkte" shows the register sum only (the live-only feature from the fixture must not change it).
In `PlantMapPage.test.tsx`: the charging layer count stays at the number of register features.

- [ ] **Step 2: Run them to see them fail**

Run: `docker compose exec -T node npx vitest run src/components/charging src/pages/ChargingPage.test.tsx src/pages/PlantMapPage.test.tsx`
Expected: FAIL.

- [ ] **Step 3: Implement**

`useThemeColors.ts`: add `signalGreen: '--sg-signal-green'` and `signalYellow: '--sg-signal-yellow'` to the variable map, the `ThemeColors` key union and the fallback object (`#5e8a1a`, `#b07d00`, the light values from `frontend/src/styles/*.css`).

`chargingFigures.ts`: count only `features.filter((f) => f.properties.origin === 'register')`.
`PlantMapPage.tsx`: `const registerStations = stations ? stations.features.filter((f) => f.properties.origin === 'register') : [];` and use it for the layer and its count.

`StationMap.tsx`: new prop `stale: boolean`; ring colour per station:

```tsx
const level = stale ? null : liveLevel(station.properties.live);
const ring =
  station.properties.live === null ? colors.surface
  : level === 'available' ? colors.signalGreen
  : level === 'occupied' ? colors.signalYellow
  : colors.muted;
// pathOptions: color: ring, weight: selected === station.id ? 4 : station.properties.live ? 3 : 2
```

`<StationDetails station={station} stale={stale} now={new Date()} />` inside the popup.

`StationDetails.tsx`: props `{ station, stale, now }`; below the existing lines:

```tsx
{properties.origin === 'live' ? <p className="text-muted">Standort nur aus den Live-Daten, Lage gerundet</p> : null}
{properties.live === null ? (
  <p className="text-muted">kein Live-Status</p>
) : stale ? null : (
  <>
    <ul aria-label="Status der Ladepunkte">
      {properties.live.points.map((point, index) => (
        <li key={index}>
          {sinceText(point.status, point.since, now)}
          {point.powerKw !== null ? ` · ${formatNumber(point.powerKw)} kW` : ''}
        </li>
      ))}
    </ul>
    <p className="text-muted">Stand vor {formatNumber(minutesSince(properties.live.fetchedAt, now))} Minuten</p>
  </>
)}
```

For live-only features the address line must not render `", "` with empty postal code and city: show `properties.street` alone when `postalCode` is empty.

`ChargingSection.tsx`:
- props `{ stations, now = new Date() }`; `const stale = isLiveStale(stations.liveSource, now);`
- state `freeOnly` (boolean); `visible` additionally filtered by `!freeOnly || (station.properties.live?.available ?? 0) > 0`
- toggle button after the type filter group: `<button type="button" aria-pressed={freeOnly} disabled={stale} onClick={() => setFreeOnly(!freeOnly)} …>jetzt frei</button>` styled like the type filter buttons; when `stale` becomes true, `freeOnly` is ignored (`const onlyFree = freeOnly && !stale`)
- above the grid, when `stale`: `<p role="status" className="mt-3 rounded-card bg-hint px-4 py-2 text-hint-text">{stations.liveSource.fetchedAt === null ? 'Live-Status derzeit nicht verfügbar' : 'Live-Status veraltet'}</p>`
- below the grid: `const { live, total } = livePointCount(stations);` → `<p className="mt-4 text-sm text-muted">Live-Status für {formatNumber(live)} von {formatNumber(total)} Ladepunkten. Quelle: MobiData BW. <a href="/methodik#ladesaeulen" className="underline">Wie der Live-Status entsteht</a></p>`
- pass `stale` to `StationMap` and `stale`/`now` to `StationDetails`

`ChargingPage.tsx`: hero text "…laut Ladesäulenregister der Bundesnetzagentur, mit Live-Status aus MobiData BW, wo die Betreiber ihn liefern." and the component comment without "(ohne Live-Belegung)".

Colours: check in light and dark mode that green and yellow rings are visible on the map tiles and match `docs/DESIGN.md`; meaning is always also in text (details, filter).

- [ ] **Step 4: Run the tests, they pass**

Run: `docker compose exec -T node npx vitest run`
Expected: PASS for all frontend tests.

- [ ] **Step 5: Commit**

```bash
make precommit
git add frontend/src docs/superpowers/specs/2026-12-21-charging-live-status-design.md
git commit -m "feat(frontend): show the live charging status on the charging page"
```

---

### Task 9: Footer, Methodik, docs and full check

**Files:**
- Modify: `frontend/src/components/layout/Footer.tsx` (after the "Ladepunkte" item), `frontend/src/pages/MethodologyPage.tsx` (new section `id="ladesaeulen"`, before `id="stromnetz"`), `docs/PLAN.md` (Phase 10), `docs/DEPLOYMENT.md` (cron list)
- Test: `frontend/src/components/layout/Footer.test.tsx`, `frontend/src/pages/MethodologyPage.test.tsx`

**Interfaces:**
- Consumes: nothing new

- [ ] **Step 1: Write the failing tests**

Footer: an item with the label "Ladesäulen-Status:" and links "MobiData BW" (`https://www.mobidata-bw.de/dataset/e-ladesaulen`) and "dl-de/by-2-0" (`https://www.govdata.de/dl-de/by-2-0`); text contains "Eco-Movement, CC BY 4.0" and "EWE, CC0".
Methodik: heading "Ladesäulen live" with `id="ladesaeulen"`; text mentions "alle 10 Minuten", "MobiData BW", "LEW Natur" (as example without live data) and "gerundet".

- [ ] **Step 2: Run them to see them fail**

Run: `docker compose exec -T node npx vitest run src/components/layout/Footer.test.tsx src/pages/MethodologyPage.test.tsx`
Expected: FAIL.

- [ ] **Step 3: Implement**

Footer item, same pattern as "Ladepunkte":

```tsx
<li>
  <Label>Ladesäulen-Status:</Label>{' '}
  <a className={LINK} href="https://www.mobidata-bw.de/dataset/e-ladesaulen">
    MobiData BW
  </a>{' '}
  (OCPDB),{' '}
  <a className={LINK} href="https://www.govdata.de/dl-de/by-2-0">
    dl-de/by-2-0
  </a>
  ; Eco-Movement, CC BY 4.0; EWE, CC0; Daten verändert (auf den Umkreis gefiltert)
</li>
```

Methodik section:

```tsx
<h2 id="ladesaeulen">Ladesäulen live</h2>
<p>
  Ob ein Ladepunkt frei, belegt oder außer Betrieb ist, kommt aus der offenen Ladesäulen-Datenbank von MobiData BW. Der
  Server fragt sie alle 10 Minuten für den Umkreis von 5 km ab. Live-Daten gibt es nur, wo der Betreiber sie liefert:
  derzeit über Eco-Movement (u. a. reev, TotalEnergies, eCarUp, BayWa) und EWE. Für andere Betreiber, etwa LEW Natur
  oder Georg Jos. Kaes, steht „kein Live-Status“.
</p>
<p>
  Grüner Rand: mindestens ein Ladepunkt frei. Gelber Rand: alle belegt. Grauer Rand: außer Betrieb oder unbekannt.
  „Frei seit“ nennt die letzte Statusänderung, die der Betreiber gemeldet hat. Ist der letzte Abruf älter als
  30 Minuten, zeigt die Seite den Status nicht mehr an.
</p>
<p>
  Ladepunkte, die im Ladesäulenregister fehlen, erscheinen als eigene Standorte ohne Hausnummer und mit auf rund 100 m
  gerundeter Lage, weil dahinter auch eine private Wallbox stehen kann. Die Kennzahlen zählen weiter nur das
  Ladesäulenregister. Den Verlauf einzelner Ladepunkte veröffentlicht die Seite nicht.
</p>
```

`docs/DEPLOYMENT.md`: in the cron list add `https://singoldstrom.de/api/internal/cron/charging?token=<CRON_TOKEN>` — "alle 10 Minuten, Live-Status der Ladepunkte (MobiData BW)".

`docs/PLAN.md`, Phase 10: tick Schritt 3, Schritt 4 and the Quellenvermerk item with "(umgesetzt am <Datum>, Entwurf: `docs/superpowers/specs/2026-12-21-charging-live-status-design.md`)"; the Ad-hoc-Preis stays open as its own item; add "- [ ] Schritte des Betreibers zu Phase 10:" with the five steps from spec section 7.

- [ ] **Step 4: Full check**

Run: `make check`
Expected: Mago clean, PHPUnit and Vitest green, coverage ≥ 80 % for both, migrations against MariaDB and `doctrine:schema:validate` OK, Vite build OK.
Run: `npx commitlint --from origin/main --to HEAD` (or the pre-push hook's command).
Where Docker is not available, run PHPUnit on SQLite and Vitest locally and list in the report exactly what was not checked (MariaDB migration, schema validation, Mago if missing).

- [ ] **Step 5: Commit (two commits)**

```bash
make precommit
git add frontend/src/components/layout frontend/src/pages/MethodologyPage.tsx frontend/src/pages/MethodologyPage.test.tsx
git commit -m "feat(frontend): name the live charging source and explain it on the methodology page"
git add docs/PLAN.md docs/DEPLOYMENT.md
git commit -m "docs: record the live charging status and the operator steps"
```
