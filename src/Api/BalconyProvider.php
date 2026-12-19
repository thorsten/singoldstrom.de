<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\PvUnit;
use App\Enum\PvLocation;
use App\Enum\UnitStatus;
use App\Repository\PvUnitRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Balcony units (plug-in solar) as their own figure. Capacity per year only from minGroup units on, and the total only
 * when no single device can be derived from it, so the capacity of single devices cannot be read off.
 */
final readonly class BalconyProvider
{
    public function __construct(
        private PvUnitRepository $pvUnits,
        private LocalTime $time,
        #[Autowire('%app.mastr.ticker_min_group%')]
        private int $minGroup,
    ) {}

    /**
     * @return array{units: int, kwp: ?float, shareOfUnits: float, addedThisYear: int, minGroup: int, byYear: list<array{year: int, added: int, addedKwp: ?float}>}
     */
    public function balcony(): array
    {
        $all = $this->pvUnits->findAll();
        $operating = array_values(array_filter(
            $all,
            static fn(PvUnit $unit): bool => UnitStatus::Operating === $unit->status,
        ));
        $balcony = array_values(array_filter($operating, self::isBalcony(...)));
        $years = self::years($all);
        $current = (int) $this->time->now()->format('Y');

        $byYear = [];
        if ([] !== $years) {
            for ($year = min(array_keys($years)); $year <= $current; ++$year) {
                $byYear[] = ['year' => $year, ...$this->row($years[$year] ?? null)];
            }
        }

        return [
            'units' => count($balcony),
            'kwp' => $this->totalHidden($balcony, $years)
                ? null
                : round(array_sum(array_map(static fn(PvUnit $unit): float => $unit->grossKwp, $balcony)), 1),
            'shareOfUnits' => [] === $operating ? 0.0 : round(count($balcony) / count($operating), 4),
            'addedThisYear' => $this->row($years[$current] ?? null)['added'],
            'minGroup' => $this->minGroup,
            'byYear' => $byYear,
        ];
    }

    /**
     * @return array{added: int, addedKwp: ?float}
     */
    public function addedInYear(int $year): array
    {
        return $this->row(self::years($this->pvUnits->findAll())[$year] ?? null);
    }

    /**
     * The total is hidden with fewer than minGroup devices, and when total minus the visible years would single out
     * the capacity of fewer than minGroup operating devices from hidden years.
     *
     * @param list<PvUnit> $operating operating balcony units
     * @param array<int, array{added: int, kwp: float}> $years
     */
    private function totalHidden(array $operating, array $years): bool
    {
        if (count($operating) < $this->minGroup) {
            return true;
        }
        $hidden = 0;
        foreach ($operating as $unit) {
            $year = null === $unit->commissionedAt ? null : (int) $unit->commissionedAt->format('Y');
            if (null !== $year && null === $this->row($years[$year] ?? null)['addedKwp']) {
                ++$hidden;
            }
        }

        return $hidden > 0 && $hidden < $this->minGroup;
    }

    private static function isBalcony(PvUnit $unit): bool
    {
        return PvLocation::Balcony === $unit->location;
    }

    /**
     * @param list<PvUnit> $units
     *
     * @return array<int, array{added: int, kwp: float}> commissioning year => additions
     */
    private static function years(array $units): array
    {
        $years = [];
        foreach ($units as $unit) {
            $lifetime = self::isBalcony($unit)
                ? UnitLifetime::of($unit->status, $unit->commissionedAt, $unit->decommissionedAt)
                : null;
            if (null === $lifetime) {
                continue;
            }
            $year = (int) $lifetime->from->format('Y');
            $years[$year] = [
                'added' => ($years[$year]['added'] ?? 0) + 1,
                'kwp' => ($years[$year]['kwp'] ?? 0.0) + $unit->grossKwp,
            ];
        }

        return $years;
    }

    /**
     * @param array{added: int, kwp: float}|null $row
     *
     * @return array{added: int, addedKwp: ?float}
     */
    private function row(?array $row): array
    {
        $added = $row['added'] ?? 0;

        return [
            'added' => $added,
            'addedKwp' => null !== $row && $added >= $this->minGroup ? round($row['kwp'], 1) : null,
        ];
    }
}
