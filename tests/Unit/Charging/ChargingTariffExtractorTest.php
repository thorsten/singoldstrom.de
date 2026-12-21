<?php

declare(strict_types=1);

namespace App\Tests\Unit\Charging;

use App\Charging\Tariff\ChargingTariffExtractor;
use App\Charging\Tariff\LiveEvseDirectory;
use App\Charging\Tariff\OcpdbReader;
use App\Charging\Tariff\TariffRecord;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ChargingTariffExtractorTest extends TestCase
{
    private const string START = '2026-12-21 03:30:00';

    /** @var list<string> */
    private array $urls = [];

    /**
     * @param array<string, list<MockResponse>|MockResponse> $answers by URL fragment; a list is used up in order
     */
    private function extractor(array $answers, MockClock $clock): ChargingTariffExtractor
    {
        $http = new MockHttpClient(function (string $_method, string $url) use (&$answers): MockResponse {
            $this->urls[] = $url;
            foreach ($answers as $fragment => $answer) {
                if (!str_contains($url, $fragment)) {
                    continue;
                }
                if ($answer instanceof MockResponse) {
                    return clone $answer;
                }
                $next = array_shift($answer);
                $answers[$fragment] = $answer;

                return $next ?? new MockResponse('', ['http_code' => 500]);
            }

            return new MockResponse('', ['http_code' => 404]);
        });

        return self::build($http, $clock, ['datex2_ecomovement', 'datex2_chargecloud']);
    }

    private static function json(mixed $data): MockResponse
    {
        return new MockResponse(json_encode($data, JSON_THROW_ON_ERROR));
    }

    private static function locations(): MockResponse
    {
        return self::json([
            'items' => [
                [
                    'id' => '1',
                    'source' => 'datex2_ecomovement',
                    'evses' => [
                        ['uid' => '101', 'evse_id' => 'DE*DES*E1'],
                        ['uid' => 102, 'evse_id' => 'DE*DES*E2'],
                        ['uid' => '103'],
                    ],
                ],
                ['id' => '2', 'source' => 'bnetza_api', 'evses' => [['uid' => '201', 'evse_id' => 'BNETZA*1']]],
                [
                    'id' => '3',
                    'source' => 'datex2_chargecloud',
                    'evses' => [['uid' => '301', 'evse_id' => 'DE*PSG*E1']],
                ],
            ],
            'next_path' => null,
        ]);
    }

    /**
     * @param list<string> $uids
     *
     * @return array<string, mixed>
     */
    private static function association(
        string $tariffId,
        array $uids,
        string $updated = '2026-11-18T13:09:36+00:00',
        string $audience = 'AD_HOC_PAYMENT',
    ): array {
        return [
            'tariff_id' => $tariffId,
            'audience' => $audience,
            'last_updated' => $updated,
            'evses' => array_map(static fn(string $uid): array => ['evse_uid' => $uid], $uids),
        ];
    }

    private static function tariff(float $price): MockResponse
    {
        return self::json([
            'currency' => 'EUR',
            'last_updated' => '2026-11-18T13:09:36Z',
            'elements' => [['price_components' => [['type' => 'ENERGY', 'price' => $price]]]],
        ]);
    }

    /**
     * @param list<TariffRecord> $tariffs
     *
     * @return array<string, float>
     */
    private static function prices(array $tariffs): array
    {
        $prices = [];
        foreach ($tariffs as $tariff) {
            $prices[$tariff->evseId] = $tariff->energyPrice;
        }
        ksort($prices);

        return $prices;
    }

    public function testFindsTheAdHocTariffOfEveryLivePoint(): void
    {
        $clock = new MockClock(self::START);
        $extractor = $this->extractor(
            [
                '/public/v1/locations' => self::locations(),
                'offset=100' => self::json([
                    'items' => [
                        // Newer association for the same point wins
                        self::association('T2', ['101'], '2026-12-01T00:00:00+00:00'),
                        self::association('T3', ['301', '999']),
                    ],
                    'next_path' => null,
                ]),
                '/tariff-associations' => self::json([
                    'items' => [
                        self::association('T1', ['101', '102', '201']),
                        self::association('T9', ['102'], '2026-12-10T00:00:00+00:00', 'CONTRACT'),
                        'broken',
                    ],
                    'next_path' => '/ocpdb/api/public/ocpi/3.0/tariff-associations?limit=100&offset=100',
                ]),
                '/tariffs/T1' => self::tariff(0.41),
                '/tariffs/T2' => self::tariff(0.66),
                '/tariffs/T3' => self::tariff(0.56),
            ],
            $clock,
        );

        $result = $extractor->extract();

        static::assertSame(
            ['DE*DES*E1' => 0.66, 'DE*DES*E2' => 0.41, 'DE*PSG*E1' => 0.56],
            self::prices($result['tariffs']),
        );
        static::assertSame(3, $result['livePoints']);
        static::assertSame(2, $result['pages']);
        static::assertStringContainsString('radius=5000', $this->urls[0]);
        static::assertSame(
            'https://api.mobidata-bw.de/ocpdb/api/public/ocpi/3.0/tariff-associations?limit=100&offset=100',
            $this->urls[2],
        );
        static::assertNotContains('https://api.mobidata-bw.de/ocpdb/api/ocpi/3.0/tariffs/T9', $this->urls);
        // Six requests, a pause before each but the first
        static::assertCount(6, $this->urls);
        static::assertSame('2026-12-21 03:30:15', $clock->now()->format('Y-m-d H:i:s'));
    }

    public function testWaitsAndRepeatsWhenThrottled(): void
    {
        $clock = new MockClock(self::START);
        $extractor = $this->extractor([
            '/public/v1/locations' => self::locations(),
            '/tariff-associations' => [
                new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 7']]),
                new MockResponse('', ['http_code' => 429]),
                self::json(['items' => [self::association('T1', ['101'])], 'next_path' => null]),
            ],
            '/tariffs/T1' => self::tariff(0.41),
        ], $clock);

        $result = $extractor->extract();

        static::assertSame(['DE*DES*E1' => 0.41], self::prices($result['tariffs']));
        // Pauses: 3 s before the associations and 3 s before the tariff; waits: 7 s and the default 30 s
        static::assertSame('2026-12-21 03:30:43', $clock->now()->format('Y-m-d H:i:s'));
    }

    public function testGivesUpAfterSixThrottledAnswers(): void
    {
        $extractor = $this->extractor([
            '/public/v1/locations' => self::locations(),
            '/tariff-associations' => new MockResponse('', ['http_code' => 429]),
        ], new MockClock(self::START));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/HTTP 429/');

        $extractor->extract();
    }

    public function testServerErrorStopsTheExtraction(): void
    {
        $extractor = $this->extractor([
            '/public/v1/locations' => new MockResponse('', ['http_code' => 503]),
        ], new MockClock(self::START));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/HTTP 503/');

        $extractor->extract();
    }

    public function testListPageWithoutItemsStopsTheExtraction(): void
    {
        $extractor = $this->extractor([
            '/public/v1/locations' => self::locations(),
            '/tariff-associations' => [
                self::json([
                    'items' => [self::association('T1', ['102'])],
                    'next_path' => '/ocpdb/api/ocpi/3.0/tariff-associations?page=2',
                ]),
                self::json(['error' => 'maintenance']),
            ],
            '/tariffs/T1' => self::tariff(0.41),
        ], new MockClock(self::START));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/without items/');

        $extractor->extract();
    }

    public function testMissingListPageStopsTheExtraction(): void
    {
        $extractor = $this->extractor([
            '/public/v1/locations' => self::locations(),
            '/tariff-associations' => [
                self::json([
                    'items' => [self::association('T1', ['102'])],
                    'next_path' => '/ocpdb/api/ocpi/3.0/tariff-associations?page=2',
                ]),
                new MockResponse('', ['http_code' => 404]),
            ],
            '/tariffs/T1' => self::tariff(0.41),
        ], new MockClock(self::START));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/without items/');

        $extractor->extract();
    }

    public function testMissingOrUnusableTariffIsSkipped(): void
    {
        $extractor = $this->extractor([
            '/public/v1/locations' => self::locations(),
            '/tariff-associations' => self::json([
                'items' => [
                    self::association('GONE', ['101']),
                    self::association('T1', ['102']),
                    self::association('CHF', ['301']),
                ],
                'next_path' => null,
            ]),
            '/tariffs/T1' => self::tariff(0.41),
            '/tariffs/CHF' => self::json(['currency' => 'CHF', 'last_updated' => '2026-11-18T13:09:36Z']),
        ], new MockClock(self::START));

        static::assertSame(['DE*DES*E2' => 0.41], self::prices($extractor->extract()['tariffs']));
    }

    public function testWithoutLivePointsNoAssociationIsRead(): void
    {
        $extractor = $this->extractor([
            '/public/v1/locations' => self::json(['items' => [], 'next_path' => null]),
        ], new MockClock(self::START));

        $result = $extractor->extract();

        static::assertSame([], $result['tariffs']);
        static::assertCount(1, $this->urls);
    }

    /** @param list<string> $sources */
    private static function build(MockHttpClient $http, MockClock $clock, array $sources): ChargingTariffExtractor
    {
        $reader = new OcpdbReader($http, $clock, 'https://api.mobidata-bw.de/ocpdb', 3);

        return new ChargingTariffExtractor($reader, new LiveEvseDirectory($reader, 48.1789, 10.7578, 5.0, $sources));
    }
}
