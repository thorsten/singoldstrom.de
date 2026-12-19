<?php

declare(strict_types=1);

namespace App\Tests\Unit\HeatPump;

use App\HeatPump\HeatPumpModel;
use PHPUnit\Framework\TestCase;

final class HeatPumpModelTest extends TestCase
{
    private static function model(): HeatPumpModel
    {
        return new HeatPumpModel(0.45, 35.0, 55.0, 7.0, 20.0, 15.0);
    }

    public function testCarnotCopWithEfficiencyAndCap(): void
    {
        static::assertEqualsWithDelta(4.20, self::model()->hourlyCop(2.0, 35.0), 0.01);
        static::assertEqualsWithDelta(2.79, self::model()->hourlyCop(2.0, 55.0), 0.01);
        static::assertSame(7.0, self::model()->hourlyCop(30.0, 35.0));
        static::assertSame(7.0, self::model()->hourlyCop(40.0, 35.0));
    }

    public function testDailyCopIsWeightedByHeatDemand(): void
    {
        // Constant 2 °C: daily COP equals the hourly COP
        static::assertEqualsWithDelta(4.20, self::model()->dailyCop(array_fill(0, 24, 2.0), 35.0) ?? 0.0, 0.01);
        // Cold hours weigh more: below the plain mean of the hourly COPs
        $mixed = [...array_fill(0, 12, -8.0), ...array_fill(0, 12, 12.0)];
        $plainMean = (self::model()->hourlyCop(-8.0, 35.0) + self::model()->hourlyCop(12.0, 35.0)) / 2;
        static::assertLessThan($plainMean, self::model()->dailyCop($mixed, 35.0) ?? 99.0);
        // Warm hours without demand do not count
        static::assertEqualsWithDelta(
            self::model()->hourlyCop(2.0, 35.0),
            self::model()->dailyCop([2.0, 25.0, 25.0], 35.0) ?? 0.0,
            1e-9,
        );
    }

    public function testNoHeatDemandGivesNoCop(): void
    {
        static::assertNull(self::model()->dailyCop(array_fill(0, 24, 22.0), 35.0));
        static::assertNull(self::model()->dailyCop([], 35.0));
    }

    public function testDegreeDaysG2015(): void
    {
        static::assertEqualsWithDelta(18.2, self::model()->degreeDays(1.8), 1e-9);
        static::assertEqualsWithDelta(5.1, self::model()->degreeDays(14.9), 1e-9);
        static::assertSame(0.0, self::model()->degreeDays(15.0));
    }

    public function testAssumptions(): void
    {
        static::assertSame(
            [
                'carnotEfficiency' => 0.45,
                'flowTempFloor' => 35.0,
                'flowTempRadiator' => 55.0,
                'maxCop' => 7.0,
                'indoorTemp' => 20.0,
                'heatingLimit' => 15.0,
            ],
            self::model()->assumptions(),
        );
        static::assertSame(35.0, self::model()->floorFlow());
        static::assertSame(55.0, self::model()->radiatorFlow());
    }
}
