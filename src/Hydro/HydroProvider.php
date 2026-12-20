<?php

declare(strict_types=1);

namespace App\Hydro;

use App\Consumption\ConsumptionEstimator;
use App\Repository\HydroUnitRepository;

/**
 * Hydropower of the city as installed capacity and expected annual yield (capacity × full load hours). There is no
 * current output: no source of river discharge may be fetched automatically. Only the sum over all operating units
 * is published.
 */
final readonly class HydroProvider
{
    public function __construct(
        private HydroUnitRepository $hydroUnits,
        private HydroConfig $config,
        private ConsumptionEstimator $consumption,
    ) {}

    /**
     * @return array{units: int, capacityKw: float, annualMwh: float, consumptionShare: ?float, assumptions: array{fullLoadHours: int, source: string}}
     */
    public function hydro(): array
    {
        $units = $this->hydroUnits->findOperating();
        $capacity = 0.0;
        foreach ($units as $unit) {
            $capacity += $unit->netKw;
        }
        $annualMwh = ($capacity * $this->config->fullLoadHours) / 1000;
        $consumption = $this->consumption->annualMwh();

        return [
            'units' => count($units),
            'capacityKw' => round($capacity, 1),
            'annualMwh' => round($annualMwh, 0),
            'consumptionShare' => $consumption <= 0.0 ? null : round($annualMwh / $consumption, 4),
            'assumptions' => $this->config->assumptions(),
        ];
    }
}
