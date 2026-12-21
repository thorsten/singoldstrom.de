<?php

declare(strict_types=1);

namespace App\Tests\Unit\Estimation;

use App\Estimation\ClearSkyIrradiance;
use PHPUnit\Framework\TestCase;

/**
 * Schwabmünchen on 21 June 2026; solar noon is at about 11:19 UTC.
 */
final class ClearSkyIrradianceTest extends TestCase
{
    private const float LATITUDE = 48.1789;
    private const float LONGITUDE = 10.7578;

    private static function gti(string $utc, int $azimuth, int $tilt, float $clearness = 1.0): float
    {
        return ClearSkyIrradiance::gti(
            (int) strtotime('2026-06-21 ' . $utc . ' UTC'),
            self::LATITUDE,
            self::LONGITUDE,
            $azimuth,
            $tilt,
            $clearness,
        );
    }

    public function testNightIsDark(): void
    {
        static::assertSame(0.0, self::gti('00:00', 0, 30));
        static::assertSame(0.0, self::gti('22:00', 90, 30));
    }

    public function testSouthPeaksAtSolarNoon(): void
    {
        $noon = self::gti('11:15', 0, 30);

        static::assertGreaterThan(600.0, $noon);
        static::assertLessThan(1100.0, $noon);
        static::assertGreaterThan(self::gti('09:15', 0, 30), $noon);
        static::assertGreaterThan(self::gti('13:15', 0, 30), $noon);
        // Symmetric around solar noon
        static::assertEqualsWithDelta(self::gti('09:19', 0, 30), self::gti('13:19', 0, 30), 15.0);
    }

    public function testEastLeadsInTheMorningAndWestInTheEvening(): void
    {
        static::assertGreaterThan(self::gti('06:00', 0, 30), self::gti('06:00', -90, 30));
        static::assertGreaterThan(self::gti('06:00', 90, 30), self::gti('06:00', -90, 30));
        static::assertGreaterThan(self::gti('16:30', 0, 30), self::gti('16:30', 90, 30));
        static::assertGreaterThan(self::gti('16:30', -90, 30), self::gti('16:30', 90, 30));
    }

    public function testAPlaneFacingAwayOnlyGetsDiffuseLight(): void
    {
        // North wall at noon: no direct beam, but not dark
        $north = self::gti('11:15', 180, 90);

        static::assertGreaterThan(0.0, $north);
        static::assertLessThan(100.0, $north);
    }

    public function testClearnessScalesTheValue(): void
    {
        static::assertEqualsWithDelta(self::gti('11:15', 0, 30) / 2, self::gti('11:15', 0, 30, 0.5), 0.1);
    }
}
