<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\ComparisonCapacity;
use App\Mastr\ComparisonAreas;
use App\Repository\ComparisonCapacityRepository;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Installed PV capacity per inhabitant for the city, its neighbours and the district. Capacity comes from the MaStR
 * import, population from the config.
 */
final readonly class ComparisonProvider
{
    public function __construct(
        private ComparisonCapacityRepository $capacities,
        private ComparisonAreas $areas,
        private LocalTime $localTime,
        #[Autowire('%app.comparison.population_date%')]
        private string $populationDate,
        #[Autowire('%app.comparison.population_source%')]
        private string $populationSource,
    ) {}

    /**
     * @return array{
     *     areas: list<array{name: string, own: bool, district: bool, kwp: float, units: int, population: int, kwpPerCapita: float}>,
     *     populationDate: string,
     *     populationSource: string,
     *     importedAt: ?string,
     * }
     */
    public function comparison(): array
    {
        $rows = [];
        foreach ($this->capacities->findAll() as $row) {
            $rows[$row->areaKey] = $row;
        }

        $areas = [];
        $importedAt = null;
        foreach ($this->areas->all() as $area) {
            $row = $rows[$area['key']] ?? null;
            // Without a sum or without inhabitants there is nothing to compare
            if (!$row instanceof ComparisonCapacity || $area['population'] <= 0) {
                continue;
            }
            $areas[] = [
                'name' => $area['name'],
                'own' => $area['own'],
                'district' => $area['district'],
                'kwp' => round($row->kwp, 1),
                'units' => $row->units,
                'population' => $area['population'],
                'kwpPerCapita' => round($row->kwp / $area['population'], 2),
            ];
            $importedAt = self::later($importedAt, $row->importedAt);
        }

        return [
            'areas' => $areas,
            'populationDate' => $this->populationDate,
            'populationSource' => $this->populationSource,
            'importedAt' => null === $importedAt ? null : $this->localTime->format($importedAt),
        ];
    }

    private static function later(?DateTimeImmutable $a, DateTimeImmutable $b): DateTimeImmutable
    {
        return null === $a || $b > $a ? $b : $a;
    }
}
