<?php

declare(strict_types=1);

namespace App\Tests\Unit\Charging;

use App\Charging\Usage\UsageIntervals;
use App\Enum\ChargePointStatus;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class UsageIntervalsTest extends TestCase
{
    private const string ZONE = 'Europe/Berlin';

    /**
     * @param list<array{ChargePointStatus, string}> $changes status and local time
     *
     * @return array<int, array{available: int, occupied: int, outOfService: int}>
     */
    private static function perHour(array $changes, string $day = '2026-12-22'): array
    {
        $zone = new DateTimeZone(self::ZONE);
        $start = new DateTimeImmutable($day . ' 00:00:00', $zone);

        return UsageIntervals::perHour(
            array_map(static fn(array $change): array => [
                'status' => $change[0],
                'at' => new DateTimeImmutable($change[1], $zone)->setTimezone(new DateTimeZone('UTC')),
            ], $changes),
            $start,
            $start->modify('+1 day'),
            $zone,
        );
    }

    public function testWithoutChangesNothingIsKnown(): void
    {
        static::assertSame([], self::perHour([]));
    }

    public function testStatusFromBeforeTheDayFillsAllHours(): void
    {
        $hours = self::perHour([[ChargePointStatus::Available, '2026-12-20 15:00:00']]);

        static::assertCount(24, $hours);
        static::assertSame(['available' => 3600, 'occupied' => 0, 'outOfService' => 0], $hours[0]);
        static::assertSame(['available' => 3600, 'occupied' => 0, 'outOfService' => 0], $hours[23]);
    }

    public function testChangesSplitAtTheHour(): void
    {
        $hours = self::perHour([
            [ChargePointStatus::Available, '2026-12-21 20:00:00'],
            [ChargePointStatus::Occupied,  '2026-12-22 08:20:00'],
            [ChargePointStatus::Available, '2026-12-22 09:10:00'],
        ]);

        static::assertSame(['available' => 3600, 'occupied' => 0, 'outOfService' => 0], $hours[7]);
        static::assertSame(['available' => 1200, 'occupied' => 2400, 'outOfService' => 0], $hours[8]);
        static::assertSame(['available' => 3000, 'occupied' => 600, 'outOfService' => 0], $hours[9]);
    }

    public function testTimeBeforeTheFirstChangeIsUnknown(): void
    {
        $hours = self::perHour([[ChargePointStatus::OutOfService, '2026-12-22 10:30:00']]);

        static::assertSame(range(10, 23), array_keys($hours));
        static::assertSame(['available' => 0, 'occupied' => 0, 'outOfService' => 1800], $hours[10]);
    }

    public function testUnknownTimeIsLeftOut(): void
    {
        $hours = self::perHour([
            [ChargePointStatus::Available, '2026-12-21 20:00:00'],
            [ChargePointStatus::Unknown,   '2026-12-22 12:00:00'],
            [ChargePointStatus::Available, '2026-12-22 14:00:00'],
        ]);

        static::assertArrayNotHasKey(12, $hours);
        static::assertArrayNotHasKey(13, $hours);
        static::assertSame(3600, $hours[14]['available']);
    }

    public function testOfTwoChangesAtTheSameInstantTheLaterWins(): void
    {
        $hours = self::perHour([
            [ChargePointStatus::Available, '2026-12-22 10:00:00'],
            [ChargePointStatus::Occupied,  '2026-12-22 10:00:00'],
        ]);

        static::assertSame(['available' => 0, 'occupied' => 3600, 'outOfService' => 0], $hours[10]);
    }

    public function testChangesAfterTheDayDoNotCount(): void
    {
        $hours = self::perHour([
            [ChargePointStatus::Available, '2026-12-21 20:00:00'],
            [ChargePointStatus::Occupied,  '2026-12-23 08:00:00'],
        ]);

        static::assertSame(86_400, array_sum(array_column($hours, 'available')));
        static::assertSame(0, array_sum(array_column($hours, 'occupied')));
    }

    public function testDayWith23Hours(): void
    {
        $hours = self::perHour([[ChargePointStatus::Available, '2027-03-01 00:00:00']], '2027-03-28');

        static::assertArrayNotHasKey(2, $hours);
        static::assertSame(82_800, array_sum(array_column($hours, 'available')));
    }

    public function testDayWith25Hours(): void
    {
        $hours = self::perHour([[ChargePointStatus::Available, '2027-10-01 00:00:00']], '2027-10-31');

        static::assertSame(7200, $hours[2]['available']);
        static::assertSame(90_000, array_sum(array_column($hours, 'available')));
    }
}
