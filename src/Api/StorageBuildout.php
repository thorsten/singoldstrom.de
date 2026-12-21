<?php

declare(strict_types=1);

namespace App\Api;

use App\Repository\StorageUnitRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Storage capacity per year for the yearly buildout. Values that would give away a single storage unit are null,
 * see GroupedYears.
 */
final readonly class StorageBuildout
{
    public function __construct(
        private StorageUnitRepository $storageUnits,
        #[Autowire('%app.mastr.ticker_min_group%')]
        private int $minGroup,
    ) {}

    /**
     * @return array<int, array{addedStorageKwh: ?float, cumulativeStorageKwh: ?float}> year => values, first..last
     */
    public function years(int $first, int $last): array
    {
        $spans = [];
        foreach ($this->storageUnits->findAll() as $unit) {
            $lifetime = UnitLifetime::of($unit->status, $unit->commissionedAt, $unit->decommissionedAt);
            if (null === $lifetime) {
                continue;
            }
            $spans[] = [
                'from' => (int) $lifetime->from->format('Y'),
                'to' => null === $lifetime->to ? null : (int) $lifetime->to->format('Y'),
                'value' => $unit->usableKwh,
            ];
        }

        $years = [];
        foreach (GroupedYears::series($spans, $first, $last, $this->minGroup) as $year => $row) {
            $years[$year] = ['addedStorageKwh' => $row['added'], 'cumulativeStorageKwh' => $row['cumulative']];
        }

        return $years;
    }
}
