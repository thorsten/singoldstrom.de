<?php

declare(strict_types=1);

namespace App\Api;

use App\Enum\ImportType;
use App\Import\UnitChanges;
use App\Repository\ImportRunRepository;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Additions and removals of the latest successful MaStR import for the „Neu seit dem letzten Import“ sentence.
 * Groups smaller than the threshold carry no capacity, so no single unit can be recognised.
 *
 * @phpstan-type Changes array{importedAt: string, comparedTo: string, minGroup: int, pv: array{added: int, addedKwp: ?float, removed: int, removedKwp: ?float}, balcony: array{added: int, addedKwp: ?float}, storage: array{added: int, addedKwh: ?float, removed: int, removedKwh: ?float}}
 */
final readonly class ChangesProvider
{
    public function __construct(
        private ImportRunRepository $importRuns,
        private LocalTime $time,
        #[Autowire('%app.mastr.ticker_min_group%')]
        private int $minGroup,
    ) {}

    /**
     * @return Changes|null
     */
    public function latest(): ?array
    {
        $run = $this->importRuns->findLatestSuccessful(ImportType::Mastr);
        $changes = $run?->changes();
        if (null === $run || null === $changes) {
            return null;
        }

        return self::present($changes, $run->startedAt, $this->time->zone, $this->minGroup);
    }

    /**
     * @return Changes
     */
    public static function present(
        UnitChanges $changes,
        DateTimeImmutable $importedAt,
        DateTimeZone $zone,
        int $minGroup,
    ): array {
        $capacity = static fn(int $count, float $value): ?float => $count > 0 && $count >= $minGroup
            ? round($value, 1)
            : null;

        return [
            'importedAt' => $importedAt->setTimezone($zone)->format('Y-m-d'),
            'comparedTo' => $changes->comparedTo->setTimezone($zone)->format('Y-m-d'),
            'minGroup' => $minGroup,
            'pv' => [
                'added' => $changes->pvAdded,
                'addedKwp' => $capacity($changes->pvAdded, $changes->pvAddedKwp),
                'removed' => $changes->pvRemoved,
                'removedKwp' => $capacity($changes->pvRemoved, $changes->pvRemovedKwp),
            ],
            'balcony' => [
                'added' => $changes->balconyAdded,
                'addedKwp' => $capacity($changes->balconyAdded, $changes->balconyAddedKwp),
            ],
            'storage' => [
                'added' => $changes->storageAdded,
                'addedKwh' => $capacity($changes->storageAdded, $changes->storageAddedKwh),
                'removed' => $changes->storageRemoved,
                'removedKwh' => $capacity($changes->storageRemoved, $changes->storageRemovedKwh),
            ],
        ];
    }
}
