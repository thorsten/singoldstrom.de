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
            [[
                'key' => 'tuerkheim',
                'name' => 'Türkheim',
                'river' => 'Wertach',
                'flowM3s' => 5.0,
                'asOf' => '2026-12-17T11:45:00+01:00',
            ]],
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

        $body = json_encode($this->get('/api/hydro'), JSON_THROW_ON_ERROR);

        static::assertStringNotContainsString('SEE9', $body);
        static::assertStringNotContainsString('operator', $body);
    }
}
