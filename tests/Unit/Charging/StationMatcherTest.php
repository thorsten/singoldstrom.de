<?php

declare(strict_types=1);

namespace App\Tests\Unit\Charging;

use App\Charging\ChargingStationRecord;
use App\Charging\Live\LiveChargePoint;
use App\Charging\Live\StationMatcher;
use App\Entity\ChargingStation;
use App\Enum\ChargePointStatus;
use App\Enum\ChargingType;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class StationMatcherTest extends TestCase
{
    private static function station(
        string $id,
        float $latitude,
        float $longitude,
        string $street = 'Fuggerstr. 1',
    ): ChargingStation {
        return ChargingStation::fromRecord(
            new ChargingStationRecord(
                $id,
                'Beispiel Energie GmbH',
                $street,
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

    private static function point(float $latitude, float $longitude, string $street): LiveChargePoint
    {
        return new LiveChargePoint(
            'DE*DES*E1',
            'datex2_ecomovement',
            '1',
            'TotalEnergies',
            $street,
            $latitude,
            $longitude,
            22.0,
            ChargePointStatus::Available,
            null,
        );
    }

    public function testSameAddressMatchesBeyond50Metres(): void
    {
        // Müller & Klöck on 21.12.2026: register and live point 54 m apart, same address
        $stations = [self::station('MK', 48.166654, 10.755998, 'Siemensstr. 25')];

        static::assertSame('MK', StationMatcher::match(
            self::point(48.166172, 10.755996, 'Siemensstraße 25'),
            $stations,
            50.0,
            150.0,
        ));
        static::assertNull(StationMatcher::match(
            self::point(48.166172, 10.755996, 'Siemensstr. 27'),
            $stations,
            50.0,
            150.0,
        ));
        static::assertNull(StationMatcher::match(
            self::point(48.1648, 10.755996, 'Siemensstr. 25'),
            $stations,
            50.0,
            150.0,
        ));
    }

    public function testNearbyStationWinsRegardlessOfAddress(): void
    {
        $stations = [
            self::station('near', 48.1793, 10.75803, 'Fuggerstr. 1'),
            self::station('same', 48.1800, 10.75803, 'Lindenweg 7'),
        ];

        static::assertSame('near', StationMatcher::match(
            self::point(48.17912, 10.75803, 'Lindenweg 7'),
            $stations,
            50.0,
            150.0,
        ));
    }
}
