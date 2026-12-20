<?php

declare(strict_types=1);

namespace App\Grid;

use App\Api\LocalTime;
use App\Entity\GridForecast;
use App\Repository\GridForecastRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Germany's solar and load forecast for today's local day, as stored. The day curve scales each series to its own
 * day maximum; that happens in the browser.
 */
final readonly class ForecastProvider
{
    public function __construct(
        private GridForecastRepository $forecasts,
        private LocalTime $time,
        #[Autowire('%app.grid.forecast_max_age_hours%')]
        private int $maxAgeHours,
    ) {}

    /**
     * @return array{date: string, fetchedAt: ?string, points: list<array{time: string, solarMw: ?float, loadMw: ?float}>, source: string}
     */
    public function today(): array
    {
        $today = $this->time->today();
        $fetchedAt = $this->forecasts->findLatestFetchedAt();
        $current =
            null !== $fetchedAt
            && ($this->time->now()->getTimestamp() - $fetchedAt->getTimestamp()) <= ($this->maxAgeHours * 3600);
        $points = [];
        if ($current) {
            [$from, $to] = $this->time->dayRange($today);
            $points = array_map(
                fn(GridForecast $row): array => [
                    'time' => $this->time->format($row->timestamp),
                    'solarMw' => null === $row->solarMw ? null : round($row->solarMw, 1),
                    'loadMw' => null === $row->loadMw ? null : round($row->loadMw, 1),
                ],
                $this->forecasts->findBetweenOrdered($from, $to),
            );
        }

        return [
            'date' => $today->format('Y-m-d'),
            'fetchedAt' => $current && null !== $fetchedAt ? $this->time->format($fetchedAt) : null,
            'points' => $points,
            'source' => PowerMixProvider::ATTRIBUTION,
        ];
    }
}
