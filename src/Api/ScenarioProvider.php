<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\PvUnit;
use App\Entity\StorageUnit;
use App\Hydro\HydroProvider;
use App\Repository\PvUnitRepository;
use App\Repository\StorageUnitRepository;
use App\Scenario\ReferenceYear;
use App\Scenario\WindPowerCurve;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Input of the scenario sliders: reference year series, today's fleet and the assumptions of the simulation
 * (which runs in the browser).
 */
final readonly class ScenarioProvider
{
    public function __construct(
        private ReferenceYear $reference,
        private PvUnitRepository $pvUnits,
        private StorageUnitRepository $storageUnits,
        private WindPowerCurve $wind,
        #[Autowire('%app.scenario.round_trip_efficiency%')]
        private float $roundTripEfficiency,
        private HydroProvider $hydro,
    ) {}

    /**
     * @return array<string, mixed>|null null without a usable reference year
     */
    public function scenario(): ?array
    {
        $reference = $this->reference->load();
        if (null === $reference) {
            return null;
        }

        $pv = $this->pvUnits->findOperating();
        $storage = $this->storageUnits->findOperating();
        $hydroKw = $this->hydro->meanKw();

        return [
            ...$reference,
            'current' => [
                'pvKwp' => round(array_sum(array_map(static fn(PvUnit $unit): float => $unit->grossKwp, $pv)), 1),
                'pvUnits' => count($pv),
                'storageKwh' => round(
                    array_sum(array_map(static fn(StorageUnit $unit): float => $unit->usableKwh, $storage)),
                    1,
                ),
                'storageUnits' => count($storage),
                // Hydropower has no hourly series: its expected annual yield as a constant band
                'hydroKw' => $hydroKw,
            ],
            'assumptions' => [
                'roundTripEfficiency' => $this->roundTripEfficiency,
                'strategy' => 'greedy',
                'gridCharging' => false,
                // The imagined wind turbine; null when the reference year has no wind series
                'wind' => null === $reference['windPerKw'] ? null : $this->wind->assumptions(),
                'hydro' => $hydroKw <= 0.0 ? null : [...$this->hydro->assumptions(), 'constant' => true],
            ],
        ];
    }
}
