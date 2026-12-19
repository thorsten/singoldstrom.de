<?php

declare(strict_types=1);

namespace App\Market;

/**
 * Market figures of one local day, see MarketDayCalculator.
 */
final readonly class MarketDayFigures
{
    public function __construct(
        public float $energyKwh,
        public float $valueEur,
        public int $negativeQuarterHours,
        public float $negativeEnergyKwh,
        /** Share of the energy that has a price (0–1); 1.0 without any energy */
        public float $pricedShare,
        public int $pricedQuarterHours,
    ) {}
}
