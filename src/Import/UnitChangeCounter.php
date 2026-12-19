<?php

declare(strict_types=1);

namespace App\Import;

use App\Entity\PvUnit;
use App\Entity\StorageUnit;
use App\Enum\PvLocation;
use App\Mastr\PvUnitRecord;
use App\Mastr\StorageUnitRecord;
use DateTimeImmutable;

/**
 * Compares the stored units with the incoming snapshot. A unit is added when it is operating now and was not
 * operating (or missing) before, and removed when it was operating before and is not operating (or missing) now.
 */
final readonly class UnitChangeCounter
{
    /**
     * @param array<string, PvUnit> $pvBefore
     * @param array<string, PvUnitRecord> $pvAfter
     * @param array<string, StorageUnit> $storageBefore
     * @param array<string, StorageUnitRecord> $storageAfter
     */
    public function count(
        DateTimeImmutable $comparedTo,
        array $pvBefore,
        array $pvAfter,
        array $storageBefore,
        array $storageAfter,
    ): UnitChanges {
        [$pvAdded, $pvRemoved] = self::diff(
            array_map(static fn(PvUnit $unit): array => [
                'operating' => $unit->status->counts(),
                'capacity' => $unit->grossKwp,
                'balcony' => PvLocation::Balcony === $unit->location,
            ], $pvBefore),
            array_map(static fn(PvUnitRecord $record): array => [
                'operating' => $record->status->counts(),
                'capacity' => $record->grossKwp,
                'balcony' => PvLocation::Balcony === $record->location,
            ], $pvAfter),
        );
        [$storageAdded, $storageRemoved] = self::diff(
            array_map(static fn(StorageUnit $unit): array => [
                'operating' => $unit->status->counts(),
                'capacity' => $unit->usableKwh,
                'balcony' => false,
            ], $storageBefore),
            array_map(static fn(StorageUnitRecord $record): array => [
                'operating' => $record->status->counts(),
                'capacity' => $record->usableKwh,
                'balcony' => false,
            ], $storageAfter),
        );
        $balcony = array_values(array_filter($pvAdded, static fn(array $unit): bool => $unit['balcony']));

        return new UnitChanges(
            comparedTo: $comparedTo,
            pvAdded: count($pvAdded),
            pvAddedKwp: self::sum($pvAdded),
            balconyAdded: count($balcony),
            balconyAddedKwp: self::sum($balcony),
            pvRemoved: count($pvRemoved),
            pvRemovedKwp: self::sum($pvRemoved),
            storageAdded: count($storageAdded),
            storageAddedKwh: self::sum($storageAdded),
            storageRemoved: count($storageRemoved),
            storageRemovedKwh: self::sum($storageRemoved),
        );
    }

    /**
     * @param array<string, array{operating: bool, capacity: float, balcony: bool}> $before
     * @param array<string, array{operating: bool, capacity: float, balcony: bool}> $after
     *
     * @return array{list<array{operating: bool, capacity: float, balcony: bool}>, list<array{operating: bool, capacity: float, balcony: bool}>}
     */
    private static function diff(array $before, array $after): array
    {
        $added = [];
        foreach ($after as $number => $unit) {
            if (!$unit['operating'] || ($before[$number]['operating'] ?? false)) {
                continue;
            }
            $added[] = $unit;
        }
        $removed = [];
        foreach ($before as $number => $unit) {
            if (!$unit['operating'] || ($after[$number]['operating'] ?? false)) {
                continue;
            }
            $removed[] = $unit;
        }

        return [$added, $removed];
    }

    /**
     * @param list<array{operating: bool, capacity: float, balcony: bool}> $units
     */
    private static function sum(array $units): float
    {
        return (float) array_sum(array_column($units, 'capacity'));
    }
}
