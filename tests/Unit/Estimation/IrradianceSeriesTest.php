<?php

declare(strict_types=1);

namespace App\Tests\Unit\Estimation;

use App\Estimation\IrradianceSeries;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class IrradianceSeriesTest extends TestCase
{
    public function testParsesTheNamedBlock(): void
    {
        $series = IrradianceSeries::parse([
            'hourly' => [
                'time' => ['2026-12-17T10:00', '2026-12-17T10:15'],
                'global_tilted_irradiance' => [120.5, null],
            ],
        ], 'hourly');

        static::assertSame([1_797_501_600 => 120.5, 1_797_502_500 => null], $series);
    }

    public function testMissingBlockFails(): void
    {
        $this->expectException(RuntimeException::class);

        IrradianceSeries::parse(['minutely_15' => ['time' => [], 'global_tilted_irradiance' => []]], 'hourly');
    }

    public function testCompleteKeepsOnlyTimestampsWithAValueOnEveryPlaneUpToTheLimit(): void
    {
        $complete = IrradianceSeries::complete([
            'south' => [100 => 10.0, 200 => 20.0, 300 => 30.0, 400 => 40.0],
            'east' => [100 => 5.0, 200 => null, 300 => 15.0, 400 => 25.0],
        ], 300);

        static::assertSame(['south' => [100 => 10.0, 300 => 30.0], 'east' => [100 => 5.0, 300 => 15.0]], $complete);
    }

    public function testCompleteOfNothingIsEmpty(): void
    {
        static::assertSame([], IrradianceSeries::complete([], 300));
    }
}
