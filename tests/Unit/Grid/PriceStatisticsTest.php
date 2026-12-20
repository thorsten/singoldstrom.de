<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grid;

use App\Grid\PriceStatistics;
use PHPUnit\Framework\TestCase;

final class PriceStatisticsTest extends TestCase
{
    /**
     * @param array<int, ?float> $changes slot => price
     *
     * @return list<?float>
     */
    private static function day(?float $fill, array $changes = []): array
    {
        $slots = array_fill(0, 96, $fill);
        foreach ($changes as $slot => $price) {
            $slots[$slot] = $price;
        }

        return array_values($slots);
    }

    public function testMeanIgnoresMissingValuesAndRounds(): void
    {
        static::assertSame(10.3, PriceStatistics::mean([10.0, null, 10.5]));
        static::assertSame(-2.0, PriceStatistics::mean([-4.0, 0.0]));
        static::assertNull(PriceStatistics::mean([null, null]));
        static::assertNull(PriceStatistics::mean([]));
    }

    public function testHoursAreMeansOfFourQuarterHours(): void
    {
        $hours = PriceStatistics::hours(self::day(10.0, [
            0 => 20.0, // 00:00 → hour 0: (20 + 3 × 10) ÷ 4
            4 => null,
            5 => null,
            6 => null,
            7 => null, // hour 1 has no price
            8 => null,
            9 => 4.0,
            10 => 6.0,
            11 => null, // hour 2: only two quarter hours
        ]));

        static::assertCount(24, $hours);
        static::assertSame(12.5, $hours[0]);
        static::assertNull($hours[1]);
        static::assertSame(5.0, $hours[2]);
        static::assertSame(10.0, $hours[23]);
    }

    public function testRangeOfADay(): void
    {
        static::assertSame(
            ['min' => -4.2, 'max' => 31.0],
            PriceStatistics::range(self::day(10.0, [
                53 => -4.2,
                72 => 31.0,
                8 => null,
            ])),
        );
        static::assertSame(['min' => null, 'max' => null], PriceStatistics::range(self::day(null)));
    }

    public function testSummaryOfSeveralDays(): void
    {
        $summary = PriceStatistics::summary([
            // 17.12.: 12:00–13:00 at −4 ct, one more negative quarter hour at 14:00
            '2026-12-17' => self::day(10.0, [48 => -4.0, 49 => -4.0, 50 => -4.0, 51 => -4.0, 56 => -1.0]),
            // 16.12.: 18:00–19:00 at 40 ct
            '2026-12-16' => self::day(20.0, [72 => 40.0, 73 => 40.0, 74 => 40.0, 75 => 40.0]),
            '2026-12-15' => self::day(null),
        ]);

        // (91 × 10 − 16 − 1 + 92 × 20 + 160) ÷ 192 = 15.07
        static::assertSame(15.1, $summary['average']);
        static::assertSame(['date' => '2026-12-17', 'hour' => 12, 'price' => -4.0], $summary['cheapestHour']);
        static::assertSame(['date' => '2026-12-16', 'hour' => 18, 'price' => 40.0], $summary['dearestHour']);
        static::assertSame(1.25, $summary['negativeHours']);
    }

    public function testEqualHoursKeepTheNewestDay(): void
    {
        $summary = PriceStatistics::summary(['2026-12-17' => self::day(10.0), '2026-12-16' => self::day(10.0)]);

        static::assertSame(['date' => '2026-12-17', 'hour' => 0, 'price' => 10.0], $summary['cheapestHour']);
        static::assertSame(['date' => '2026-12-17', 'hour' => 0, 'price' => 10.0], $summary['dearestHour']);
        static::assertSame(0.0, $summary['negativeHours']);
    }

    public function testSummaryWithoutPrices(): void
    {
        static::assertSame(
            ['average' => null, 'cheapestHour' => null, 'dearestHour' => null, 'negativeHours' => 0.0],
            PriceStatistics::summary(['2026-12-17' => self::day(null)]),
        );
        static::assertSame(
            ['average' => null, 'cheapestHour' => null, 'dearestHour' => null, 'negativeHours' => 0.0],
            PriceStatistics::summary([]),
        );
    }

    public function testTypicalDayIsTheMeanPerQuarterHour(): void
    {
        $typical = PriceStatistics::typicalDay([
            '2026-12-17' => self::day(10.0, [48 => -2.0, 8 => null]),
            '2026-12-16' => self::day(20.0, [8 => null]),
            '2026-12-15' => self::day(null, [0 => 3.0]),
        ]);

        static::assertCount(96, $typical);
        static::assertSame(11.0, $typical[0]); // (10 + 20 + 3) ÷ 3
        static::assertSame(15.0, $typical[1]);
        static::assertSame(9.0, $typical[48]); // (−2 + 20) ÷ 2
        static::assertNull($typical[8]);
    }

    public function testMarksValuesAboveAShareOfThePeak(): void
    {
        // Peak 200 kW: above 50 % means more than 100 kW, exactly 100 kW does not count
        $power = [0.0, 60.0, 100.0, 100.1, 200.0, 150.0, null, 20.0];

        static::assertSame([3, 4, 5], PriceStatistics::above($power, 0.5));
        static::assertSame([4], PriceStatistics::above($power, 0.9));
        static::assertSame(200.0, PriceStatistics::peak($power));
    }

    public function testMarksAgainstAGivenPeak(): void
    {
        // Hourly means against the peak of the quarter hours
        static::assertSame([1], PriceStatistics::above([90.0, 120.0], 0.5, 200.0));
    }

    public function testADayWithoutOutputHasNoMarks(): void
    {
        static::assertSame([], PriceStatistics::above([0.0, 0.0, null], 0.5));
        static::assertSame([], PriceStatistics::above([], 0.5));
        static::assertSame([], PriceStatistics::above([null], 0.5));
        static::assertNull(PriceStatistics::peak([null]));
    }

    public function testTypicalDayWithoutDays(): void
    {
        static::assertSame(array_fill(0, 96, null), PriceStatistics::typicalDay([]));
    }
}
