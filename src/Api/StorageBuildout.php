<?php

declare(strict_types=1);

namespace App\Api;

use App\Repository\StorageUnitRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Storage capacity per year for the yearly buildout, without giving away a single storage unit.
 *
 * A year with one new storage unit would show that unit's capacity, and so would the step of the cumulative value from
 * one year to the next. So a value is given only where it stands for a group:
 *
 * - The cumulative value appears once at least minGroup units have come or gone since the last year in which it
 *   appeared (or none at all). Until then it is null.
 * - The capacity added in a year appears with at least minGroup new units (or none), and only when the cumulative
 *   values of that year and of the year before appear too and fewer than one or at least minGroup units left in it.
 *   Otherwise the added value plus two cumulative values would again give away a smaller group.
 *
 * This holds within one answer. Totals that change from import to import are not covered by it.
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
        /** @var list<array{from: int, to: ?int, kwh: float}> $spans */
        $spans = [];
        foreach ($this->storageUnits->findAll() as $unit) {
            $lifetime = UnitLifetime::of($unit->status, $unit->commissionedAt, $unit->decommissionedAt);
            if (null === $lifetime) {
                continue;
            }
            $spans[] = [
                'from' => (int) $lifetime->from->format('Y'),
                'to' => null === $lifetime->to ? null : (int) $lifetime->to->format('Y'),
                'kwh' => $unit->usableKwh,
            ];
        }

        $years = [];
        // Units that came or went since the cumulative value last appeared; before the first year it is known to be 0
        $pending = count(array_filter($spans, static fn(array $span): bool => $span['from'] < $first));
        $previousShown = 0 === $pending;
        for ($year = $first; $year <= $last; ++$year) {
            $added = array_values(array_filter($spans, static fn(array $span): bool => $span['from'] === $year));
            $removed = count(array_filter($spans, static fn(array $span): bool => $span['to'] === $year));
            $pending += count($added) + $removed;
            $shown = $this->isGroup($pending);
            $addedShown = $this->isGroup(count($added)) && $this->isGroup($removed) && $shown && $previousShown;
            $years[$year] = [
                'addedStorageKwh' => $addedShown || [] === $added
                    ? round(array_sum(array_column($added, 'kwh')), 1)
                    : null,
                'cumulativeStorageKwh' => $shown ? round(self::cumulative($spans, $year), 1) : null,
            ];
            $previousShown = $shown;
            if ($shown) {
                $pending = 0;
            }
        }

        return $years;
    }

    /** No unit at all, or enough units that none of them stands out */
    private function isGroup(int $units): bool
    {
        return 0 === $units || $units >= $this->minGroup;
    }

    /**
     * @param list<array{from: int, to: ?int, kwh: float}> $spans
     */
    private static function cumulative(array $spans, int $year): float
    {
        $sum = 0.0;
        foreach ($spans as $span) {
            if ($span['from'] <= $year && (null === $span['to'] || $span['to'] > $year)) {
                $sum += $span['kwh'];
            }
        }

        return $sum;
    }
}
