<?php

declare(strict_types=1);

namespace App\Api;

/**
 * Yearly additions and the running total of a capacity (kWp, kWh), without giving away a single unit.
 *
 * A year with one new unit would show that unit's capacity, and so would the step of the total from one year to the
 * next. So a value is given only where it stands for a group:
 *
 * - The total appears once at least minGroup units have come or gone since the last year in which it appeared (or
 *   none at all). Until then it is null.
 * - The capacity added in a year appears with at least minGroup new units (or none), and only when the totals of that
 *   year and of the year before appear too and fewer than one or at least minGroup units left in it. Otherwise the
 *   added value plus two totals would again give away a smaller group.
 *
 * This holds within one answer. Totals that change from import to import are not covered by it.
 */
final class GroupedYears
{
    /**
     * @param list<array{from: int, to: ?int, value: float}> $spans commissioning year, decommissioning year, capacity
     *
     * @return array<int, array{added: ?float, cumulative: ?float}> year => values, first..last, rounded to 0.1
     */
    public static function series(array $spans, int $first, int $last, int $minGroup): array
    {
        $isGroup = static fn(int $units): bool => 0 === $units || $units >= $minGroup;
        $years = [];
        // Units that came or went since the total last appeared; before the first year it is known to be 0
        $pending = count(array_filter($spans, static fn(array $span): bool => $span['from'] < $first));
        $previousShown = 0 === $pending;
        for ($year = $first; $year <= $last; ++$year) {
            $added = array_values(array_filter($spans, static fn(array $span): bool => $span['from'] === $year));
            $removed = count(array_filter($spans, static fn(array $span): bool => $span['to'] === $year));
            $pending += count($added) + $removed;
            $shown = $isGroup($pending);
            $addedShown = $isGroup(count($added)) && $isGroup($removed) && $shown && $previousShown;
            $years[$year] = [
                'added' => $addedShown || [] === $added ? round(array_sum(array_column($added, 'value')), 1) : null,
                'cumulative' => $shown ? round(self::cumulative($spans, $year), 1) : null,
            ];
            $previousShown = $shown;
            if ($shown) {
                $pending = 0;
            }
        }

        return $years;
    }

    /**
     * @param list<array{from: int, to: ?int, value: float}> $spans
     */
    private static function cumulative(array $spans, int $year): float
    {
        $sum = 0.0;
        foreach ($spans as $span) {
            if ($span['from'] > $year || null !== $span['to'] && $span['to'] <= $year) {
                continue;
            }
            $sum += $span['value'];
        }

        return $sum;
    }
}
