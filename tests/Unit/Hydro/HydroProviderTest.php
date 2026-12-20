<?php

declare(strict_types=1);

namespace App\Tests\Unit\Hydro;

use App\Api\Co2Factor;
use App\Consumption\ConsumptionEstimator;
use App\Consumption\DayTypeResolver;
use App\Consumption\LoadProfiles;
use App\Entity\HydroUnit;
use App\Hydro\HydroConfig;
use App\Hydro\HydroProvider;
use App\Repository\HydroUnitRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class HydroProviderTest extends TestCase
{
    private const string PROFILES = __DIR__ . '/../../../config/load-profiles/bdew-2025.json';

    private static function unit(string $number, float $netKw): HydroUnit
    {
        $unit = new HydroUnit($number, new DateTimeImmutable('2026-12-17 UTC'));
        new ReflectionProperty(HydroUnit::class, 'netKw')->setValue($unit, $netKw);

        return $unit;
    }

    /**
     * @param list<HydroUnit> $operating
     */
    private function provider(array $operating, float $householdsMwh = 17_300.0, ?float $co2 = 400.0): HydroProvider
    {
        $units = self::createStub(HydroUnitRepository::class);
        // findOperating() already leaves out decommissioned units
        $units->method('findOperating')->willReturn($operating);
        $units->method('findOperatingOn')->willReturn($operating);

        return new HydroProvider(
            $units,
            new HydroConfig(4132, 'Quelle'),
            // ConsumptionEstimator is final and cannot be stubbed
            new ConsumptionEstimator(
                new LoadProfiles(self::PROFILES),
                new DayTypeResolver(),
                $householdsMwh,
                0.0 === $householdsMwh ? 0.0 : 56_800.0,
                0.0 === $householdsMwh ? 0.0 : 2_400.0,
                0.5,
                'Europe/Berlin',
            ),
            new Co2Factor($co2, 2024, 'Quelle CO2', null),
        );
    }

    public function testAnnualYieldIsCapacityTimesFullLoadHours(): void
    {
        $data = $this->provider([
            self::unit('SEE1', 2590.0),
            self::unit('SEE2', 55.0),
            self::unit('SEE3', 115.0),
        ])->hydro();

        static::assertSame(3, $data['units']);
        static::assertSame(2760.0, $data['capacityKw']);
        // 2,760 kW × 4,132 h = 11,404.32 MWh
        static::assertSame(11_404.0, $data['annualMwh']);
        // of 76,500 MWh
        static::assertSame(0.1491, $data['consumptionShare']);
        static::assertSame(['fullLoadHours' => 4132, 'source' => 'Quelle'], $data['assumptions']);
    }

    public function testWithoutUnits(): void
    {
        $data = $this->provider([])->hydro();

        static::assertSame(0, $data['units']);
        static::assertSame(0.0, $data['capacityKw']);
        static::assertSame(0.0, $data['annualMwh']);
        static::assertSame(0.0, $data['consumptionShare']);
    }

    public function testNoShareWithoutConsumption(): void
    {
        static::assertNull($this->provider([self::unit('SEE1', 100.0)], 0.0)->hydro()['consumptionShare']);
    }

    public function testFiguresMultiplyNetCapacityWithFullLoadHours(): void
    {
        $figures = $this->provider([])->figures([self::unit('SEE1', 2000.0), self::unit('SEE2', 760.0)]);

        static::assertSame(['units' => 2, 'capacityKw' => 2760.0, 'annualMwh' => 11_404.0], $figures);
    }

    public function testMeanPowerIsTheAnnualYieldSpreadOverTheYear(): void
    {
        // 2,760 kW × 4,132 h ÷ 8,760 h = 1,301.9 kW
        static::assertSame(1301.9, $this->provider([self::unit('SEE1', 2000.0), self::unit('SEE2', 760.0)])->meanKw());
    }

    public function testNoUnitsMeanNoBandAndNoYearFigures(): void
    {
        static::assertSame(0.0, $this->provider([])->meanKw());
        static::assertNull($this->provider([])->onDay(new DateTimeImmutable('2025-12-31')));
    }

    public function testFiguresOfADayCarryTheFullLoadHours(): void
    {
        static::assertSame(
            ['units' => 1, 'capacityKw' => 100.0, 'annualMwh' => 413.0, 'fullLoadHours' => 4132],
            $this->provider([self::unit('SEE1', 100.0)])->onDay(new DateTimeImmutable('2025-12-31')),
        );
    }

    public function testAvoidedCo2OfTheAnnualYield(): void
    {
        // 413.2 MWh × 400 g/kWh = 165.28 t
        static::assertSame(165.0, $this->provider([self::unit('SEE1', 100.0)])->hydro()['co2Tonnes']);
        static::assertSame(165.3, $this->provider([self::unit('SEE1', 100.0)])->co2Tonnes(413.2));
    }

    public function testNoCo2WithoutFactor(): void
    {
        static::assertNull($this->provider([self::unit('SEE1', 100.0)], co2: null)->hydro()['co2Tonnes']);
    }
}
