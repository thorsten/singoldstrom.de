<?php

declare(strict_types=1);

namespace App\Plants;

use App\Energy\CarrierClassifier;
use App\Entity\GenerationUnit;
use App\Entity\HydroUnit;
use App\Entity\PvUnit;
use App\Entity\StorageUnit;
use App\Enum\EnergyCarrier;
use App\Enum\PvLocation;
use App\Enum\UnitStatus;
use App\Repository\GenerationUnitRepository;
use App\Repository\HydroUnitRepository;
use App\Repository\PvUnitRepository;
use App\Repository\StorageUnitRepository;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Plants for the map as GeoJSON. PlantVisibility decides per unit; only the fields allowed for a point leave the
 * backend, everything else in operation only adds to the city-wide aggregate. Combined heat and power (renewable:
 * „biomass“, everything else: „thermal“, decided by the energy carrier) and wind are points only for organisations; the
 * rest of them is one aggregate, without capacity below the minimum group size.
 *
 * @phpstan-type Plant array{
 *     id: string,
 *     kind: PlantKind,
 *     latitude: float,
 *     longitude: float,
 *     kw: float,
 *     kwh: ?float,
 *     commissioned: ?string,
 *     name: ?string,
 *     municipal: bool,
 *     fuel: ?string,
 *     renewable: ?bool
 * }
 * @phpstan-type Aggregate array{pv: array{units: int, kw: float}, storage: array{units: int, kw: float, kwh: float}, hydro: array{units: int, kw: float}, generation: array{units: int, kw: ?float}}
 */
final readonly class PlantProvider
{
    public function __construct(
        private PvUnitRepository $pvUnits,
        private StorageUnitRepository $storageUnits,
        private HydroUnitRepository $hydroUnits,
        private PlantVisibility $visibility,
        private GenerationUnitRepository $generationUnits,
        private CarrierClassifier $classifier,
        #[Autowire('%app.mastr.ticker_min_group%')]
        private int $minGroup,
    ) {}

    /**
     * @return array{type: string, features: list<array{type: string, id: string, geometry: array{type: string, coordinates: array{float, float}}, properties: array{kind: string, kw: float, kwh: ?float, commissioned: ?string, name: ?string, municipal: bool, fuel: ?string, renewable: ?bool}}>, aggregate: Aggregate}
     */
    public function featureCollection(): array
    {
        [$points, $aggregate] = $this->collect();

        return [
            'type' => 'FeatureCollection',
            'features' => array_map(fn(array $plant): array => [
                'type' => 'Feature',
                'id' => $plant['id'],
                'geometry' => ['type' => 'Point', 'coordinates' => [$plant['longitude'], $plant['latitude']]],
                'properties' => [
                    'kind' => $plant['kind']->value,
                    'kw' => $plant['kw'],
                    'kwh' => $plant['kwh'],
                    'commissioned' => $plant['commissioned'],
                    'name' => $plant['name'],
                    'municipal' => $plant['municipal'],
                    'fuel' => $plant['fuel'],
                    'renewable' => $plant['renewable'],
                ],
            ], $points),
            'aggregate' => $aggregate,
        ];
    }

    /**
     * Units shown as their own point, largest first (also for app:plants:list).
     *
     * @return list<Plant>
     */
    public function points(): array
    {
        return $this->collect()[0];
    }

    /**
     * @return array{list<Plant>, Aggregate}
     */
    private function collect(): array
    {
        $points = [];
        $totals = [
            'pv' => [0, 0.0, 0.0],
            'storage' => [0, 0.0, 0.0],
            'hydro' => [0, 0.0, 0.0],
            'generation' => [0, 0.0, 0.0],
        ];
        foreach ($this->units() as [$unit, $kind, $kw, $kwh, $municipal]) {
            $decision = $this->decide($unit, $kind);
            if ($decision->point) {
                $points[] = $this->plant($unit, $kind, $kw, $kwh, $municipal, $decision->showName);
                continue;
            }
            if (!$decision->aggregated) {
                continue;
            }
            $group = match ($kind) {
                PlantKind::PvRoof, PlantKind::PvGround => 'pv',
                PlantKind::Storage => 'storage',
                PlantKind::Hydro => 'hydro',
                PlantKind::Biomass, PlantKind::Thermal, PlantKind::Wind => 'generation',
            };
            $totals[$group] = [$totals[$group][0] + 1, $totals[$group][1] + $kw, $totals[$group][2] + ($kwh ?? 0.0)];
        }
        usort($points, static fn(array $a, array $b): int => [$b['kw'], $a['id']] <=> [$a['kw'], $b['id']]);

        return [
            $points,
            [
                'pv' => ['units' => $totals['pv'][0], 'kw' => round($totals['pv'][1], 1)],
                'storage' => [
                    'units' => $totals['storage'][0],
                    'kw' => round($totals['storage'][1], 1),
                    'kwh' => round($totals['storage'][2], 1),
                ],
                'hydro' => ['units' => $totals['hydro'][0], 'kw' => round($totals['hydro'][1], 1)],
                'generation' => [
                    'units' => $totals['generation'][0],
                    'kw' => $totals['generation'][0] < $this->minGroup ? null : round($totals['generation'][1], 1),
                ],
            ],
        ];
    }

    /**
     * @return list<array{PvUnit|StorageUnit|HydroUnit|GenerationUnit, PlantKind, float, ?float, bool}>
     */
    private function units(): array
    {
        return [
            ...array_map(static fn(PvUnit $unit): array => [
                $unit,
                PvLocation::Ground === $unit->location ? PlantKind::PvGround : PlantKind::PvRoof,
                $unit->grossKwp,
                null,
                $unit->municipal,
            ], $this->pvUnits->findAll()),
            ...array_map(static fn(StorageUnit $unit): array => [
                $unit,
                PlantKind::Storage,
                $unit->powerKw,
                $unit->usableKwh,
                false,
            ], $this->storageUnits->findAll()),
            ...array_map(static fn(HydroUnit $unit): array => [
                $unit,
                PlantKind::Hydro,
                $unit->grossKw,
                null,
                false,
            ], $this->hydroUnits->findAll()),
            ...array_map(fn(GenerationUnit $unit): array => [
                $unit,
                PlantKind::ofCarrier($unit->carrier, $this->classifier->renewable($unit->carrier)),
                $unit->grossKw,
                null,
                $unit->municipal,
            ], $this->generationUnits->findAll()),
        ];
    }

    /**
     * @return Plant
     */
    private function plant(
        PvUnit|StorageUnit|HydroUnit|GenerationUnit $unit,
        PlantKind $kind,
        float $kw,
        ?float $kwh,
        bool $municipal,
        bool $showName,
    ): array {
        return [
            'id' => $unit->mastrNumber,
            'kind' => $kind,
            'latitude' => round($unit->latitude ?? 0.0, 5),
            'longitude' => round($unit->longitude ?? 0.0, 5),
            'kw' => round($kw, 1),
            'kwh' => null === $kwh ? null : round($kwh, 1),
            'commissioned' => self::month($unit->commissionedAt),
            'name' => $showName ? $unit->operatorName : null,
            'municipal' => $municipal,
            // Energy carrier of a combined heat and power unit; storage is neither renewable nor fossil
            'fuel' => $unit instanceof GenerationUnit ? $unit->fuelLabel() : null,
            'renewable' => match (true) {
                $unit instanceof GenerationUnit => $this->classifier->renewable($unit->carrier),
                $unit instanceof StorageUnit => null,
                $unit instanceof HydroUnit => $this->classifier->renewable(EnergyCarrier::Hydro),
                $unit instanceof PvUnit => $this->classifier->renewable(EnergyCarrier::Solar),
            },
        ];
    }

    private function decide(PvUnit|StorageUnit|HydroUnit|GenerationUnit $unit, PlantKind $kind): PlantDecision
    {
        return $this->visibility->decide(
            $kind,
            $unit->operatorOrganisation,
            UnitStatus::Operating === $unit->status,
            $unit->latitude,
            $unit->longitude,
            $unit->operatorName,
        );
    }

    private static function month(?DateTimeImmutable $date): ?string
    {
        return $date?->format('Y-m');
    }
}
