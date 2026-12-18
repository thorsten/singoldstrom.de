<?php

declare(strict_types=1);

namespace App\Tests\Unit\Consumption;

use App\Consumption\ConsumptionEstimator;
use App\Consumption\DayType;
use App\Consumption\DayTypeResolver;
use App\Consumption\LoadProfiles;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class ConsumptionEstimatorTest extends TestCase
{
    private const string FILE = __DIR__ . '/../../../config/load-profiles/bdew-2025.json';

    private static function estimator(
        float $households = 17_300,
        float $commercial = 56_800,
        float $municipal = 2_400,
        float $band = 0.5,
    ): ConsumptionEstimator {
        return new ConsumptionEstimator(
            new LoadProfiles(self::FILE),
            new DayTypeResolver(),
            $households,
            $commercial,
            $municipal,
            $band,
            'Europe/Berlin',
        );
    }

    /** Sum of all quarter hours of a year in MWh */
    private static function yearMwh(ConsumptionEstimator $estimator, int $year): float
    {
        $utc = new DateTimeZone('UTC');
        $local = new DateTimeZone('Europe/Berlin');
        $end = new DateTimeImmutable(sprintf('%d-01-01 00:00', $year + 1), $local)->setTimezone($utc);
        $sum = 0.0;
        for (
            $t = new DateTimeImmutable(sprintf('%d-01-01 00:15', $year), $local)->setTimezone($utc);
            $t <= $end;
            $t = $t->modify('+15 minutes')
        ) {
            $sum += $estimator->kw($t) / 4;
        }

        return $sum / 1000;
    }

    public function testHouseholdDynamisationIsApplied(): void
    {
        $zone = new DateTimeZone('Europe/Berlin');
        $early = new DateTimeImmutable('2026-01-08 12:00', $zone); // Thursday, day 8
        $late = new DateTimeImmutable('2026-01-29 12:00', $zone); // Thursday, day 29
        $resolver = new DayTypeResolver();
        static::assertSame(DayType::Workday, $resolver->resolve($early));
        static::assertSame(DayType::Workday, $resolver->resolve($late));

        $estimator = self::estimator(1_000, 0, 0, 0.0);
        $f = static fn(int $t): float => (
            (-3.92e-10 * ($t ** 4)) + (3.2e-7 * ($t ** 3)) - (7.02e-5 * ($t ** 2)) + (2.1e-3 * $t) + 1.24
        );

        $ratio = $estimator->kw($early->modify('+15 minutes')) / $estimator->kw($late->modify('+15 minutes'));

        static::assertEqualsWithDelta($f(8) / $f(29), $ratio, 1e-9 * ($f(8) / $f(29)));
    }

    public function testYearSumsToTheConfiguredConsumption(): void
    {
        $estimator = self::estimator();

        static::assertSame(76_500.0, $estimator->annualMwh());
        static::assertEqualsWithDelta(76_500.0, self::yearMwh($estimator, 2026), 76.5);
        static::assertEqualsWithDelta(76_500.0, self::yearMwh($estimator, 2028), 76.5); // leap year
    }

    public function testBandLoadIsConstant(): void
    {
        $estimator = self::estimator(0, 1000, 0, 1.0);

        $night = $estimator->kw(new DateTimeImmutable('2026-12-17 03:00 UTC'));
        $noon = $estimator->kw(new DateTimeImmutable('2026-06-14 11:00 UTC'));

        static::assertEqualsWithDelta((1000 * 1000) / 8760, $night, 0.01);
        static::assertEqualsWithDelta($night, $noon, 0.0001);
    }

    public function testCommercialWorkdayNoonExceedsSundayNoon(): void
    {
        $estimator = self::estimator(0, 1000, 0, 0.0);

        $workday = $estimator->kw(new DateTimeImmutable('2026-12-17 12:00', new DateTimeZone('Europe/Berlin')));
        $sunday = $estimator->kw(new DateTimeImmutable('2026-12-20 12:00', new DateTimeZone('Europe/Berlin')));

        static::assertGreaterThan($sunday * 1.5, $workday);
    }

    public function testHouseholdEveningExceedsNight(): void
    {
        $estimator = self::estimator(1000, 0, 0, 0.0);
        $zone = new DateTimeZone('Europe/Berlin');

        static::assertGreaterThan(
            $estimator->kw(new DateTimeImmutable('2026-12-17 04:00', $zone)) * 1.5,
            $estimator->kw(new DateTimeImmutable('2026-12-17 19:00', $zone)),
        );
    }

    public function testDaylightSavingDaysHaveAValueForEveryQuarterHour(): void
    {
        $estimator = self::estimator();
        $utc = new DateTimeZone('UTC');

        foreach (['2026-03-28 23:00', '2026-10-24 22:00'] as $start) {
            $t = new DateTimeImmutable($start, $utc);
            for ($i = 0; $i < 100; ++$i) {
                static::assertGreaterThan(0.0, $estimator->kw($t));
                $t = $t->modify('+15 minutes');
            }
        }
    }

    public function testFirstQuarterHourOfTheYearBelongsToTheOldYear(): void
    {
        // G25 only (no dynamisation): the value depends on month, day type, slot and the year's normalisation
        $estimator = self::estimator(0, 1000, 0, 0.0);
        $zone = new DateTimeZone('Europe/Berlin');

        // 01.01.2027 00:00 covers 31.12.2026 23:45–24:00: December, SA (31.12. on a Thursday), slot 95, year 2026.
        // 25.12.2026 00:00 covers 24.12.2026 23:45–24:00: the same month, day type, slot and year.
        $boundary = $estimator->kw(new DateTimeImmutable('2027-01-01 00:00', $zone));
        $christmasEve = $estimator->kw(new DateTimeImmutable('2026-12-25 00:00', $zone));
        // 01.01.2027 00:15 already belongs to 2027 (holiday, January)
        $newYear = $estimator->kw(new DateTimeImmutable('2027-01-01 00:15', $zone));

        static::assertEqualsWithDelta($christmasEve, $boundary, 1e-9);
        static::assertNotEqualsWithDelta($boundary, $newYear, 1e-9);
    }
}
