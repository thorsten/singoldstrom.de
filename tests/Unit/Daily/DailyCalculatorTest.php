<?php

declare(strict_types=1);

namespace App\Tests\Unit\Daily;

use App\Daily\DailyCalculator;
use PHPUnit\Framework\TestCase;

final class DailyCalculatorTest extends TestCase
{
    private const int T0 = 1_781_942_400; // any quarter-hour aligned timestamp

    /**
     * @param list<array{float, float}> $values [kw, consumptionKw] per quarter hour, starting at T0 + 900
     * @param list<int> $gaps indices to drop
     *
     * @return list<array{timestamp: int, kw: float, consumptionKw: float, satellite: bool}>
     */
    private static function quarters(array $values, array $gaps = [], bool $satellite = false): array
    {
        $quarters = [];
        foreach ($values as $index => [$kw, $consumption]) {
            if (in_array($index, $gaps, true)) {
                continue;
            }
            $quarters[] = [
                'timestamp' => self::T0 + (($index + 1) * 900),
                'kw' => $kw,
                'consumptionKw' => $consumption,
                'satellite' => $satellite,
            ];
        }

        return $quarters;
    }

    public function testSumsEnergyAndFindsThePeak(): void
    {
        $figures = DailyCalculator::calculate(self::quarters([[100.0, 500.0], [400.0, 500.0], [200.0, 500.0]]));

        static::assertEqualsWithDelta(175.0, $figures->energyKwh, 0.001); // (100 + 400 + 200) × 0.25
        static::assertSame(400.0, $figures->peakKw);
        static::assertSame(self::T0 + 1800, $figures->peakAt);
        static::assertSame(0, $figures->greenMinutes);
        static::assertNull($figures->greenFrom);
        static::assertFalse($figures->corrected);
    }

    public function testLongestGreenPhaseStartsAtTheBeginningOfItsFirstQuarter(): void
    {
        // green, green, not, green, green, green
        $figures = DailyCalculator::calculate(self::quarters([
            [600.0, 500.0],
            [600.0, 500.0],
            [400.0, 500.0],
            [500.0, 500.0],
            [700.0, 500.0],
            [900.0, 500.0],
        ]));

        static::assertSame(45, $figures->greenMinutes);
        static::assertSame(self::T0 + (3 * 900), $figures->greenFrom);
        static::assertSame(self::T0 + (6 * 900), $figures->greenTo);
    }

    public function testAGapEndsTheGreenPhase(): void
    {
        $figures = DailyCalculator::calculate(self::quarters([
            [600.0, 500.0],
            [600.0, 500.0],
            [600.0, 500.0],
            [600.0, 500.0],
        ], gaps: [2]));

        static::assertSame(30, $figures->greenMinutes);
        static::assertSame(self::T0, $figures->greenFrom);
    }

    public function testEqualPhasesKeepTheEarlierOne(): void
    {
        $figures = DailyCalculator::calculate(self::quarters([[600.0, 500.0], [0.0, 500.0], [600.0, 500.0]]));

        static::assertSame(15, $figures->greenMinutes);
        static::assertSame(self::T0, $figures->greenFrom);
    }

    public function testZeroOutputIsNeverGreenAndHasNoPeakTime(): void
    {
        $figures = DailyCalculator::calculate(self::quarters([[0.0, 0.0], [0.0, 0.0]]));

        static::assertSame(0, $figures->greenMinutes);
        static::assertSame(0.0, $figures->peakKw);
        static::assertNull($figures->peakAt);
    }

    public function testSatelliteValuesMarkTheDayAsCorrected(): void
    {
        static::assertTrue(DailyCalculator::calculate(self::quarters([[1.0, 1.0]], satellite: true))->corrected);
    }
}
