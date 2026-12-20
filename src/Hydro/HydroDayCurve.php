<?php

declare(strict_types=1);

namespace App\Hydro;

use App\Api\LocalTime;
use App\Estimation\GenerationEstimator;
use App\Repository\RiverFlowRepository;
use DateTimeImmutable;

/**
 * The estimated hydropower of the local day so far, one point per quarter hour.
 *
 * @phpstan-import-type Unit from HydroProvider
 */
final readonly class HydroDayCurve
{
    public function __construct(
        private RiverFlowRepository $rows,
        private LocalTime $time,
    ) {}

    /**
     * Quarter hours of the local day so far. A point exists only where every gauge in use has a value.
     *
     * @param list<Unit> $units
     * @param list<string> $gauges
     * @param array<string, ?float> $designFlows
     *
     * @return array{date: string, points: list<array{time: string, kw: float}>, kwhSoFar: float}
     */
    public function day(array $units, array $gauges, array $designFlows): array
    {
        $today = $this->time->today();
        [$start] = $this->time->dayRange($today);
        $end = $this->time->now()->modify('+1 second');

        $series = [];
        foreach ($gauges as $gauge) {
            $series[$gauge] = $this->rows->between($gauge, $start, $end);
        }
        $points = [];
        foreach (array_keys($series[$gauges[0] ?? ''] ?? []) as $timestamp) {
            $flows = [];
            foreach ($gauges as $gauge) {
                $flow = $series[$gauge][$timestamp] ?? null;
                if (null === $flow) {
                    continue;
                }
                $flows[$gauge] = $flow;
            }
            $kw = HydroModel::powerKw($units, $flows, $designFlows);
            if (null === $kw) {
                continue;
            }
            $points[] = [
                'time' => $this->time->format(new DateTimeImmutable('@' . $timestamp)),
                'kw' => round($kw, 1),
            ];
        }

        return [
            'date' => $today->format('Y-m-d'),
            'points' => $points,
            'kwhSoFar' => GenerationEstimator::energyKwh(array_column($points, 'kw')),
        ];
    }
}
