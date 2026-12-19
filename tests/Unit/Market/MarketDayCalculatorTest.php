<?php

declare(strict_types=1);

namespace App\Tests\Unit\Market;

use App\Market\MarketDayCalculator;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class MarketDayCalculatorTest extends TestCase
{
    private const int QUARTER = 900;

    private static function at(string $utc): int
    {
        return new DateTimeImmutable($utc . ' UTC')->getTimestamp();
    }

    public function testSumsEnergyAndValue(): void
    {
        $start = self::at('2026-12-19 11:00');
        // 400 kW for 15 minutes = 100 kWh; 100 kWh × 80 €/MWh = 8 €
        $kw = [$start => 400.0, $start + self::QUARTER => 800.0];
        $prices = [$start => 80.0, $start + self::QUARTER => 100.0];

        $figures = MarketDayCalculator::calculate($kw, $prices);

        static::assertEqualsWithDelta(300.0, $figures->energyKwh, 1e-9);
        static::assertEqualsWithDelta(8.0 + 20.0, $figures->valueEur, 1e-9);
        static::assertSame(0, $figures->negativeQuarterHours);
        static::assertSame(0.0, $figures->negativeEnergyKwh);
        static::assertSame(1.0, $figures->pricedShare);
        static::assertSame(2, $figures->pricedQuarterHours);
    }

    public function testNegativePricesLowerTheValue(): void
    {
        $start = self::at('2026-12-19 11:00');
        $kw = [$start => 400.0, $start + self::QUARTER => 400.0];
        $prices = [$start => 80.0, $start + self::QUARTER => -20.0];

        $figures = MarketDayCalculator::calculate($kw, $prices);

        // 100 kWh × 80 €/MWh − 100 kWh × 20 €/MWh
        static::assertEqualsWithDelta(6.0, $figures->valueEur, 1e-9);
        static::assertSame(1, $figures->negativeQuarterHours);
        static::assertEqualsWithDelta(100.0, $figures->negativeEnergyKwh, 1e-9);
    }

    public function testNegativeQuarterHoursCountWithoutGeneration(): void
    {
        $start = self::at('2026-12-19 02:00');
        $figures = MarketDayCalculator::calculate([$start => 0.0], [$start => -1.0, $start + self::QUARTER => -5.0]);

        static::assertSame(2, $figures->negativeQuarterHours);
        static::assertSame(0.0, $figures->negativeEnergyKwh);
    }

    public function testQuarterHoursWithoutPriceDoNotCountTowardsTheValue(): void
    {
        $start = self::at('2026-12-19 11:00');
        $kw = [$start => 400.0, $start + self::QUARTER => 400.0, $start + (2 * self::QUARTER) => 400.0];
        $prices = [$start => 80.0, $start + self::QUARTER => null];

        $figures = MarketDayCalculator::calculate($kw, $prices);

        static::assertEqualsWithDelta(300.0, $figures->energyKwh, 1e-9);
        static::assertEqualsWithDelta(8.0, $figures->valueEur, 1e-9);
        static::assertEqualsWithDelta(1 / 3, $figures->pricedShare, 1e-9);
        static::assertSame(1, $figures->pricedQuarterHours);
    }

    public function testNoGenerationGivesFullPricedShare(): void
    {
        $start = self::at('2026-12-19 03:00');
        $figures = MarketDayCalculator::calculate([$start => 0.0], [$start => 90.0]);

        static::assertSame(0.0, $figures->energyKwh);
        static::assertSame(1.0, $figures->pricedShare);
    }

    public function testNothingAtAll(): void
    {
        $figures = MarketDayCalculator::calculate([], []);

        static::assertSame(0.0, $figures->valueEur);
        static::assertSame(0, $figures->pricedQuarterHours);
        static::assertSame(1.0, $figures->pricedShare);
    }

    public function testDaylightSavingDayCountsAllQuarterHours(): void
    {
        // 25.10.2026 local has 25 hours: 24.10. 22:00 UTC to 25.10. 23:00 UTC
        $from = self::at('2026-10-24 22:00');
        $prices = [];
        for ($timestamp = $from; $timestamp < self::at('2026-10-25 23:00'); $timestamp += self::QUARTER) {
            $prices[$timestamp] = -1.0;
        }

        static::assertSame(100, MarketDayCalculator::calculate([], $prices)->negativeQuarterHours);
    }
}
