<?php

declare(strict_types=1);

namespace App\Tests\Unit\Hydro;

use App\Api\LocalTime;
use App\Consumption\ConsumptionEstimator;
use App\Consumption\DayTypeResolver;
use App\Consumption\LoadProfiles;
use App\Entity\HydroUnit;
use App\Hydro\HydroConfig;
use App\Hydro\HydroDayCurve;
use App\Hydro\HydroGaugeReadings;
use App\Hydro\HydroProvider;
use App\Repository\HydroUnitRepository;
use App\Repository\RiverFlowRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Clock\MockClock;

final class HydroProviderTest extends TestCase
{
    private const string PROFILES = __DIR__ . '/../../../config/load-profiles/bdew-2025.json';

    private static function unit(string $number, float $netKw): HydroUnit
    {
        $unit = new HydroUnit($number, new DateTimeImmutable('2026-12-17 UTC'));
        new ReflectionProperty(HydroUnit::class, 'netKw')->setValue($unit, $netKw);

        return $unit;
    }

    private static function estimator(): ConsumptionEstimator
    {
        // ConsumptionEstimator is final and cannot be stubbed
        return new ConsumptionEstimator(
            new LoadProfiles(self::PROFILES),
            new DayTypeResolver(),
            17_300.0,
            56_800.0,
            2_400.0,
            0.5,
            'Europe/Berlin',
        );
    }

    /**
     * @param array<string, array{at: DateTimeImmutable, flowM3s: float}> $latest
     */
    private function provider(array $latest, ?float $langerringenDesign = 1.0): HydroProvider
    {
        $units = self::createStub(HydroUnitRepository::class);
        // findOperating() already leaves out decommissioned units
        $units
            ->method('findOperating')
            ->willReturn([
                self::unit('SEE1', 2590.0),
                self::unit('SEE2', 55.0),
                self::unit('SEE3', 30.0),
            ]);
        $rows = self::createStub(RiverFlowRepository::class);
        $rows->method('latest')->willReturnCallback(static fn(string $gauge): ?array => $latest[$gauge] ?? null);
        $rows->method('between')->willReturn([]);

        $time = new LocalTime(new MockClock('2026-12-17 11:00:00 UTC'), 'Europe/Berlin');

        $config = new HydroConfig(
            [
                'tuerkheim' => ['name' => 'Türkheim', 'river' => 'Wertach', 'url' => 'u', 'design_flow' => 10.0],
                'langerringen' => [
                    'name' => 'Langerringen',
                    'river' => 'Singold',
                    'url' => 'u',
                    'design_flow' => $langerringenDesign,
                ],
            ],
            // SEE3 is new in the MaStR and not assigned; SEE4 is configured but no longer operating
            ['SEE1' => 'tuerkheim', 'SEE2' => 'langerringen', 'SEE4' => 'langerringen'],
            4132,
            'Quelle',
            10,
            180,
            'CC BY 4.0',
        );

        return new HydroProvider(
            $units,
            $config,
            self::estimator(),
            $time,
            new HydroDayCurve($rows, $time),
            new HydroGaugeReadings($rows, $config, $time),
        );
    }

    public function testSumOverBothGaugesAndTheOlderInstantCounts(): void
    {
        $data = $this->provider([
            'tuerkheim' => ['at' => new DateTimeImmutable('2026-12-17 10:45 UTC'), 'flowM3s' => 5.0],
            'langerringen' => ['at' => new DateTimeImmutable('2026-12-17 10:30 UTC'), 'flowM3s' => 0.8],
        ])->hydro();

        // 2590 × 0.5 + 55 × 0.8
        static::assertSame(1339.0, $data['nowKw']);
        static::assertSame(2645.0, $data['capacityKw']);
        static::assertSame(2, $data['units']);
        static::assertSame('2026-12-17T11:30:00+01:00', $data['asOf']);
        $consumption = self::estimator()->kw(new DateTimeImmutable('2026-12-17 10:30 UTC'));
        static::assertEqualsWithDelta(1339.0 / $consumption, $data['consumptionShare'], 0.0001);
        static::assertSame(0.506, $data['shareOfCapacity']);
    }

    public function testNoPartialSumWhenOneGaugeHasNoData(): void
    {
        $provider = $this->provider([
            'tuerkheim' => ['at' => new DateTimeImmutable('2026-12-17 10:45 UTC'), 'flowM3s' => 5.0],
        ]);

        static::assertNull($provider->hydro()['nowKw']);
        static::assertNull($provider->nowKw());
    }

    public function testNoPartialSumWhenOneGaugeIsTooOld(): void
    {
        $data = $this->provider([
            'tuerkheim' => ['at' => new DateTimeImmutable('2026-12-17 10:45 UTC'), 'flowM3s' => 5.0],
            'langerringen' => ['at' => new DateTimeImmutable('2026-12-17 07:59 UTC'), 'flowM3s' => 0.8],
        ])->hydro();

        static::assertNull($data['nowKw']);
        static::assertSame('2026-12-17T08:59:00+01:00', $data['asOf']);
    }

    public function testNotCalibrated(): void
    {
        $data = $this->provider([
            'tuerkheim' => ['at' => new DateTimeImmutable('2026-12-17 10:45 UTC'), 'flowM3s' => 5.0],
            'langerringen' => ['at' => new DateTimeImmutable('2026-12-17 10:45 UTC'), 'flowM3s' => 0.8],
        ], null)->hydro();

        static::assertFalse($data['calibrated']);
        static::assertNull($data['nowKw']);
    }

    public function testCountsUnassignedOperatingUnits(): void
    {
        static::assertSame(1, $this->provider([])->unassignedUnits());
    }
}
