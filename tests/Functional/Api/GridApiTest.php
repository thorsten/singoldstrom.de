<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\GenerationEstimate;
use App\Entity\GridMix;
use App\Entity\GridSignal;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GridApiTest extends ApiTestCase
{
    private static function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function rows(mixed $value): array
    {
        static::assertIsArray($value);
        $rows = [];
        foreach ($value as $row) {
            static::assertIsArray($row);
            /** @var array<string, mixed> $row */
            $rows[] = $row;
        }

        return $rows;
    }

    private static function price(string $time, float $eurMwh): void
    {
        $at = new DateTimeImmutable($time);
        $signal = new GridSignal($at, $at);
        $signal->recordPrice($eurMwh, $at);
        self::em()->persist($signal);
    }

    public function testPriceHistoryOfTheLast30Days(): void
    {
        $this->world(withEstimates: false);
        // NOW is 17.12.2026 12:00 local
        self::price('2026-12-16 23:00 UTC', 100.0); // 17.12. 00:00 local
        self::price('2026-12-17 11:00 UTC', -42.0); // 17.12. 12:00 local
        self::price('2026-12-16 12:00 UTC', 310.0); // 16.12. 13:00 local
        self::price('2026-11-10 12:00 UTC', 999.0); // outside the window
        self::em()->flush();

        $data = $this->get('/api/grid/prices');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=900, public');
        static::assertSame('ct/kWh', $data['unit']);
        static::assertSame('2026-11-18', $data['from']);
        static::assertSame('2026-12-17', $data['to']);
        static::assertSame(-4.2, $data['min']);
        static::assertSame(31.0, $data['max']);
        static::assertSame([0.0, 5.0, 10.0, 15.0, 20.0, 30.0], $data['steps']);
        static::assertIsArray($data['days']);
        static::assertCount(30, $data['days']);
        $today = $data['days'][0];
        static::assertIsArray($today);
        static::assertSame('2026-12-17', $today['date']);
        static::assertSame('today', $today['kind']);
        static::assertSame(4, $today['weekday']); // Thursday
        static::assertIsArray($today['slots']);
        static::assertCount(96, $today['slots']);
        static::assertSame(10.0, $today['slots'][0]);
        static::assertSame(-4.2, $today['slots'][48]);
        static::assertNull($today['slots'][1]);
        static::assertSame(2.9, $today['average']);
        static::assertSame(-4.2, $today['min']);
        static::assertSame(10.0, $today['max']);
        static::assertIsArray($today['hours']);
        static::assertCount(24, $today['hours']);
        static::assertSame(10.0, $today['hours'][0]);
        static::assertSame(-4.2, $today['hours'][12]);
        static::assertNull($today['hours'][1]);
        static::assertSame(
            [
                'average' => 12.3, // (10 − 4.2 + 31) ÷ 3
                'cheapestHour' => ['date' => '2026-12-17', 'hour' => 12, 'price' => -4.2],
                'dearestHour' => ['date' => '2026-12-16', 'hour' => 13, 'price' => 31.0],
                'negativeHours' => 0.25,
            ],
            $data['summary'],
        );
        static::assertIsArray($data['typicalDay']);
        static::assertIsArray($data['typicalDay']['slots']);
        static::assertCount(96, $data['typicalDay']['slots']);
        static::assertSame(10.0, $data['typicalDay']['slots'][0]);
        static::assertSame(31.0, $data['typicalDay']['slots'][52]);
        static::assertNull($data['typicalDay']['slots'][1]);
        static::assertSame($today['slots'], $data['typicalDay']['today']);
        $yesterday = $data['days'][1];
        static::assertIsArray($yesterday);
        static::assertSame('past', $yesterday['kind']);
        static::assertSame(3, $yesterday['weekday']);
        static::assertIsArray($yesterday['slots']);
        static::assertSame(31.0, $yesterday['slots'][52]);
        $empty = $data['days'][29];
        static::assertIsArray($empty);
        static::assertSame('2026-11-18', $empty['date']);
        static::assertNull($empty['average']);
        static::assertStringContainsString('SMARD.de', (string) $data['attribution']);
    }

    public function testTomorrowComesFirstOnceItHasPrices(): void
    {
        $this->world(withEstimates: false);
        // NOW is 17.12.2026 12:00 local
        self::price('2026-12-17 11:00 UTC', 100.0); // today 12:00 local
        self::price('2026-12-17 23:00 UTC', 900.0); // 18.12. 00:00 local
        self::price('2026-12-18 22:45 UTC', -50.0); // 18.12. 23:45 local
        self::price('2026-12-18 23:00 UTC', 500.0); // 19.12., outside the window
        self::em()->flush();

        $data = $this->get('/api/grid/prices');

        $days = self::rows($data['days']);
        static::assertCount(31, $days);
        static::assertSame('2026-12-18', $days[0]['date']);
        static::assertSame('tomorrow', $days[0]['kind']);
        static::assertSame(5, $days[0]['weekday']);
        static::assertIsArray($days[0]['slots']);
        static::assertSame(90.0, $days[0]['slots'][0]);
        static::assertSame(-5.0, $days[0]['slots'][95]);
        static::assertSame('today', $days[1]['kind']);
        static::assertSame(['past'], array_values(array_unique(array_column(array_slice($days, 2), 'kind'))));
        // The window and its extremes describe the days up to today
        static::assertSame('2026-12-17', $data['to']);
        static::assertSame(10.0, $data['min']);
        static::assertSame(10.0, $data['max']);
        static::assertIsArray($data['summary']);
        static::assertSame(10.0, $data['summary']['average']);
        static::assertSame(0.0, $data['summary']['negativeHours']);
        static::assertIsArray($data['typicalDay']);
        static::assertSame($days[1]['slots'], $data['typicalDay']['today']);
    }

    public function testMarksFieldsWithHighEstimatedPvOutput(): void
    {
        $this->world(withEstimates: false);
        self::price('2026-12-17 11:00 UTC', 100.0);
        $now = new DateTimeImmutable('2026-12-17 11:00 UTC');
        // 17.12. local: 11:00 80 kW, 11:15 110 kW, 12:00–12:45 200 kW, 13:00 100 kW; the peak is 200 kW
        $power = [
            '10:00' => 80.0,
            '10:15' => 110.0,
            '11:00' => 200.0,
            '11:15' => 200.0,
            '11:30' => 200.0,
            '11:45' => 200.0,
            '12:00' => 100.0,
        ];
        foreach ($power as $time => $kw) {
            self::em()->persist(
                new GenerationEstimate(
                    new DateTimeImmutable('2026-12-17 ' . $time . ' UTC'),
                    $kw,
                    100.0,
                    'forecast',
                    $now,
                ),
            );
        }
        self::em()->flush();

        $data = $this->get('/api/grid/prices');

        static::assertSame(['threshold' => 0.5], $data['sun']);
        $days = self::rows($data['days']);
        // Above 50 % of 200 kW: 11:15 (slot 45) and 12:00–12:45 (slots 48–51); exactly 100 kW at 13:00 does not count
        static::assertSame([45, 48, 49, 50, 51], $days[0]['sunSlots']);
        // Hourly means: 11–12 is 95 kW, 12–13 is 200 kW, 13–14 is 100 kW
        static::assertSame([12], $days[0]['sunHours']);
        static::assertSame([], $days[1]['sunSlots']);
        static::assertSame([], $days[1]['sunHours']);
    }

    public function testPriceHistoryWithoutAnyPrice(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/grid/prices');

        static::assertNull($data['min']);
        static::assertNull($data['max']);
        static::assertIsArray($data['days']);
        static::assertCount(30, $data['days']);
        static::assertSame(
            ['average' => null, 'cheapestHour' => null, 'dearestHour' => null, 'negativeHours' => 0.0],
            $data['summary'],
        );
    }

    private static function mix(string $time): void
    {
        $at = new DateTimeImmutable($time);
        $mix = new GridMix($at, $at);
        $mix->record(
            [
                'solar' => 5000.0,
                'wind' => 20000.0,
                'hydro' => 1000.0,
                'biomass' => 4000.0,
                'coal' => 10000.0,
                'gas' => 8000.0,
                'other' => 2000.0,
            ],
            48000.0,
            $at,
        );
        self::em()->persist($mix);
        self::em()->flush();
    }

    public function testPowerMixOfTheNewestStep(): void
    {
        $this->world(withEstimates: false);
        self::mix('2026-12-17 10:15 UTC');

        $data = $this->get('/api/grid/mix');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=900, public');
        static::assertSame('2026-12-17T11:15:00+01:00', $data['timestamp']);
        static::assertSame(50000.0, $data['totalMw']);
        static::assertSame(0.6, $data['renewableShare']);
        $groups = self::rows($data['groups']);
        static::assertSame(['solar', 'hydro', 'wind', 'biomass', 'coal', 'gas', 'other'], array_column($groups, 'key'));
        static::assertSame(['key' => 'wind', 'label' => 'Wind', 'mw' => 20000.0, 'share' => 0.4], $groups[2]);
        $shares = 0.0;
        foreach ($groups as $group) {
            static::assertIsFloat($group['share']);
            $shares += $group['share'];
        }
        static::assertEqualsWithDelta(1.0, $shares, 0.002);
        static::assertStringContainsString('Energy-Charts', (string) $data['attribution']);
    }

    public function testPowerMixWithoutData(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/grid/mix');

        // An empty answer must not stick for 15 minutes: data may arrive with the next cron run
        static::assertResponseHeaderSame('Cache-Control', 'max-age=60, public');
        static::assertNull($data['timestamp']);
        static::assertNull($data['totalMw']);
        static::assertNull($data['renewableShare']);
        static::assertSame([], $data['groups']);
    }

    public function testPowerMixOlderThanThreeHoursCountsAsNoData(): void
    {
        $this->world(withEstimates: false);
        self::mix('2026-12-17 07:45 UTC'); // NOW is 11:00 UTC

        $data = $this->get('/api/grid/mix');

        static::assertNull($data['timestamp']);
        static::assertSame([], $data['groups']);
    }

    public function testGridFrequencyFromEnergyCharts(): void
    {
        $this->world(withEstimates: false);
        static::mockTime('2026-12-20 08:09:28 UTC');
        self::clearGridCache();
        self::mockEnergyCharts(new MockHttpClient(new MockResponse((string) file_get_contents(__DIR__
        . '/../../Fixtures/energy-charts/frequency.json'))));

        $data = $this->get('/api/grid/frequency');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=30, public');
        static::assertSame(50.023, $data['hz']);
        static::assertSame(23, $data['deviationMhz']);
        static::assertSame(155, $data['ageSeconds']);
        static::assertIsArray($data['scale']);
        static::assertSame(49.8, $data['scale']['minHz']);
        static::assertStringContainsString('Energy-Charts', (string) $data['attribution']);
    }

    public function testGridFrequencyUnavailable(): void
    {
        $this->world(withEstimates: false);
        self::clearGridCache();
        self::mockEnergyCharts(new MockHttpClient(new MockResponse('', ['http_code' => 500])));

        $this->client->request('GET', '/api/grid/frequency');

        static::assertResponseStatusCodeSame(503);
        static::assertResponseHeaderSame('Cache-Control', 'no-store, private');
        static::assertSame(
            ['error' => 'frequency unavailable'],
            json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR),
        );
    }

    private static function clearGridCache(): void
    {
        $cache = static::getContainer()->get('cache.grid');
        static::assertInstanceOf(CacheItemPoolInterface::class, $cache);
        $cache->clear();
    }
}
