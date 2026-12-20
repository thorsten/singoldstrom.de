<?php

declare(strict_types=1);

namespace App\Import;

use App\Entity\HydroUnit;
use App\Mastr\HydroUnitRecord;
use App\Mastr\InvalidRecordException;
use App\Repository\HydroUnitRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Part of the MaStR import: hydropower units. Stored units are only replaced when the
 * payload has the "hydroUnits" key at all (older extracts lack it).
 */
final readonly class HydroUnitImporter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private HydroUnitRepository $units,
        private EntitySynchronizer $synchronizer,
        private ClockInterface $clock,
    ) {}

    /**
     * @param array<array-key, mixed> $payload
     *
     * @return list<HydroUnitRecord>|null null if the payload does not carry hydropower units at all
     *
     * @throws ImportRejectedException
     */
    public function parse(array $payload): ?array
    {
        if (!array_key_exists('hydroUnits', $payload)) {
            return null;
        }
        $rows = $payload['hydroUnits'];
        if (!is_array($rows)) {
            throw new ImportRejectedException('"hydroUnits" must be a list.');
        }

        try {
            return array_values(array_map(static fn(mixed $row): HydroUnitRecord => HydroUnitRecord::fromArray(
                is_array($row) ? $row : [],
            ), $rows));
        } catch (InvalidRecordException $exception) {
            throw new ImportRejectedException('Invalid record: ' . $exception->getMessage(), previous: $exception);
        }
    }

    /**
     * @param list<HydroUnitRecord>|null $records
     */
    public function store(?array $records): void
    {
        if (null === $records) {
            return;
        }
        $now = $this->clock->now();
        $this->entityManager->wrapInTransaction(function () use ($records, $now): void {
            $this->synchronizer->sync(
                $this->units->findAllIndexedByNumber(),
                array_column(array_map(static fn(HydroUnitRecord $r): array => [$r->mastrNumber, $r], $records), 1, 0),
                static fn(HydroUnitRecord $record): HydroUnit => HydroUnit::fromRecord($record, $now),
                static function (HydroUnit $unit, HydroUnitRecord $record) use ($now): void {
                    $unit->apply($record, $now);
                },
            );
        });
    }
}
