<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grid;

use App\Grid\BestTimeCalculator;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class BestTimeCalculatorTest extends TestCase
{
    private static function calculator(): BestTimeCalculator
    {
        return new BestTimeCalculator(0.5, 0.3, 0.2, 3);
    }

    /**
     * @param list<array{?float, ?float, float}> $values price, renewable, pvKw per hour from 00:00 local
     *
     * @return list<array{start: DateTimeImmutable, price: ?float, renewable: ?float, pvKw: float}>
     */
    private static function hours(array $values, string $day = '2026-12-18'): array
    {
        $start = new DateTimeImmutable($day . ' 00:00', new DateTimeZone('Europe/Berlin'));
        $hours = [];
        foreach ($values as $index => [$price, $renewable, $pvKw]) {
            $hours[] = [
                'start' => $start->modify("+{$index} hours"),
                'price' => $price,
                'renewable' => $renewable,
                'pvKw' => $pvKw,
            ];
        }

        return $hours;
    }

    public function testScoreCombinesTheWeightedParts(): void
    {
        $result = self::calculator()->day(
            self::hours([
                [50.0, 100.0, 10.0], // cheapest, fully renewable, PV peak → 1.0
                [150.0, 0.0, 0.0], // most expensive, nothing renewable, no PV → 0.0
                [100.0, 50.0, 5.0], // 0.5·0.5 + 0.3·0.5 + 0.2·0.5 = 0.5
            ]),
            10.0,
        );

        static::assertEqualsWithDelta(1.0, $result['hours'][0]['score'], 1e-9);
        static::assertEqualsWithDelta(0.0, $result['hours'][1]['score'], 1e-9);
        static::assertEqualsWithDelta(0.5, $result['hours'][2]['score'], 1e-9);
    }

    public function testNegativePricesAreTheBestPrices(): void
    {
        $result = self::calculator()->day(self::hours([[-20.0, 0.0, 0.0], [80.0, 0.0, 0.0]]), 0.0);

        static::assertEqualsWithDelta(0.3, $result['hours'][0]['score'], 1e-9);
        static::assertEqualsWithDelta(0.0, $result['hours'][1]['score'], 1e-9);
    }

    public function testEqualPricesAndNoPvUseNeutralValues(): void
    {
        $result = self::calculator()->day(self::hours([[80.0, 40.0, 0.0], [80.0, 40.0, 0.0]]), 0.0);

        // 0.5·0.4 + 0.3·0.5 + 0.2·0 = 0.35
        static::assertEqualsWithDelta(0.35, $result['hours'][0]['score'], 1e-9);
    }

    public function testWindowIsTheBestThreeConsecutiveHoursAndTheEarlierOnTies(): void
    {
        $values = array_fill(0, 24, [100.0, 20.0, 0.0]);
        foreach ([11, 12, 13] as $hour) {
            $values[$hour] = [100.0, 90.0, 0.0];
        }
        foreach ([18, 19, 20] as $hour) {
            $values[$hour] = [100.0, 90.0, 0.0];
        }

        $window = self::calculator()->day(self::hours($values), 0.0)['window'];

        static::assertNotNull($window);
        static::assertSame('2026-12-18 11:00', $window['from']->format('Y-m-d H:i'));
        static::assertSame('2026-12-18 14:00', $window['to']->format('Y-m-d H:i'));
    }

    public function testWindowOnlyStartsInTheFuture(): void
    {
        $values = array_fill(0, 24, [100.0, 20.0, 0.0]);
        foreach ([11, 12, 13] as $hour) {
            $values[$hour] = [100.0, 90.0, 0.0];
        }
        foreach ([18, 19, 20] as $hour) {
            $values[$hour] = [100.0, 80.0, 0.0];
        }
        $notBefore = new DateTimeImmutable('2026-12-18 11:20', new DateTimeZone('Europe/Berlin'));

        $window = self::calculator()->day(self::hours($values), 0.0, $notBefore)['window'];

        static::assertNotNull($window);
        // 11–14 has already started; 12–15 includes a weak hour, so 18–21 wins
        static::assertSame('18:00', $window['from']->format('H:i'));

        $late = new DateTimeImmutable('2026-12-18 21:10', new DateTimeZone('Europe/Berlin'));
        static::assertNull(self::calculator()->day(self::hours($values), 0.0, $late)['window']);
    }

    public function testHoursWithoutPriceHaveNoScoreAndBreakWindows(): void
    {
        $values = array_fill(0, 5, [100.0, 50.0, 0.0]);
        $values[2] = [null, 50.0, 0.0];

        $result = self::calculator()->day(self::hours($values), 0.0);

        static::assertNull($result['hours'][2]['score']);
        static::assertNull($result['window']);
        static::assertFalse($result['withoutGridForecast']);
    }

    public function testHoursWithoutRenewableShareAreScoredByPriceAndPvAlone(): void
    {
        // Energy-Charts only forecasts the renewable share for the current day; tomorrow has prices only
        $result = self::calculator()->day(
            self::hours([
                [50.0, null, 10.0], // cheapest, PV peak → (0.3·1 + 0.2·1) / 0.5 = 1.0
                [150.0, null, 0.0], // most expensive, no PV → 0.0
                [100.0, null, 5.0], // (0.3·0.5 + 0.2·0.5) / 0.5 = 0.5
            ]),
            10.0,
        );

        static::assertEqualsWithDelta(1.0, $result['hours'][0]['score'], 1e-9);
        static::assertEqualsWithDelta(0.0, $result['hours'][1]['score'], 1e-9);
        static::assertEqualsWithDelta(0.5, $result['hours'][2]['score'], 1e-9);
        static::assertNotNull($result['window']);
        static::assertTrue($result['withoutGridForecast']);
    }

    public function testHourStartsFollowDaylightSaving(): void
    {
        $zone = new DateTimeZone('Europe/Berlin');

        static::assertCount(24, BestTimeCalculator::hourStarts(new DateTimeImmutable('2026-12-18', $zone)));
        static::assertCount(23, BestTimeCalculator::hourStarts(new DateTimeImmutable('2026-03-29', $zone)));
        $autumn = BestTimeCalculator::hourStarts(new DateTimeImmutable('2026-10-25', $zone));
        static::assertCount(25, $autumn);
        static::assertSame('02:00', $autumn[2]->format('H:i'));
        static::assertSame('02:00', $autumn[3]->format('H:i'));
    }

    public function testWindowEndIsOneRealHourAfterTheLastHourOnTheAutumnChange(): void
    {
        $zone = new DateTimeZone('Europe/Berlin');
        $starts = BestTimeCalculator::hourStarts(new DateTimeImmutable('2026-10-25', $zone));
        $hours = [];
        foreach ($starts as $index => $start) {
            // Hours 00, 01 and the first 02 (CEST) are the best
            $hours[] = ['start' => $start, 'price' => 100.0, 'renewable' => $index <= 2 ? 90.0 : 20.0, 'pvKw' => 0.0];
        }

        $window = self::calculator()->day($hours, 0.0)['window'];

        static::assertNotNull($window);
        static::assertSame($starts[0]->getTimestamp(), $window['from']->getTimestamp());
        // Ends at the start of the second 02:00 (CET), three real hours later
        static::assertSame($starts[3]->getTimestamp(), $window['to']->getTimestamp());
    }

    public function testAverageOfTheQuarterHoursInAnHour(): void
    {
        $hour = new DateTimeImmutable('2026-12-18 10:00 UTC');
        $ts = $hour->getTimestamp();

        static::assertEqualsWithDelta(
            20.0,
            BestTimeCalculator::average([
                $ts => 10.0,
                $ts + 900 => 30.0,
                $ts + 1800 => null,
                $ts + 3600 => 99.0,
            ], $hour),
            1e-9,
        );
        static::assertNull(BestTimeCalculator::average([$ts + 3600 => 5.0], $hour));
    }
}
