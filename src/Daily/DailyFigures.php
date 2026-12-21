<?php

declare(strict_types=1);

namespace App\Daily;

/**
 * Figures of one local day; times as unix timestamps.
 */
final readonly class DailyFigures
{
    public function __construct(
        public float $energyKwh,
        public float $peakKw,
        public ?int $peakAt,
        public int $greenMinutes,
        public ?int $greenFrom,
        public ?int $greenTo,
        public bool $corrected,
        /** Energy the weather model alone would have given; null without a correction or without its model values */
        public ?float $modelEnergyKwh = null,
    ) {}
}
