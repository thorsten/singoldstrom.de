<?php

declare(strict_types=1);

namespace App\Api;

use App\Energy\CarrierClassifier;
use App\Entity\GenerationUnit;
use App\Entity\HydroUnit;
use App\Entity\PvUnit;
use App\Enum\EnergyCarrier;
use App\Enum\ImportType;
use App\Hydro\HydroProvider;
use App\Plants\PlantKind;
use App\Plants\PlantProvider;
use App\Repository\GenerationEstimateRepository;
use App\Repository\GenerationUnitRepository;
use App\Repository\HydroUnitRepository;
use App\Repository\ImportRunRepository;
use App\Repository\PvUnitRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Installed generation capacity of the city by kind (MaStR). Renewable or fossil is decided by the energy carrier, not
 * by the kind of plant (App\Energy\CarrierClassifier): combined heat and power that burns biomass, biogas or sewage gas
 * is its own renewable group, everything else that burns a fuel is the group „Kraft-Wärme-Kopplung (Erdgas)“, which
 * never counts as renewable. Solar and hydropower have a live value (hydropower: estimate from river gauges); wind and
 * both combined heat and power groups are shown with their installed capacity only. A kind with fewer units than the
 * minimum group size shows its count only, so the capacity never points at a single operator, unless every unit of it
 * is a point on the plant map (/api/plants) and therefore public with its capacity anyway. The same holds when the map
 * shows so many units of a kind as single points that the total minus those points would leave fewer units than the
 * minimum group. Fuels are counted, never weighted.
 *
 * @phpstan-type Fuel array{key: string, label: string, units: int}
 * @phpstan-type Group array{key: string, label: string, renewable: bool, units: int, kw: ?float, share: ?float, fuels?: list<Fuel>}
 */
final readonly class CityMixProvider
{
    public const string RENEWABLE_CHP = 'chp-renewable';
    public const string FOSSIL_CHP = 'chp-fossil';

    public function __construct(
        private PvUnitRepository $pvUnits,
        private HydroUnitRepository $hydroUnits,
        private GenerationUnitRepository $generationUnits,
        private GenerationEstimateRepository $estimates,
        private ImportRunRepository $importRuns,
        private PlantProvider $plants,
        private HydroProvider $hydro,
        private LocalTime $time,
        private CarrierClassifier $classifier,
        #[Autowire('%app.mastr.ticker_min_group%')]
        private int $minGroup,
    ) {}

    /**
     * @return array{totalKw: float, renewableKw: float, renewableShare: ?float, groups: list<Group>, solarNowKw: ?float, hydroNowKw: ?float, solarNowShareOfCapacity: ?float, minGroup: int, asOf: ?string}
     */
    public function mix(): array
    {
        $wind = [];
        $renewableChp = [];
        $fossilChp = [];
        foreach ($this->generationUnits->findOperating() as $unit) {
            if (!$this->classifier->renewable($unit->carrier)) {
                // Fossil and unknown carriers alike: unknown never counts as renewable
                $fossilChp[] = $unit;
            } elseif (EnergyCarrier::Wind === $unit->carrier) {
                $wind[] = $unit;
            } else {
                $renewableChp[] = $unit;
            }
        }
        $netKw = static fn(GenerationUnit $unit): float => $unit->netKw;
        $shown = $this->shownOnMap();

        /** @var list<array{string, string, bool, list<float>, int, ?list<GenerationUnit>}> $kinds */
        $kinds = [
            [
                'solar',
                'Sonne',
                true,
                array_map(static fn(PvUnit $unit): float => $unit->grossKwp, $this->pvUnits->findOperating()),
                0,
                null,
            ],
            [
                'hydro',
                'Wasserkraft',
                true,
                array_map(static fn(HydroUnit $unit): float => $unit->netKw, $this->hydroUnits->findOperating()),
                0,
                null,
            ],
            ['wind', 'Wind', true, array_map($netKw, $wind), $shown[PlantKind::Wind->value], null],
            [
                self::RENEWABLE_CHP,
                'Kraft-Wärme-Kopplung (Biomasse, Biogas, Klärgas)',
                true,
                array_map($netKw, $renewableChp),
                $shown[PlantKind::Biomass->value],
                $renewableChp,
            ],
            [
                self::FOSSIL_CHP,
                'Kraft-Wärme-Kopplung (Erdgas)',
                false,
                array_map($netKw, $fossilChp),
                $shown[PlantKind::Thermal->value],
                $fossilChp,
            ],
        ];

        $totalKw = 0.0;
        $renewableKw = 0.0;
        foreach ($kinds as [, , $renewable, $capacities, $onMap]) {
            $kw = $this->counts($capacities, $onMap) ? array_sum($capacities) : 0.0;
            $totalKw += $kw;
            $renewableKw += $renewable ? $kw : 0.0;
        }

        $groups = [];
        foreach ($kinds as [$key, $label, $renewable, $capacities, $onMap, $units]) {
            if ([] === $capacities) {
                continue;
            }
            $kw = $this->counts($capacities, $onMap) ? array_sum($capacities) : null;
            $group = [
                'key' => $key,
                'label' => $label,
                'renewable' => $renewable,
                'units' => count($capacities),
                'kw' => null === $kw ? null : round($kw, 1),
                'share' => null === $kw || $totalKw <= 0.0 ? null : round($kw / $totalKw, 3),
            ];
            $groups[] = null === $units ? $group : [...$group, 'fuels' => self::fuels($units)];
        }

        $solarKw = array_sum($kinds[0][3]);
        $solarNowKw = $this->estimates->findLatestUntil($this->time->now())?->estimatedKw;
        $run = $this->importRuns->findLatestSuccessful(ImportType::Mastr);

        return [
            'totalKw' => round($totalKw, 1),
            'renewableKw' => round($renewableKw, 1),
            'renewableShare' => $totalKw <= 0.0 ? null : round($renewableKw / $totalKw, 3),
            'groups' => $groups,
            'solarNowKw' => $solarNowKw,
            'hydroNowKw' => $this->hydro->nowKw(),
            'solarNowShareOfCapacity' =>
                null === $solarNowKw || $solarKw <= 0.0 ? null : round($solarNowKw / $solarKw, 3),
            'minGroup' => $this->minGroup,
            'asOf' => null === $run ? null : $this->time->format($run->finishedAt ?? $run->startedAt),
        ];
    }

    /**
     * The capacity of a group is published when every unit of it is a point on the plant map anyway, or when the
     * group is large enough and the units that are not single points are at least a minimum group. Otherwise the
     * total, or the total minus the points, would be the capacity of one or two private units.
     *
     * @param list<float> $capacities
     */
    private function counts(array $capacities, int $onMap): bool
    {
        $hidden = count($capacities) - $onMap;

        return $hidden <= 0 || count($capacities) >= $this->minGroup && $hidden >= $this->minGroup;
    }

    /**
     * Number of generation units the plant map shows as single points, per kind.
     *
     * @return array<string, int>
     */
    private function shownOnMap(): array
    {
        $shown = [PlantKind::Wind->value => 0, PlantKind::Biomass->value => 0, PlantKind::Thermal->value => 0];
        foreach ($this->plants->points() as $plant) {
            if (array_key_exists($plant['kind']->value, $shown)) {
                $shown[$plant['kind']->value]++;
            }
        }

        return $shown;
    }

    /**
     * Units per fuel, most frequent first.
     *
     * @param list<GenerationUnit> $units
     *
     * @return list<Fuel>
     */
    private static function fuels(array $units): array
    {
        $fuels = [];
        foreach ($units as $unit) {
            $label = $unit->fuelLabel();
            $fuels[$label] ??= ['key' => $unit->carrier->value, 'label' => $label, 'units' => 0];
            $fuels[$label]['units']++;
        }
        $fuels = array_values($fuels);
        usort($fuels, static fn(array $a, array $b): int => [$b['units'], $a['label']] <=> [$a['units'], $b['label']]);

        return $fuels;
    }
}
