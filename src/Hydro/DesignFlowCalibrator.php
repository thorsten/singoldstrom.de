<?php

declare(strict_types=1);

namespace App\Hydro;

use DateTimeImmutable;
use RuntimeException;

/**
 * Finds the design flow of a gauge: the flow at which a run-of-river unit reaches its rated power, chosen so that the
 * mean full-load hours of the last full calendar years match the target.
 */
final readonly class DesignFlowCalibrator
{
    private const int ITERATIONS = 60;

    /**
     * @param array<string, float> $daily Y-m-d => daily mean discharge in m³/s
     */
    public function calibrate(array $daily, float $targetHours, int $years, int $maxMissingDays = 10): CalibrationResult
    {
        if ([] === $daily) {
            throw new RuntimeException('no daily values');
        }
        $newest = (int) substr(max(array_keys($daily)), 0, 4);

        $series = [];
        $skipped = [];
        for ($year = $newest - $years; $year < $newest; ++$year) {
            $flows = self::year($daily, $year);
            $expected = (int) new DateTimeImmutable($year . '-12-31')->format('z') + 1;
            $present = array_filter($flows, static fn(?float $flow): bool => null !== $flow);
            if ([] === $present) {
                continue;
            }
            if (($expected - count($present)) > $maxMissingDays) {
                $skipped[] = $year;
                continue;
            }
            $mean = array_sum($present) / count($present);
            $series[$year] = array_map(static fn(?float $flow): float => max(0.0, $flow ?? $mean), $flows);
        }
        if ([] === $series) {
            throw new RuntimeException('no full year with enough daily values');
        }

        $low = 1e-6;
        $high = (self::peak($series) * 1000.0) + 1.0;
        if (self::meanHours($series, $low) < $targetHours) {
            throw new RuntimeException(sprintf(
                '%.0f full-load hours cannot be reached with this series',
                $targetHours,
            ));
        }
        for ($i = 0; $i < self::ITERATIONS; ++$i) {
            $middle = ($low + $high) / 2;
            // More design flow means fewer full-load hours
            if (self::meanHours($series, $middle) > $targetHours) {
                $low = $middle;

                continue;
            }
            $high = $middle;
        }
        $designFlow = ($low + $high) / 2;

        $hours = [];
        foreach ($series as $year => $flows) {
            $hours[$year] = round(self::hours($flows, $designFlow), 1);
        }

        return new CalibrationResult(round($designFlow, 4), $hours, $skipped);
    }

    /**
     * @param array<string, float> $daily
     *
     * @return list<?float> one entry per calendar day, null = missing
     */
    private static function year(array $daily, int $year): array
    {
        $flows = [];
        $end = new DateTimeImmutable($year . '-12-31');
        for ($day = new DateTimeImmutable($year . '-01-01'); $day <= $end; $day = $day->modify('+1 day')) {
            $flows[] = $daily[$day->format('Y-m-d')] ?? null;
        }

        return $flows;
    }

    /**
     * @param array<int, list<float>> $series
     */
    private static function meanHours(array $series, float $designFlow): float
    {
        $sum = 0.0;
        foreach ($series as $flows) {
            $sum += self::hours($flows, $designFlow);
        }

        return $sum / count($series);
    }

    /**
     * @param list<float> $flows
     */
    private static function hours(array $flows, float $designFlow): float
    {
        $hours = 0.0;
        foreach ($flows as $flow) {
            $hours += min(1.0, $flow / $designFlow) * 24.0;
        }

        return $hours;
    }

    /**
     * @param array<int, list<float>> $series
     */
    private static function peak(array $series): float
    {
        $peak = 0.0;
        foreach ($series as $flows) {
            $peak = max($peak, ...$flows);
        }

        return $peak;
    }
}
