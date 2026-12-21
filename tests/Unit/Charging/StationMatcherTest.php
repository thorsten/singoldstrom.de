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
        ChargingType $type = ChargingType::Normal,
        int $chargePoints = 2,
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
                $chargePoints,
                [],
                $type,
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

    private static function point(
        float $latitude,
        float $longitude,
        string $street,
        ?float $maxPowerKw = 22.0,
    ): LiveChargePoint {
        return new LiveChargePoint(
            'DE*DES*E1',
            'datex2_ecomovement',
            '1',
            'TotalEnergies',
            $street,
            $latitude,
            $longitude,
            $maxPowerKw,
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

    /**
     * KreuterMedeleSchäfer on 21.12.2026: one live location with two 50 kW and four 22 kW points, in the register a
     * fast station and two normal stations with two charge points each, 34 m apart.
     *
     * @return list<ChargingStation>
     */
    private static function threeStationsAtOneAddress(): array
    {
        return [
            self::station('AC2', 48.19727, 10.76351, 'Gottlieb-Daimler-Straße 2'),
            self::station('DC', 48.19755, 10.7637, 'Gottlieb-Daimler-Straße 2', ChargingType::Fast),
            self::station('AC1', 48.19727, 10.76351, 'Gottlieb-Daimler-Straße 2'),
        ];
    }

    public function testSpreadsPointsOverStationsAtTheSameAddressByKindAndCount(): void
    {
        $stations = self::threeStationsAtOneAddress();
        $assigned = [];
        $matched = [];
        foreach ([50.0, 22.0, 22.0, 22.0, 22.0, 50.0] as $power) {
            $id = StationMatcher::match(
                self::point(48.1975543, 10.7636994, 'Gottlieb-Daimler-Straße 2', $power),
                $stations,
                50.0,
                150.0,
                22.0,
                $assigned,
            );
            static::assertNotNull($id);
            $assigned[$id] = ($assigned[$id] ?? 0) + 1;
            $matched[] = $id;
        }

        static::assertSame(['DC', 'AC1', 'AC1', 'AC2', 'AC2', 'DC'], $matched);
    }

    public function testMorePointsThanTheRegisterKnowsStayAtTheFittingStation(): void
    {
        $stations = self::threeStationsAtOneAddress();

        static::assertSame('AC1', StationMatcher::match(
            self::point(48.1975543, 10.7636994, 'Gottlieb-Daimler-Straße 2'),
            $stations,
            50.0,
            150.0,
            22.0,
            ['AC1' => 2, 'AC2' => 2],
        ));
    }

    public function testPointWithoutFittingStationStaysAtTheNearest(): void
    {
        // Präg on 21.12.2026: seven 22 kW points at a register station that only lists the two fast ones
        $fast = [self::station('PSG', 48.165685, 10.759928, 'Am Römergut 2', ChargingType::Fast)];
        // A normal station of another address nearby does not take the fast point
        $mixed = [
            self::station('near', 48.17912, 10.75803, 'Fuggerstr. 1'),
            self::station('other', 48.1793, 10.75803, 'Lindenweg 7', ChargingType::Fast),
        ];

        static::assertSame('PSG', StationMatcher::match(
            self::point(48.165685, 10.759928, 'Am Römergut 2'),
            $fast,
            50.0,
            150.0,
            22.0,
        ));
        static::assertSame('near', StationMatcher::match(
            self::point(48.17912, 10.75803, 'Fuggerstr. 1', 150.0),
            $mixed,
            50.0,
            150.0,
            22.0,
        ));
    }

    public function testWithoutPowerTheNearestStationStays(): void
    {
        static::assertSame('DC', StationMatcher::match(
            self::point(48.1975543, 10.7636994, 'Gottlieb-Daimler-Straße 2', null),
            self::threeStationsAtOneAddress(),
            50.0,
            150.0,
            22.0,
        ));
    }
}
