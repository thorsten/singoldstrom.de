<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Weather\WeatherUpdater;

final class HeatPumpApiTest extends ApiTestCase
{
    public function testHeatPumpWeatherFromTheStoredHours(): void
    {
        $this->world(withEstimates: false);
        self::mockWeather();
        $updater = static::getContainer()->get(WeatherUpdater::class);
        static::assertInstanceOf(WeatherUpdater::class, $updater);
        $updater->updateIfDue();

        $data = $this->get('/api/heat-pump');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=900, public');
        static::assertIsArray($data['today']);
        static::assertSame('2026-12-17', $data['today']['date']);
        static::assertSame(4.2, $data['today']['copFloor']);
        static::assertIsArray($data['assumptions']);
        static::assertSame(35.0, $data['assumptions']['flowTempFloor']);
    }

    public function testWithoutWeatherData(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/heat-pump');

        static::assertNull($data['today']);
        static::assertNull($data['tomorrow']);
        static::assertNull($data['monthToDate']);
    }
}
