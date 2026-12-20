<?php

declare(strict_types=1);

namespace App\Hydro;

use App\Api\Co2Factor;
use App\Consumption\ConsumptionEstimator;
use App\Entity\HydroUnit;
use App\Repository\HydroUnitRepository;
use DateTimeImmutable;

/**
 * Hydropower of the city as installed capacity and expected annual yield (capacity × full load hours). There is no
 * current output: no source of river discharge may be fetched automatically. Only the sum over all operating units
 * is published. Tile, year review and scenario all calculate here.
 */
final readonly class HydroProvider
{
    private const int HOURS_PER_YEAR = 8760;

    public function __construct(
        private HydroUnitRepository $hydroUnits,
        private HydroConfig $config,
        private ConsumptionEstimator $consumption,
        private Co2Factor $co2,
    ) {}

    /**
     * @return array{units: int, capacityKw: float, annualMwh: float, consumptionShare: ?float, co2Tonnes: ?float, assumptions: array{fullLoadHours: int, source: string}}
     */
    public function hydro(): array
    {
        $units = $this->hydroUnits->findOperating();
        $annualMwh = $this->annualMwh($units);
        $consumption = $this->consumption->annualMwh();
        $tonnes = $this->co2->tonnes($annualMwh * 1000);

        return [
            ...$this->figures($units),
            'consumptionShare' => $consumption <= 0.0 ? null : round($annualMwh / $consumption, 4),
            'co2Tonnes' => null === $tonnes ? null : round($tonnes, 0),
            'assumptions' => $this->config->assumptions(),
        ];
    }

    /**
     * @param list<HydroUnit> $units
     *
     * @return array{units: int, capacityKw: float, annualMwh: float}
     */
    public function figures(array $units): array
    {
        return [
            'units' => count($units),
            'capacityKw' => round(self::capacityKw($units), 1),
            'annualMwh' => round($this->annualMwh($units), 0),
        ];
    }

    /**
     * The units that were in operation on that day (year review: 31 December), with today's assumption.
     *
     * @return array{units: int, capacityKw: float, annualMwh: float, fullLoadHours: int}|null null without units
     */
    public function onDay(DateTimeImmutable $day): ?array
    {
        $units = $this->hydroUnits->findOperatingOn($day);
        if ([] === $units) {
            return null;
        }

        return [...$this->figures($units), 'fullLoadHours' => $this->config->fullLoadHours];
    }

    /**
     * The annual yield of today's units spread evenly over the year (scenario: constant band), in kW.
     */
    public function meanKw(): float
    {
        return round(($this->annualMwh($this->hydroUnits->findOperating()) * 1000) / self::HOURS_PER_YEAR, 1);
    }

    /**
     * Avoided CO2 of an annual yield in tonnes; null without emission factor.
     */
    public function co2Tonnes(float $annualMwh): ?float
    {
        $tonnes = $this->co2->tonnes($annualMwh * 1000);

        return null === $tonnes ? null : round($tonnes, 1);
    }

    /**
     * @return array{fullLoadHours: int, source: string}
     */
    public function assumptions(): array
    {
        return $this->config->assumptions();
    }

    /**
     * @param list<HydroUnit> $units
     */
    private function annualMwh(array $units): float
    {
        return (self::capacityKw($units) * $this->config->fullLoadHours) / 1000;
    }

    /**
     * @param list<HydroUnit> $units
     */
    private static function capacityKw(array $units): float
    {
        $capacity = 0.0;
        foreach ($units as $unit) {
            $capacity += $unit->netKw;
        }

        return $capacity;
    }
}
