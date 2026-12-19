<?php

declare(strict_types=1);

namespace App\Daily;

use App\Entity\DailyGeneration;

/**
 * Aggregations over daily_generation rows (ordered by day): best day per month and year, milestones, year sums.
 * Strictly greater wins, so the earliest day keeps a tie.
 */
final class DailyAggregates
{
    /**
     * Best day per month of the given and the previous year.
     *
     * @param list<DailyGeneration> $days
     *
     * @return list<array{month: string, bestDay: string, energyKwh: float}>
     */
    public static function months(array $days, int $year): array
    {
        $months = [];
        foreach ($days as $day) {
            if ((int) $day->day->format('Y') < ($year - 1)) {
                continue;
            }
            $key = $day->day->format('Y-m');
            $current = $months[$key] ?? null;
            if (null !== $current && $day->energyKwh <= $current['energyKwh']) {
                continue;
            }
            $months[$key] = ['month' => $key, 'bestDay' => self::date($day), 'energyKwh' => $day->energyKwh];
        }

        return array_values($months);
    }

    /**
     * @param list<DailyGeneration> $days
     *
     * @return list<array{year: int, energyKwh: float, bestDay: string}>
     */
    public static function years(array $days): array
    {
        $years = [];
        $bestKwh = [];
        foreach ($days as $day) {
            $year = (int) $day->day->format('Y');
            $years[$year] ??= ['year' => $year, 'energyKwh' => 0.0, 'bestDay' => self::date($day)];
            $years[$year]['energyKwh'] += $day->energyKwh;
            if ($day->energyKwh <= ($bestKwh[$year] ?? -1.0)) {
                continue;
            }
            $bestKwh[$year] = $day->energyKwh;
            $years[$year]['bestDay'] = self::date($day);
        }

        return array_values($years);
    }

    /**
     * @param list<DailyGeneration> $days
     */
    public static function firstAbove(array $days, float $kwh): ?string
    {
        foreach ($days as $day) {
            if ($day->energyKwh >= $kwh) {
                return self::date($day);
            }
        }

        return null;
    }

    /**
     * @param list<DailyGeneration> $days
     */
    public static function yearKwh(array $days, int $year): float
    {
        $sum = 0.0;
        foreach ($days as $day) {
            if ((int) $day->day->format('Y') === $year) {
                $sum += $day->energyKwh;
            }
        }

        return $sum;
    }

    private static function date(DailyGeneration $day): string
    {
        return $day->day->format('Y-m-d');
    }
}
