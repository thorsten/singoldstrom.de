<?php

declare(strict_types=1);

namespace App\Tests\Unit\Hydro;

use App\Hydro\DesignFlowCalibrator;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DesignFlowCalibratorTest extends TestCase
{
    /**
     * @param callable(DateTimeImmutable): ?float $flow null = day missing
     *
     * @return array<string, float>
     */
    private static function series(string $from, string $to, callable $flow): array
    {
        $daily = [];
        for ($day = new DateTimeImmutable($from); $day <= new DateTimeImmutable($to); $day = $day->modify('+1 day')) {
            $value = $flow($day);
            if (null !== $value) {
                $daily[$day->format('Y-m-d')] = $value;
            }
        }

        return $daily;
    }

    public function testConstantFlowHasAClosedSolution(): void
    {
        // 2025 has 8760 h: 8760 × 2 ÷ Q = 4132  =>  Q = 4.2401
        $daily = self::series('2025-01-01', '2026-03-01', static fn(): float => 2.0);

        $result = new DesignFlowCalibrator()->calibrate($daily, 4132.0, 10);

        static::assertEqualsWithDelta(4.2401, $result->designFlow, 0.0005);
        static::assertSame([2025], array_keys($result->hoursByYear));
        static::assertEqualsWithDelta(4132.0, $result->hoursByYear[2025], 0.5);
        static::assertSame([], $result->skippedYears);
    }

    public function testHighFlowDaysAreCappedAndTheMeanOverTheYearsHitsTheTarget(): void
    {
        // January to April at 10 m³/s, the rest of each year at 1 m³/s
        $daily = self::series(
            '2023-01-01',
            '2026-01-15',
            static fn(DateTimeImmutable $day): float => (int) $day->format('n') <= 4 ? 10.0 : 1.0,
        );

        $result = new DesignFlowCalibrator()->calibrate($daily, 4132.0, 2);

        // Only the last two full years before the newest year in the data
        static::assertSame([2024, 2025], array_keys($result->hoursByYear));
        static::assertEqualsWithDelta(4132.0, array_sum($result->hoursByYear) / 2, 0.5);
        // The solution lies between the two flows (about 4.7 m³/s), so the wet months run at full power
        static::assertGreaterThan(1.0, $result->designFlow);
        static::assertLessThan(10.0, $result->designFlow);
    }

    public function testAYearWithTooManyGapsIsSkippedAndFewGapsCountWithTheYearlyMean(): void
    {
        $daily = self::series('2024-01-01', '2026-01-15', static function (DateTimeImmutable $day): ?float {
            // 2024: all of February missing (29 days); 2025: five days missing
            if (
                '2024-02' === $day->format('Y-m')
                || in_array(
                    $day->format('Y-m-d'),
                    ['2025-03-01', '2025-03-02', '2025-03-03', '2025-03-04', '2025-03-05'],
                    true,
                )
            ) {
                return null;
            }

            return 2.0;
        });

        $result = new DesignFlowCalibrator()->calibrate($daily, 4132.0, 10);

        static::assertSame([2024], $result->skippedYears);
        static::assertSame([2025], array_keys($result->hoursByYear));
        // The five gaps count with the yearly mean, so the closed solution still holds
        static::assertEqualsWithDelta(4.2401, $result->designFlow, 0.0005);
    }

    public function testThrowsWithoutAUsableYear(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('no full year');

        new DesignFlowCalibrator()->calibrate(
            self::series('2026-01-01', '2026-06-30', static fn(): float => 2.0),
            4132.0,
            10,
        );
    }

    public function testThrowsWhenTheTargetCannotBeReached(): void
    {
        // The river is dry on 300 days: at most 65 × 24 = 1560 full-load hours
        $daily = self::series(
            '2025-01-01',
            '2026-01-15',
            static fn(DateTimeImmutable $day): float => (int) $day->format('z') < 65 ? 2.0 : 0.0,
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('cannot be reached');

        new DesignFlowCalibrator()->calibrate($daily, 4132.0, 10);
    }
}
