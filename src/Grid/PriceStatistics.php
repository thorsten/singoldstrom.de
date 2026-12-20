<?php

declare(strict_types=1);

namespace App\Grid;

/**
 * Figures around the price heatmap on /netz, computed from days of 96 quarter-hour slots in ct/kWh (null = no price).
 * Pure functions, no I/O.
 */
final class PriceStatistics
{
    public const int SLOTS_PER_HOUR = 4;

    /**
     * Mean of the values that exist, rounded to one decimal; null without any value.
     *
     * @param array<array-key, ?float> $values
     */
    public static function mean(array $values): ?float
    {
        $present = self::present($values);

        return [] === $present ? null : round(array_sum($present) / count($present), 1);
    }

    /**
     * 24 hourly means of one day. An hour without any quarter hour stays null.
     *
     * @param list<?float> $slots
     *
     * @return list<?float>
     */
    public static function hours(array $slots): array
    {
        return array_map(self::mean(...), array_chunk($slots, self::SLOTS_PER_HOUR));
    }

    /**
     * @param list<?float> $slots
     *
     * @return array{min: ?float, max: ?float}
     */
    public static function range(array $slots): array
    {
        $present = self::present($slots);

        return ['min' => [] === $present ? null : min($present), 'max' => [] === $present ? null : max($present)];
    }

    /**
     * The four figures above the heatmap. The cheapest and the most expensive hour are hourly means; of several equal
     * hours the latest wins, so the days must come newest first with the first match kept. Negative hours count every
     * quarter hour below zero as a quarter of an hour.
     *
     * @param array<string, list<?float>> $days date => 96 slots, newest first
     *
     * @return array{average: ?float, cheapestHour: ?array{date: string, hour: int, price: float}, dearestHour: ?array{date: string, hour: int, price: float}, negativeHours: float}
     */
    public static function summary(array $days): array
    {
        $all = [];
        $cheapest = null;
        $dearest = null;
        $negativeSlots = 0;
        foreach ($days as $date => $slots) {
            foreach ($slots as $price) {
                if (null === $price) {
                    continue;
                }
                $all[] = $price;
                if ($price < 0.0) {
                    ++$negativeSlots;
                }
            }
            foreach (self::hours($slots) as $hour => $price) {
                if (null === $price) {
                    continue;
                }
                if (null === $cheapest || $price < $cheapest['price']) {
                    $cheapest = ['date' => $date, 'hour' => $hour, 'price' => $price];
                }
                if (null === $dearest || $price > $dearest['price']) {
                    $dearest = ['date' => $date, 'hour' => $hour, 'price' => $price];
                }
            }
        }

        return [
            'average' => self::mean($all),
            'cheapestHour' => $cheapest,
            'dearestHour' => $dearest,
            'negativeHours' => (float) ($negativeSlots / self::SLOTS_PER_HOUR),
        ];
    }

    /**
     * The "typical day": mean price of every quarter hour across the days.
     *
     * @param array<string, list<?float>> $days date => 96 slots
     *
     * @return list<?float>
     */
    public static function typicalDay(array $days): array
    {
        $typical = [];
        for ($slot = 0; $slot < PriceHistoryProvider::SLOTS_PER_DAY; ++$slot) {
            $typical[] = self::mean(array_column($days, $slot));
        }

        return $typical;
    }

    /**
     * Indexes of the values above the given share of the largest value, for the "sun" marks: quarter hours (or hours)
     * in which the estimated PV output was above e.g. 50 % of the maximum of that day. A day without output has none.
     *
     * @param list<?float> $power estimated PV output per quarter hour or hour
     * @param ?float $peak the maximum to compare with; null = the largest value of the list
     *
     * @return list<int>
     */
    public static function above(array $power, float $share, ?float $peak = null): array
    {
        $present = self::present($power);
        $peak ??= [] === $present ? 0.0 : max($present);
        if ($peak <= 0.0) {
            return [];
        }

        $marked = [];
        foreach ($power as $index => $value) {
            if (null !== $value && $value > ($share * $peak)) {
                $marked[] = $index;
            }
        }

        return $marked;
    }

    /**
     * Largest value of a list, null without any.
     *
     * @param list<?float> $values
     */
    public static function peak(array $values): ?float
    {
        $present = self::present($values);

        return [] === $present ? null : max($present);
    }

    /**
     * @param array<array-key, ?float> $values
     *
     * @return list<float>
     */
    private static function present(array $values): array
    {
        return array_values(array_filter($values, static fn(?float $value): bool => null !== $value));
    }
}
