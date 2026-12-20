<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grid;

use App\Grid\PriceHistoryProvider;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PriceHistoryProviderTest extends TestCase
{
    #[DataProvider('conversions')]
    public function testConvertsEuroPerMegawattHourToCentsPerKilowattHour(float $eurPerMwh, float $centsPerKwh): void
    {
        static::assertSame($centsPerKwh, PriceHistoryProvider::centsPerKwh($eurPerMwh));
    }

    /**
     * @return iterable<string, array{float, float}>
     */
    public static function conversions(): iterable
    {
        yield 'one tenth' => [100.0, 10.0];
        yield 'zero' => [0.0, 0.0];
        yield 'negative' => [-42.0, -4.2];
        yield 'rounded to one decimal' => [161.65, 16.2];
        yield 'technical price cap of the day-ahead auction' => [4000.0, 400.0];
        yield 'a legend up to 79.5 ct needs 994 €/MWh' => [994.0, 99.4];
    }

    public function testNormalDayHas96Slots(): void
    {
        $zone = new DateTimeZone('Europe/Berlin');
        $prices = [];
        $start = new DateTimeImmutable('2026-12-10 00:00', $zone);
        for ($i = 0; $i < 96; ++$i) {
            $prices[] = [$start->modify(sprintf('+%d minutes', $i * 15)), 100.0 + $i];
        }

        $slots = PriceHistoryProvider::slots($prices, $zone);

        static::assertCount(96, $slots);
        static::assertSame(10.0, $slots[0]); // 100 €/MWh = 10,0 ct/kWh
        static::assertSame(19.5, $slots[95]);
    }

    public function testSpringForwardLeavesTheMissingHourNull(): void
    {
        // 29.03.2026: 02:00–03:00 does not exist, 92 quarter hours
        $zone = new DateTimeZone('Europe/Berlin');
        $prices = [];
        $start = new DateTimeImmutable('2026-03-28 23:00', new DateTimeZone('UTC')); // 00:00 local
        for ($i = 0; $i < 92; ++$i) {
            $prices[] = [$start->modify(sprintf('+%d minutes', $i * 15)), 50.0];
        }

        $slots = PriceHistoryProvider::slots($prices, $zone);

        static::assertCount(96, $slots);
        static::assertSame([null, null, null, null], array_slice($slots, 8, 4));
        static::assertSame(5.0, $slots[7]);
        static::assertSame(5.0, $slots[12]);
    }

    public function testFallBackAveragesTheDoubleHour(): void
    {
        // 25.10.2026: 02:00–03:00 happens twice, 100 quarter hours
        $zone = new DateTimeZone('Europe/Berlin');
        $prices = [];
        $start = new DateTimeImmutable('2026-10-24 22:00', new DateTimeZone('UTC')); // 00:00 local
        for ($i = 0; $i < 100; ++$i) {
            // first 02:00 hour (index 8–11): 40, second (12–15): 60, everything else 100
            $prices[] = [
                $start->modify(sprintf('+%d minutes', $i * 15)),
                match (true) {
                    $i >= 8 && $i < 12 => 40.0,
                    $i >= 12 && $i < 16 => 60.0,
                    default => 100.0,
                },
            ];
        }

        $slots = PriceHistoryProvider::slots($prices, $zone);

        static::assertCount(96, $slots);
        static::assertSame(5.0, $slots[8]); // mean of 40 and 60 €/MWh
        static::assertSame(10.0, $slots[12]); // 03:00 local
    }

    public function testQuarterHoursKeepTheUnitAndThePrecision(): void
    {
        $zone = new DateTimeZone('Europe/Berlin');

        $values = PriceHistoryProvider::quarterHours([
            [new DateTimeImmutable('2026-12-10 12:00', $zone), 161.65],
            [new DateTimeImmutable('2026-12-10 12:05', $zone), 100.0],
        ], $zone);

        static::assertCount(96, $values);
        static::assertSame(130.825, $values[48]);
        static::assertNull($values[49]);
    }

    public function testNegativePricesStayNegative(): void
    {
        $zone = new DateTimeZone('Europe/Berlin');

        $slots = PriceHistoryProvider::slots([[new DateTimeImmutable('2026-12-10 12:00', $zone), -42.0]], $zone);

        static::assertSame(-4.2, $slots[48]);
        static::assertNull($slots[0]);
    }
}
