<?php

declare(strict_types=1);

namespace App\Tests\Unit\HeatPump;

use App\Api\LocalTime;
use App\HeatPump\HeatPumpModel;
use App\HeatPump\HeatPumpProvider;
use App\Repository\WeatherHourRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class HeatPumpProviderTest extends TestCase
{
    /**
     * @param array<int, float> $hours
     */
    private static function provider(array $hours, string $now = '2026-12-17 11:00:00 UTC'): HeatPumpProvider
    {
        $repository = self::createStub(WeatherHourRepository::class);
        $repository
            ->method('temperatures')
            ->willReturnCallback(static fn(DateTimeImmutable $from, DateTimeImmutable $to): array => array_filter(
                $hours,
                static fn(int $timestamp): bool => (
                    $timestamp >= $from->getTimestamp()
                    && $timestamp < $to->getTimestamp()
                ),
                ARRAY_FILTER_USE_KEY,
            ));

        return new HeatPumpProvider(
            $repository,
            new HeatPumpModel(0.45, 35.0, 55.0, 7.0, 20.0, 15.0),
            new LocalTime(new MockClock($now), 'Europe/Berlin'),
        );
    }

    /**
     * @return array<int, float> every hour from $from (UTC) to $to (exclusive) at $celsius
     */
    private static function hours(string $from, string $to, float $celsius): array
    {
        $result = [];
        $end = new DateTimeImmutable($to)->getTimestamp();
        for ($timestamp = new DateTimeImmutable($from)->getTimestamp(); $timestamp < $end; $timestamp += 3600) {
            $result[$timestamp] = $celsius;
        }

        return $result;
    }

    public function testTodayTomorrowAndMonthToDate(): void
    {
        $hours =
            self::hours('2025-11-30 23:00 UTC', '2025-12-31 23:00 UTC', 4.0)
            + self::hours('2026-11-30 23:00 UTC', '2026-12-18 23:00 UTC', 2.0);

        $data = self::provider($hours)->heatPump();

        static::assertNotNull($data['today']);
        static::assertSame('2026-12-17', $data['today']['date']);
        static::assertSame(2.0, $data['today']['meanC']);
        static::assertSame(2.0, $data['today']['minC']);
        static::assertSame(4.2, $data['today']['copFloor']);
        static::assertSame(2.8, $data['today']['copRadiator']);
        static::assertSame(18.0, $data['today']['degreeDays']);
        static::assertNotNull($data['tomorrow']);
        static::assertSame('2026-12-18', $data['tomorrow']['date']);
        // 1.–16.12.: 16 days × 18 vs. 16 days × 16 last year
        static::assertNotNull($data['monthToDate']);
        static::assertSame('2026-12-01', $data['monthToDate']['from']);
        static::assertSame('2026-12-16', $data['monthToDate']['to']);
        static::assertSame(288.0, $data['monthToDate']['degreeDays']);
        static::assertSame(256.0, $data['monthToDate']['previousYear']);
        static::assertSame(12.5, $data['monthToDate']['changePercent']);
        static::assertSame(0.45, $data['assumptions']['carnotEfficiency']);
    }

    public function testIncompleteDaysAndMissingPreviousYear(): void
    {
        // Today only 19 hours, tomorrow missing, no data last year
        $hours =
            self::hours('2026-11-30 23:00 UTC', '2026-12-16 23:00 UTC', 2.0)
            + self::hours('2026-12-16 23:00 UTC', '2026-12-17 18:00 UTC', 2.0);

        $data = self::provider($hours)->heatPump();

        static::assertNull($data['today']);
        static::assertNull($data['tomorrow']);
        static::assertNotNull($data['monthToDate']);
        static::assertSame(288.0, $data['monthToDate']['degreeDays']);
        static::assertNull($data['monthToDate']['previousYear']);
        static::assertNull($data['monthToDate']['changePercent']);
    }

    public function testComparesOnlyDaysCompleteInBothYears(): void
    {
        // This year 1.–16.12. complete (2 °C); last year only 1.–10.12. (4 °C)
        $hours =
            self::hours('2025-11-30 23:00 UTC', '2025-12-10 23:00 UTC', 4.0)
            + self::hours('2026-11-30 23:00 UTC', '2026-12-18 23:00 UTC', 2.0);

        $month = self::provider($hours)->heatPump()['monthToDate'];

        static::assertNotNull($month);
        // All complete days of this year count; the comparison uses the 10 common days: 180 vs. 160
        static::assertSame(288.0, $month['degreeDays']);
        static::assertSame(160.0, $month['previousYear']);
        static::assertSame(12.5, $month['changePercent']);
    }

    public function testDstDayWith23HoursIsComplete(): void
    {
        // 29.03.2026 in Berlin: 23 hours (23:00 UTC on 28.03. until 22:00 UTC on 29.03.)
        $hours = self::hours('2026-03-28 23:00 UTC', '2026-03-29 22:00 UTC', 8.0);

        $data = self::provider($hours, '2026-03-29 10:00:00 UTC')->heatPump();

        static::assertNotNull($data['today']);
        static::assertSame('2026-03-29', $data['today']['date']);
        static::assertSame(12.0, $data['today']['degreeDays']);
        static::assertNull($data['monthToDate']);
    }

    public function testWarmDayHasNoCopButZeroDegreeDays(): void
    {
        $hours = self::hours('2026-07-14 22:00 UTC', '2026-07-15 22:00 UTC', 24.0);

        $today = self::provider($hours, '2026-07-15 10:00:00 UTC')->heatPump()['today'];

        static::assertNotNull($today);
        static::assertNull($today['copFloor']);
        static::assertNull($today['copRadiator']);
        static::assertSame(0.0, $today['degreeDays']);
    }

    public function testFirstOfTheMonthHasNoMonthToDate(): void
    {
        static::assertNull(self::provider([], '2026-12-01 10:00:00 UTC')->heatPump()['monthToDate']);
    }
}
