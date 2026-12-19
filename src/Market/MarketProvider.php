<?php

declare(strict_types=1);

namespace App\Market;

use App\Api\LocalTime;
use App\Entity\MarketDay;
use App\Repository\MarketDayRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Response of GET /api/market: today so far, every day of the current month and the last 12 months.
 */
final readonly class MarketProvider
{
    public const string ATTRIBUTION = 'Börsenstrompreise: Bundesnetzagentur | SMARD.de (CC BY 4.0) via Energy-Charts';

    public function __construct(
        private MarketDayRepository $days,
        private LocalTime $time,
        #[Autowire('%app.market.min_priced_share%')]
        private float $minPricedShare,
    ) {}

    /**
     * @return array{today: ?array<string, mixed>, days: list<array<string, mixed>>, months: list<array<string, mixed>>, updatedAt: ?string, attribution: string}
     */
    public function market(): array
    {
        $today = $this->time->today();
        $monthStart = $today->modify('first day of this month');
        $todayKey = $today->format('Y-m-d');

        $todayEntry = null;
        $days = [];
        /** @var array<string, array{month: string, energyKwh: float, valueEur: float, negativeQuarterHours: int, negativeEnergyKwh: float, days: int}> $months */
        $months = [];
        foreach ($this->days->findFrom($monthStart->modify('-11 months')) as $day) {
            $key = $day->date->format('Y-m-d');
            $entry = $this->day($day, $key < $todayKey);
            if ($key === $todayKey) {
                $todayEntry = $entry;
            }
            if ($key >= $monthStart->format('Y-m-d')) {
                $days[] = $entry;
            }

            $month = $day->date->format('Y-m');
            $months[$month] ??= [
                'month' => $month,
                'energyKwh' => 0.0,
                'valueEur' => 0.0,
                'negativeQuarterHours' => 0,
                'negativeEnergyKwh' => 0.0,
                'days' => 0,
            ];
            $months[$month]['energyKwh'] += $day->energyKwh;
            $months[$month]['valueEur'] += $day->valueEur;
            $months[$month]['negativeQuarterHours'] += $day->negativeQuarterHours;
            $months[$month]['negativeEnergyKwh'] += $day->negativeEnergyKwh;
            ++$months[$month]['days'];
        }

        $latest = $this->days->findLatestComputedAt();

        return [
            'today' => $todayEntry,
            'days' => $days,
            'months' => array_values(array_map(static fn(array $month): array => [
                'month' => $month['month'],
                'energyKwh' => round($month['energyKwh'], 1),
                'valueEur' => round($month['valueEur'], 2),
                'negativeHours' => $month['negativeQuarterHours'] / 4.0,
                'negativeEnergyKwh' => round($month['negativeEnergyKwh'], 1),
                'days' => $month['days'],
            ], $months)),
            'updatedAt' => null === $latest ? null : $this->time->format($latest),
            'attribution' => self::ATTRIBUTION,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function day(MarketDay $day, bool $past): array
    {
        return [
            'date' => $day->date->format('Y-m-d'),
            'complete' => $past && $day->pricedShare >= $this->minPricedShare,
            'energyKwh' => round($day->energyKwh, 1),
            'valueEur' => round($day->valueEur, 2),
            'negativeHours' => $day->negativeQuarterHours / 4.0,
            'negativeEnergyKwh' => round($day->negativeEnergyKwh, 1),
            'pricedShare' => round($day->pricedShare, 3),
        ];
    }
}
