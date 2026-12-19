<?php

declare(strict_types=1);

namespace App\Market;

/**
 * Estimated market value of the town's solar power: energy per quarter hour × day-ahead price. Pure logic, no I/O.
 */
final readonly class MarketDayCalculator
{
    private const float HOURS_PER_QUARTER = 0.25;

    /**
     * @param array<int, float> $kw estimated output per quarter hour, keyed by unix timestamp
     * @param array<int, float|null> $prices day-ahead price in €/MWh per quarter hour, keyed by unix timestamp
     */
    public static function calculate(array $kw, array $prices): MarketDayFigures
    {
        $energy = 0.0;
        $pricedEnergy = 0.0;
        $value = 0.0;
        $negativeEnergy = 0.0;
        foreach ($kw as $timestamp => $power) {
            $kwh = $power * self::HOURS_PER_QUARTER;
            $energy += $kwh;
            $price = $prices[$timestamp] ?? null;
            if (null === $price) {
                continue;
            }
            $pricedEnergy += $kwh;
            $value += ($kwh * $price) / 1000;
            if ($price < 0) {
                $negativeEnergy += $kwh;
            }
        }

        $priced = array_filter($prices, static fn(?float $price): bool => null !== $price);
        $negative = array_filter($priced, static fn(float $price): bool => $price < 0);

        return new MarketDayFigures(
            energyKwh: $energy,
            valueEur: $value,
            negativeQuarterHours: count($negative),
            negativeEnergyKwh: $negativeEnergy,
            pricedShare: $energy > 0 ? $pricedEnergy / $energy : 1.0,
            pricedQuarterHours: count($priced),
        );
    }
}
