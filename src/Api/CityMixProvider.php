<?php

declare(strict_types=1);

namespace App\Api;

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
 * Installed generation capacity of the city by kind (MaStR). Solar and hydropower have a live value (hydropower:
 * estimate from river gauges); wind and combined heat and power are shown with their installed capacity. A kind with fewer units than the minimum group
 * size shows its count only, so the capacity never points at a single operator. The same holds when the plant map
 * (/api/plants) shows so many units of a kind as single points that the total minus those points would leave fewer
 * units than the minimum group. Fuels are counted, never weighted.
 *
 * @phpstan-type Fuel array{key: string, label: string, units: int}
 * @phpstan-type Group array{key: string, label: string, units: int, kw: ?float, share: ?float, fuels?: list<Fuel>}
 */
final readonly class CityMixProvider
{
    /** Order of the fuels in the answer */
    private const array FUELS = [
        [EnergyCarrier::NaturalGas, 'Erdgas'],
        [EnergyCarrier::Biomass,    'Biomasse'],
        [EnergyCarrier::OtherGas,   'andere Gase'],
        [EnergyCarrier::Other,      'Sonstige'],
    ];

    public function __construct(
        private PvUnitRepository $pvUnits,
        private HydroUnitRepository $hydroUnits,
        private GenerationUnitRepository $generationUnits,
        private GenerationEstimateRepository $estimates,
        private ImportRunRepository $importRuns,
        private PlantProvider $plants,
        private HydroProvider $hydro,
        private LocalTime $time,
        #[Autowire('%app.mastr.ticker_min_group%')]
        private int $minGroup,
    ) {}

    /**
     * @return array{totalKw: float, groups: list<Group>, solarNowKw: ?float, hydroNowKw: ?float, solarNowShareOfCapacity: ?float, minGroup: int, asOf: ?string}
     */
    public function mix(): array
    {
        $generation = $this->generationUnits->findOperating();
        $wind = array_values(array_filter(
            $generation,
            static fn(GenerationUnit $unit): bool => !$unit->carrier->thermal(),
        ));
        $thermal = array_values(array_filter($generation, static fn(
            GenerationUnit $unit,
        ): bool => $unit->carrier->thermal()));

        $shown = $this->shownOnMap();

        /** @var list<array{string, string, list<float>, int}> $kinds */
        $kinds = [
            [
                'solar',
                'Sonne',
                array_map(static fn(PvUnit $unit): float => $unit->grossKwp, $this->pvUnits->findOperating()),
                0,
            ],
            [
                'hydro',
                'Wasserkraft',
                array_map(static fn(HydroUnit $unit): float => $unit->netKw, $this->hydroUnits->findOperating()),
                0,
            ],
            ['wind', 'Wind', array_map(static fn(GenerationUnit $unit): float => $unit->netKw, $wind), $shown['wind']],
            [
                'thermal',
                'Blockheizkraftwerke',
                array_map(static fn(GenerationUnit $unit): float => $unit->netKw, $thermal),
                $shown['thermal'],
            ],
        ];

        $totalKw = 0.0;
        foreach ($kinds as [, , $capacities, $onMap]) {
            $totalKw += $this->counts($capacities, $onMap) ? array_sum($capacities) : 0.0;
        }

        $groups = [];
        foreach ($kinds as [$key, $label, $capacities, $onMap]) {
            if ([] === $capacities) {
                continue;
            }
            $kw = $this->counts($capacities, $onMap) ? array_sum($capacities) : null;
            $group = [
                'key' => $key,
                'label' => $label,
                'units' => count($capacities),
                'kw' => null === $kw ? null : round($kw, 1),
                'share' => null === $kw || $totalKw <= 0.0 ? null : round($kw / $totalKw, 3),
            ];
            $groups[] = 'thermal' === $key ? [...$group, 'fuels' => self::fuels($thermal)] : $group;
        }

        $solarKw = array_sum($kinds[0][2]);
        $solarNowKw = $this->estimates->findLatestUntil($this->time->now())?->estimatedKw;
        $run = $this->importRuns->findLatestSuccessful(ImportType::Mastr);

        return [
            'totalKw' => round($totalKw, 1),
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
     * The capacity of a group is published when the group is large enough and when the units that are not single
     * points on the plant map are either none or at least a minimum group. Otherwise the total minus the points
     * would be the capacity of one or two private units.
     *
     * @param list<float> $capacities
     */
    private function counts(array $capacities, int $onMap): bool
    {
        $hidden = count($capacities) - $onMap;

        return count($capacities) >= $this->minGroup && ($hidden <= 0 || $hidden >= $this->minGroup);
    }

    /**
     * Number of generation units the plant map shows as single points, per group of the mix.
     *
     * @return array{wind: int, thermal: int}
     */
    private function shownOnMap(): array
    {
        $shown = ['wind' => 0, 'thermal' => 0];
        foreach ($this->plants->points() as $plant) {
            match ($plant['kind']) {
                PlantKind::Wind => $shown['wind']++,
                PlantKind::Biomass, PlantKind::Thermal => $shown['thermal']++,
                default => null,
            };
        }

        return $shown;
    }

    /**
     * @param list<GenerationUnit> $units
     *
     * @return list<Fuel>
     */
    private static function fuels(array $units): array
    {
        $fuels = [];
        foreach (self::FUELS as [$carrier, $label]) {
            $count = count(array_filter($units, static fn(GenerationUnit $unit): bool => $unit->carrier === $carrier));
            if ($count > 0) {
                $fuels[] = ['key' => $carrier->value, 'label' => $label, 'units' => $count];
            }
        }

        return $fuels;
    }
}
