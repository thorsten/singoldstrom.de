<?php

declare(strict_types=1);

namespace App\Tests\Unit\Charging;

use App\Charging\Live\ChargingLiveClient;
use App\Enum\ChargePointStatus;
use Closure;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ChargingLiveClientTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/mobidata/';

    /**
     * @param list<string> $urls
     * @param null|Closure(string): MockResponse $answer
     */
    private static function client(array &$urls, ?Closure $answer = null): ChargingLiveClient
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
        static::assertStringStartsWith('https://api.mobidata-bw.de/ocpdb/api/public/v1/locations?', $urls[0]);
        static::assertStringContainsString('lat=48.1789', $urls[0]);
        static::assertStringContainsString('lon=10.7578', $urls[0]);
        static::assertStringContainsString('radius=5000', $urls[0]);
        static::assertStringContainsString('limit=100', $urls[0]);
        static::assertSame('https://api.mobidata-bw.de/ocpdb/api/public/v1/locations?limit=3&offset=3', $urls[1]);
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

    public function testCountsLiveLocationsWithoutEvsesAsSkipped(): void
    {
        // OCPI 3.0 nests the EVSEs in charging_pool; such an answer must not look like a quiet success
        $urls = [];
        $nested = static fn(): MockResponse => new MockResponse(json_encode([
            'items' => [[
                'id' => '80001',
                'source' => 'datex2_ewe',
                'coordinates' => ['latitude' => 48.1792, 'longitude' => 10.7581],
                'charging_pool' => [['evses' => [['evse_id' => 'DE*EWE*E1', 'status' => 'AVAILABLE']]]],
            ]],
            'next_path' => null,
        ], JSON_THROW_ON_ERROR));

        $result = self::client($urls, $nested)->fetch();

        static::assertSame([], $result['points']);
        static::assertSame(1, $result['skipped']);
    }

    public function testStopsAfterFivePages(): void
    {
        $urls = [];
        $loop = static fn(string $_url): MockResponse => new MockResponse(json_encode([
            'items' => [],
            'next_path' => '/ocpdb/api/public/v1/locations?limit=100&offset=100',
        ], JSON_THROW_ON_ERROR));
        self::client($urls, $loop)->fetch();

        static::assertCount(5, $urls);
    }

    public function testRejectsHttpErrors(): void
    {
        $urls = [];
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('MobiData BW answered HTTP 500');
        self::client($urls, static fn(): MockResponse => new MockResponse('oops', ['http_code' => 500]))->fetch();
    }

    public function testRejectsNonJson(): void
    {
        $urls = [];
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('MobiData BW answer is not JSON');
        self::client($urls, static fn(): MockResponse => new MockResponse('<html>'))->fetch();
    }

    public function testRejectsAnswerWithoutItems(): void
    {
        $urls = [];
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('MobiData BW answer has no items');
        self::client($urls, static fn(): MockResponse => new MockResponse('{"data": []}'))->fetch();
    }

    public function testLimitsTheTotalDurationOfEveryRequest(): void
    {
        $durations = [];
        $http = new MockHttpClient(static function (string $_method, string $_url, array $options) use (
            &$durations,
        ): MockResponse {
            $durations[] = $options['max_duration'] ?? null;

            return new MockResponse('{"items": [], "next_path": null}');
        });

        new ChargingLiveClient($http, 'https://api.mobidata-bw.de/ocpdb', 48.1789, 10.7578, 5.0, [])->fetch();

        static::assertSame([45.0], $durations);
    }
}
