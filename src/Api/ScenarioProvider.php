<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\PvUnit;
use App\Entity\StorageUnit;
use App\Repository\PvUnitRepository;
use App\Repository\StorageUnitRepository;
use App\Scenario\ReferenceYear;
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
        #[Autowire('%app.scenario.round_trip_efficiency%')]
        private float $roundTripEfficiency,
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
            ],
            'assumptions' => [
                'roundTripEfficiency' => $this->roundTripEfficiency,
                'strategy' => 'greedy',
                'gridCharging' => false,
            ],
        ];
    }
}
