<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\StorageUnit;
use App\Enum\PvLocation;
use App\Repository\PvUnitRepository;
use App\Repository\StorageUnitRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Response of GET /api/storage: battery storage beyond the plain total. Size and power of the operating storage units,
 * storage capacity per kWp of solar power, and per commissioning year how many storage units came with how many new
 * solar units.
 *
 * "Storage units per 100 new solar units" compares two counts of the same year. It is not the share of solar units
 * with storage: the register links only some storage units to their solar unit (linkedShare), so that share cannot be
 * counted. Balcony units are left out of the solar count, they rarely come with storage.
 *
 * Sums and medians only. The typical size is the median, because a single large storage unit would pull an average far
 * from what a household installs. It is given from minGroup units on, so the capacity of a single storage unit cannot
 * be read off. Units without a capacity in the register count as units but not into the median.
 */
final readonly class StorageProvider
{
    public function __construct(
        private StorageUnitRepository $storageUnits,
        private PvUnitRepository $pvUnits,
        private LocalTime $time,
        #[Autowire('%app.mastr.ticker_min_group%')]
        private int $minGroup,
    ) {}

    /**
     * @return array{units: int, capacityKwh: float, powerKw: float, medianKwh: ?float, kwhPerKwp: ?float, linkedShare: float, minGroup: int, currentYear: int, years: list<array{year: int, added: int, medianKwh: ?float, addedPvUnits: int, perHundredPvUnits: ?float}>}
     */
    public function storage(): array
    {
        $operating = $this->storageUnits->findOperating();
        $capacity = array_sum(array_map(static fn(StorageUnit $unit): float => $unit->usableKwh, $operating));
        $linked = count(array_filter(
            $operating,
            static fn(StorageUnit $unit): bool => null !== $unit->linkedPvUnitNumber,
        ));
        $kwp = 0.0;
        foreach ($this->pvUnits->findOperating() as $unit) {
            $kwp += $unit->grossKwp;
        }

        return [
            'units' => count($operating),
            'capacityKwh' => round($capacity, 1),
            'powerKw' => round(
                array_sum(array_map(static fn(StorageUnit $unit): float => $unit->powerKw, $operating)),
                1,
            ),
            'medianKwh' => $this->median($operating),
            'kwhPerKwp' => $kwp > 0.0 ? round($capacity / $kwp, 2) : null,
            'linkedShare' => [] === $operating ? 0.0 : round($linked / count($operating), 4),
            'minGroup' => $this->minGroup,
            'currentYear' => (int) $this->time->now()->format('Y'),
            'years' => $this->years(),
        ];
    }

    /**
     * From the first storage unit to the current year, without gaps.
     *
     * @return list<array{year: int, added: int, medianKwh: ?float, addedPvUnits: int, perHundredPvUnits: ?float}>
     */
    private function years(): array
    {
        /** @var array<int, list<StorageUnit>> $storage commissioning year => units */
        $storage = [];
        foreach ($this->storageUnits->findAll() as $unit) {
            $lifetime = UnitLifetime::of($unit->status, $unit->commissionedAt, $unit->decommissionedAt);
            if (null !== $lifetime) {
                $storage[(int) $lifetime->from->format('Y')][] = $unit;
            }
        }
        if ([] === $storage) {
            return [];
        }
        /** @var array<int, int> $pv commissioning year => solar units without balcony units */
        $pv = [];
        foreach ($this->pvUnits->findAll() as $unit) {
            $lifetime = PvLocation::Balcony === $unit->location
                ? null
                : UnitLifetime::of($unit->status, $unit->commissionedAt, $unit->decommissionedAt);
            if (null === $lifetime) {
                continue;
            }
            $year = (int) $lifetime->from->format('Y');
            $pv[$year] = ($pv[$year] ?? 0) + 1;
        }

        $years = [];
        $current = (int) $this->time->now()->format('Y');
        for ($year = min(array_keys($storage)); $year <= $current; ++$year) {
            $units = $storage[$year] ?? [];
            $addedPv = $pv[$year] ?? 0;
            $years[] = [
                'year' => $year,
                'added' => count($units),
                'medianKwh' => $this->median($units),
                'addedPvUnits' => $addedPv,
                'perHundredPvUnits' => $addedPv > 0 ? round((count($units) / $addedPv) * 100, 1) : null,
            ];
        }

        return $years;
    }

    /**
     * Median usable capacity of the units that state one; null below minGroup such units.
     *
     * @param list<StorageUnit> $units
     */
    private function median(array $units): ?float
    {
        $sizes = [];
        foreach ($units as $unit) {
            if ($unit->usableKwh <= 0.0) {
                continue;
            }
            $sizes[] = $unit->usableKwh;
        }

        $count = count($sizes);
        if ($count < $this->minGroup || 0 === $count) {
            return null;
        }
        sort($sizes);
        $middle = intdiv($count, 2);

        return round(1 === ($count % 2) ? $sizes[$middle] : ($sizes[$middle - 1] + $sizes[$middle]) / 2, 1);
    }
}
