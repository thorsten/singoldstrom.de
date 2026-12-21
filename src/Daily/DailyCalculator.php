<?php

declare(strict_types=1);

namespace App\Daily;

/**
 * Daily figures from the quarter-hour estimates. A timestamp marks the end of its quarter hour.
 *
 * "Green" means the estimated PV output covers the estimated consumption of the city (and is above zero).
 * A missing quarter hour ends a green phase; ties keep the earlier phase.
 *
 * The model energy is what the day would have summed up to without the satellite correction: the kept model value of
 * every corrected quarter hour, the value itself of every other one. It is null for a day without correction and for
 * a day where a corrected quarter hour has no model value (corrected before the values were kept).
 */
final class DailyCalculator
{
    private const int QUARTER = 900;

    /**
     * @param list<array{timestamp: int, kw: float, consumptionKw: float, satellite: bool, modelKw?: ?float}> $quarters ordered by time
     */
    public static function calculate(array $quarters): DailyFigures
    {
        $energy = 0.0;
        $peakKw = 0.0;
        $peakAt = null;
        $corrected = false;
        $modelEnergy = 0.0;
        $modelComplete = true;
        $best = ['minutes' => 0, 'from' => null, 'to' => null];
        $runStart = null;
        $previous = null;

        foreach ($quarters as $quarter) {
            $timestamp = $quarter['timestamp'];
            $energy += $quarter['kw'] / 4;
            $corrected = $corrected || $quarter['satellite'];
            $modelKw = $quarter['satellite'] ? $quarter['modelKw'] ?? null : $quarter['kw'];
            $modelComplete = $modelComplete && null !== $modelKw;
            $modelEnergy += ($modelKw ?? 0.0) / 4;
            if ($quarter['kw'] > $peakKw) {
                $peakKw = $quarter['kw'];
                $peakAt = $timestamp;
            }

            $green = $quarter['kw'] > 0 && $quarter['kw'] >= $quarter['consumptionKw'];
            $contiguous = null !== $previous && ($timestamp - $previous) === self::QUARTER;
            $runStart = match (true) {
                !$green => null,
                null === $runStart || !$contiguous => $timestamp - self::QUARTER,
                default => $runStart,
            };
            if (null !== $runStart) {
                $minutes = intdiv($timestamp - $runStart, 60);
                if ($minutes > $best['minutes']) {
                    $best = ['minutes' => $minutes, 'from' => $runStart, 'to' => $timestamp];
                }
            }
            $previous = $timestamp;
        }

        return new DailyFigures(
            $energy,
            $peakKw,
            $peakAt,
            $best['minutes'],
            $best['from'],
            $best['to'],
            $corrected,
            $corrected && $modelComplete ? $modelEnergy : null,
        );
    }
}
