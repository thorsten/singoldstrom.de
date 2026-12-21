<?php

declare(strict_types=1);

namespace App\Review;

use App\Api\LocalTime;
use App\Market\MarketProvider;
use App\Repository\MarketDayRepository;
use DateTimeImmutable;

/**
 * Market value of the stored days (market_day) of one month for the monthly report; null without any.
 */
final readonly class MonthMarket
{
    public function __construct(
        private MarketDayRepository $marketDays,
        private LocalTime $time,
    ) {}

    /**
     * @param string $month Y-m
     * @param DateTimeImmutable $lastDay last finished local day; later days are left out
     *
     * @return array{days: int, valueEur: float, energyKwh: float, negativeHours: float, negativeEnergyKwh: float, attribution: string}|null
     */
    public function month(string $month, DateTimeImmutable $lastDay): ?array
    {
        $from = new DateTimeImmutable($month . '-01', $this->time->zone);
        $until = $lastDay->format('Y-m-d');
        $days = 0;
        $value = 0.0;
        $energy = 0.0;
        $quarterHours = 0;
        $negativeEnergy = 0.0;
        foreach ($this->marketDays->findFrom($from) as $day) {
            if ($day->date->format('Y-m') !== $month) {
                break;
            }
            if ($day->date->format('Y-m-d') > $until) {
                continue;
            }
            ++$days;
            $value += $day->valueEur;
            $energy += $day->energyKwh;
            $quarterHours += $day->negativeQuarterHours;
            $negativeEnergy += $day->negativeEnergyKwh;
        }
        if (0 === $days) {
            return null;
        }

        return [
            'days' => $days,
            'valueEur' => round($value, 2),
            'energyKwh' => round($energy, 1),
            'negativeHours' => $quarterHours / 4.0,
            'negativeEnergyKwh' => round($negativeEnergy, 1),
            'attribution' => MarketProvider::ATTRIBUTION,
        ];
    }
}
