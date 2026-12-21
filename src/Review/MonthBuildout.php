<?php

declare(strict_types=1);

namespace App\Review;

use App\Api\UnitLifetime;
use App\Enum\PvLocation;
use App\Enum\UnitStatus;
use App\Repository\PvUnitRepository;
use App\Repository\StorageUnitRepository;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Buildout of one month for the monthly report: the units commissioned in it. Capacities are given from minGroup units
 * on, so the size of a single unit cannot be read off. Units are often registered weeks after commissioning: recent
 * months still grow.
 */
final readonly class MonthBuildout
{
    public function __construct(
        private PvUnitRepository $pvUnits,
        private StorageUnitRepository $storageUnits,
        #[Autowire('%app.mastr.ticker_min_group%')]
        private int $minGroup,
    ) {}

    /**
     * @param string $month Y-m
     *
     * @return array{addedUnits: int, addedKwp: ?float, addedBalconyUnits: int, addedStorageUnits: int, addedStorageKwh: ?float, minGroup: int}
     */
    public function month(string $month): array
    {
        $units = 0;
        $kwp = 0.0;
        $balcony = 0;
        foreach ($this->pvUnits->findAll() as $unit) {
            if (!self::commissionedIn($month, $unit->status, $unit->commissionedAt, $unit->decommissionedAt)) {
                continue;
            }
            if (PvLocation::Balcony === $unit->location) {
                ++$balcony;

                continue;
            }
            ++$units;
            $kwp += $unit->grossKwp;
        }
        $storage = 0;
        $storageKwh = 0.0;
        foreach ($this->storageUnits->findAll() as $unit) {
            if (!self::commissionedIn($month, $unit->status, $unit->commissionedAt, $unit->decommissionedAt)) {
                continue;
            }
            ++$storage;
            $storageKwh += $unit->usableKwh;
        }

        return [
            'addedUnits' => $units,
            'addedKwp' => $units >= $this->minGroup ? round($kwp, 1) : null,
            'addedBalconyUnits' => $balcony,
            'addedStorageUnits' => $storage,
            'addedStorageKwh' => $storage >= $this->minGroup ? round($storageKwh, 1) : null,
            'minGroup' => $this->minGroup,
        ];
    }

    private static function commissionedIn(
        string $month,
        UnitStatus $status,
        ?DateTimeImmutable $commissioned,
        ?DateTimeImmutable $decommissioned,
    ): bool {
        return UnitLifetime::of($status, $commissioned, $decommissioned)?->from->format('Y-m') === $month;
    }
}
