<?php

declare(strict_types=1);

namespace App\Tests\Unit\Charging;

use App\Charging\ChargingStationRecord;
use App\Charging\Live\StationMatcher;
use App\Entity\ChargingStation;
use App\Enum\ChargingType;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class StationMatcherTest extends TestCase
{
    private static function station(string $id, float $latitude, float $longitude): ChargingStation
    {
        return ChargingStation::fromRecord(
            new ChargingStationRecord(
                $id,
                'Beispiel Energie GmbH',
                'Fuggerstr. 1',
                '86830',
                'Schwabmünchen',
                $latitude,
                $longitude,
                22.0,
                2,
                [],
                ChargingType::Normal,
                null,
            ),
            new DateTimeImmutable('2026-12-17'),
        );
    }

    public function testMatchesWithin50MetresOnly(): void
    {
        // 0.00044° latitude ≈ 48.9 m, 0.00046° ≈ 51.2 m
        $near = [self::station('A', 48.17956, 10.75803)];
        $far = [self::station('A', 48.17958, 10.75803)];

        static::assertSame('A', StationMatcher::nearest(48.17912, 10.75803, $near, 50.0));
        static::assertNull(StationMatcher::nearest(48.17912, 10.75803, $far, 50.0));
    }

    public function testNearestWins(): void
    {
        $stations = [self::station('far', 48.17940, 10.75803), self::station('near', 48.17920, 10.75803)];

        static::assertSame('near', StationMatcher::nearest(48.17912, 10.75803, $stations, 50.0));
    }

    public function testNoStations(): void
    {
        static::assertNull(StationMatcher::nearest(48.17912, 10.75803, [], 50.0));
    }
}
