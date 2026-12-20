<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

/**
 * Test world: two operating hydropower units, SEE900000000201 (150 kW) and SEE900000000202 (11 kW).
 */
final class HydroApiTest extends ApiTestCase
{
    public function testCapacityAndAnnualYield(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/hydro');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=3600, public');
        static::assertSame(2, $data['units']);
        static::assertSame(161.0, $data['capacityKw']);
        // 161 kW × 4,132 h = 665.3 MWh
        static::assertSame(665.0, $data['annualMwh']);
        // of 76,500 MWh annual consumption
        static::assertSame(0.0087, $data['consumptionShare']);
        // 665.252 MWh × 400 g/kWh (test config)
        static::assertSame(266.0, $data['co2Tonnes']);
        static::assertSame(
            [
                'fullLoadHours' => 4132,
                'source' => 'Energienutzungsplan (bifa, 27.03.2025), Tabelle 29: 21.361 MWh/a bei 5.170 kW',
            ],
            $data['assumptions'],
        );
    }

    public function testNoCurrentOutputAndNoDischarge(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/hydro');

        foreach (['nowKw', 'asOf', 'gauges', 'day', 'calibrated', 'shareOfCapacity'] as $key) {
            static::assertArrayNotHasKey($key, $data);
        }
    }

    public function testOnlyTheSumIsPublished(): void
    {
        $this->world(withEstimates: false);

        $body = json_encode($this->get('/api/hydro'), JSON_THROW_ON_ERROR);

        static::assertStringNotContainsString('SEE9', $body);
        static::assertStringNotContainsString('operator', $body);
    }
}
