<?php

declare(strict_types=1);

namespace App\Tests\Unit\Scenario;

use App\Scenario\WindPowerCurve;
use PHPUnit\Framework\TestCase;

/**
 * Generic curve of the imagined wind turbine: nothing below cut-in, cubic rise to the rated speed, rated power up
 * to cut-out, nothing in a storm. A flat loss factor on top.
 */
final class WindPowerCurveTest extends TestCase
{
    /**
     * Hub at the height of the wind data, so the speed is taken as it is.
     */
    private static function curve(float $hubHeightM = 100.0, float $lossFactor = 1.0): WindPowerCurve
    {
        return new WindPowerCurve(
            turbineKw: 5500.0,
            hubHeightM: $hubHeightM,
            maxTurbines: 5,
            shearExponent: 0.2,
            cutInMs: 3.0,
            ratedMs: 11.0,
            cutOutMs: 25.0,
            lossFactor: $lossFactor,
        );
    }

    public function testNothingBelowCutIn(): void
    {
        static::assertSame(0.0, self::curve()->perKw(0.0));
        static::assertSame(0.0, self::curve()->perKw(2.9));
        static::assertSame(0.0, self::curve()->perKw(3.0));
        static::assertSame(0.0, self::curve()->perKw(-1.0));
    }

    public function testRisesWithTheCubeOfTheSpeed(): void
    {
        // (7³ − 3³) ÷ (11³ − 3³) = 316 ÷ 1304
        static::assertEqualsWithDelta(0.24233, self::curve()->perKw(7.0), 0.00001);
        static::assertGreaterThan(self::curve()->perKw(7.0), self::curve()->perKw(8.0));
    }

    public function testRatedPowerFromRatedSpeedToCutOut(): void
    {
        static::assertSame(1.0, self::curve()->perKw(11.0));
        static::assertSame(1.0, self::curve()->perKw(24.9));
    }

    public function testShutsDownInAStorm(): void
    {
        static::assertSame(0.0, self::curve()->perKw(25.0));
        static::assertSame(0.0, self::curve()->perKw(40.0));
    }

    public function testWindIsStrongerAtHubHeight(): void
    {
        // 160 m: factor 1.6^0.2 ≈ 1.0986, so 2.8 m/s at 100 m is 3.08 m/s at the hub and the turbine starts
        static::assertSame(0.0, self::curve()->perKw(2.8));
        static::assertGreaterThan(0.0, self::curve(160.0)->perKw(2.8));
        // 10.1 m/s × 1.0986 = 11.1 m/s: rated power
        static::assertSame(1.0, self::curve(160.0)->perKw(10.1));
        // 23 m/s × 1.0986 = 25.3 m/s: storm
        static::assertSame(0.0, self::curve(160.0)->perKw(23.0));
    }

    public function testLossFactorReducesEveryValue(): void
    {
        static::assertSame(0.85, self::curve(lossFactor: 0.85)->perKw(12.0));
        static::assertEqualsWithDelta(0.24233 * 0.85, self::curve(lossFactor: 0.85)->perKw(7.0), 0.00001);
    }

    public function testAssumptionsForTheApi(): void
    {
        static::assertSame(
            ['turbineKw' => 5500.0, 'hubHeightM' => 160.0, 'maxTurbines' => 5, 'lossFactor' => 0.85],
            self::curve(160.0, 0.85)->assumptions(),
        );
    }
}
