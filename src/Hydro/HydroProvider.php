<?php

declare(strict_types=1);

namespace App\Hydro;

use App\Api\LocalTime;
use App\Consumption\ConsumptionEstimator;
use App\Repository\HydroUnitRepository;
use DateTimeImmutable;

/**
 * Estimated hydropower of the city, now and for the local day so far. Only the sum over all assigned operating
 * units is published. A gauge in use without a current value makes the power null: a partial sum would be too small.
 *
 * @phpstan-type Unit array{kw: float, gauge: string}
 * @phpstan-import-type Latest from HydroGaugeReadings
 */
final readonly class HydroProvider
{
    public function __construct(
        private HydroUnitRepository $hydroUnits,
        private HydroConfig $config,
        private ConsumptionEstimator $consumption,
        private LocalTime $time,
        private HydroDayCurve $dayCurve,
        private HydroGaugeReadings $readings,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function hydro(): array
    {
        $units = $this->units();
        $gauges = $this->gaugesOf($units);
        $designFlows = $this->designFlows($gauges);
        $calibrated = [] !== $units && !in_array(null, $designFlows, true);
        $capacity = array_sum(array_column($units, 'kw'));

        $latest = $this->readings->latest($gauges);
        $asOf = $this->readings->asOf($latest);
        $now = $this->powerNow($units, $latest, $designFlows, $asOf);

        return [
            'calibrated' => $calibrated,
            'nowKw' => null === $now ? null : round($now, 1),
            'shareOfCapacity' => null === $now || $capacity <= 0.0 ? null : round($now / $capacity, 3),
            'consumptionShare' => null === $now || null === $asOf ? null : $this->consumptionShare($now, $asOf),
            'asOf' => null === $asOf ? null : $this->time->format($asOf),
            'capacityKw' => round($capacity, 1),
            'units' => count($units),
            'gauges' => $this->readings->describe($gauges, $latest),
            'day' => $this->dayCurve->day($units, $gauges, $designFlows),
            'assumptions' => $this->config->assumptions(),
        ];
    }

    public function nowKw(): ?float
    {
        $units = $this->units();
        $gauges = $this->gaugesOf($units);
        $latest = $this->readings->latest($gauges);
        $now = $this->powerNow($units, $latest, $this->designFlows($gauges), $this->readings->asOf($latest));

        return null === $now ? null : round($now, 1);
    }

    /**
     * Operating hydropower units of the MaStR that no gauge is assigned to (they do not count).
     */
    public function unassignedUnits(): int
    {
        return count($this->hydroUnits->findOperating()) - count($this->units());
    }

    /**
     * @return list<Unit> operating units with a gauge
     */
    private function units(): array
    {
        $units = [];
        foreach ($this->hydroUnits->findOperating() as $unit) {
            $gauge = $this->config->gaugeOf($unit->mastrNumber);
            if (null === $gauge) {
                continue;
            }
            $units[] = ['kw' => $unit->netKw, 'gauge' => $gauge];
        }

        return $units;
    }

    /**
     * @param list<Unit> $units
     *
     * @return list<string> the gauges in use
     */
    private function gaugesOf(array $units): array
    {
        return array_values(array_unique(array_column($units, 'gauge')));
    }

    /**
     * @param list<string> $gauges
     *
     * @return array<string, ?float>
     */
    private function designFlows(array $gauges): array
    {
        $flows = [];
        foreach ($gauges as $gauge) {
            $flows[$gauge] = $this->config->designFlow($gauge);
        }

        return $flows;
    }

    /**
     * @param list<Unit> $units
     * @param Latest $latest
     * @param array<string, ?float> $designFlows
     */
    private function powerNow(array $units, array $latest, array $designFlows, ?DateTimeImmutable $asOf): ?float
    {
        if (null === $asOf) {
            return null;
        }
        $age = $this->time->now()->getTimestamp() - $asOf->getTimestamp();
        if ($age > ($this->config->maxAgeMinutes * 60)) {
            return null;
        }
        $flows = [];
        foreach ($latest as $gauge => $row) {
            if (null === $row) {
                continue;
            }
            $flows[$gauge] = $row['flowM3s'];
        }

        return HydroModel::powerKw($units, $flows, $designFlows);
    }

    private function consumptionShare(float $nowKw, DateTimeImmutable $asOf): ?float
    {
        $consumption = $this->consumption->kw($asOf);

        return $consumption <= 0.0 ? null : round($nowKw / $consumption, 4);
    }
}
