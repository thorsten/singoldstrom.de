<?php

declare(strict_types=1);

namespace App\Api;

use App\Enum\TrafficLight;
use App\Market\MarketProvider;
use App\Repository\GridSignalRepository;
use App\Repository\PvUnitRepository;

/**
 * The most important current values in one flat answer (GET /api/now), for Home Assistant, the widget and the kiosk.
 * Nothing is computed here: the values are those of the summary and of the grid signal of the current quarter hour.
 * Missing values are null.
 */
final readonly class NowProvider
{
    public const string ATTRIBUTION =
        'Singoldstrom (Schätzung aus Marktstammdatenregister und Open-Meteo). ' . MarketProvider::ATTRIBUTION;

    public function __construct(
        private SummaryProvider $summary,
        private PvUnitRepository $pvUnits,
        private GridSignalRepository $signals,
        private LocalTime $time,
    ) {}

    /**
     * @return array{timestamp: string, pvKw: ?float, todayKwh: ?float, todayForecastKwh: ?float, installedKwp: ?float, selfSufficiencyNow: ?float, selfSufficiencyToday: ?float, priceCtKwh: ?float, trafficLight: ?string, attribution: string}
     */
    public function now(): array
    {
        $now = $this->time->now();
        $live = $this->summary->live();
        $consumption = $this->summary->consumption();
        $estimated = null !== $live['timestamp'];
        $installedKwp = $this->pvUnits->sumOperatingKwp();

        $quarter = $now->setTime((int) $now->format('G'), intdiv((int) $now->format('i'), 15) * 15);
        $signal = $this->signals->findBetween($quarter, $quarter->modify('+15 minutes'))[0] ?? null;
        $light = null === $signal?->trafficLight ? null : TrafficLight::fromSignal($signal->trafficLight);

        return [
            'timestamp' => $live['timestamp'] ?? $this->time->format($now),
            'pvKw' => $estimated ? $live['currentKw'] : null,
            'todayKwh' => $estimated ? $live['todayKwhSoFar'] : null,
            'todayForecastKwh' => $estimated ? $live['todayKwhForecast'] : null,
            'installedKwp' => $installedKwp > 0.0 ? round($installedKwp, 1) : null,
            'selfSufficiencyNow' => $consumption['shareNow'],
            'selfSufficiencyToday' => $consumption['shareToday'],
            'priceCtKwh' => null === $signal?->priceEurMwh ? null : round($signal->priceEurMwh / 10, 1),
            'trafficLight' => $light?->value,
            'attribution' => self::ATTRIBUTION,
        ];
    }
}
