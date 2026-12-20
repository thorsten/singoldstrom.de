<?php

declare(strict_types=1);

namespace App\Import;

use App\Energy\CarrierClassifier;
use App\Entity\GenerationUnit;
use App\Enum\EnergyClass;
use App\Mastr\GenerationUnitRecord;
use App\Mastr\InvalidRecordException;
use App\Repository\GenerationUnitRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Part of the MaStR import: generation units besides solar and hydropower. Stored units are only replaced when the
 * payload has the "generationUnits" key at all (older extracts lack it). A unit whose energy carrier is neither
 * renewable nor fossil by the config (app.energy.*) is stored, never counts as renewable, and is logged.
 */
final readonly class GenerationUnitImporter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private GenerationUnitRepository $units,
        private EntitySynchronizer $synchronizer,
        private ClockInterface $clock,
        private CarrierClassifier $classifier,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param array<array-key, mixed> $payload
     *
     * @return list<GenerationUnitRecord>|null null if the payload does not carry these units at all
     *
     * @throws ImportRejectedException
     */
    public function parse(array $payload): ?array
    {
        if (!array_key_exists('generationUnits', $payload)) {
            return null;
        }
        $rows = $payload['generationUnits'];
        if (!is_array($rows)) {
            throw new ImportRejectedException('"generationUnits" must be a list.');
        }

        try {
            return array_values(array_map(
                static fn(mixed $row): GenerationUnitRecord => GenerationUnitRecord::fromArray(
                    is_array($row) ? $row : [],
                ),
                $rows,
            ));
        } catch (InvalidRecordException $exception) {
            throw new ImportRejectedException('Invalid record: ' . $exception->getMessage(), previous: $exception);
        }
    }

    /**
     * @param list<GenerationUnitRecord>|null $records
     */
    public function store(?array $records): void
    {
        if (null === $records) {
            return;
        }
        foreach ($records as $record) {
            if (EnergyClass::Unknown === $this->classifier->classOf($record->carrier)) {
                $this->logger->warning(
                    'MaStR import: energy carrier of unit {unit} is neither renewable nor fossil by the config ({carrier}); it does not count as renewable.',
                    ['unit' => $record->mastrNumber, 'carrier' => $record->carrier->value],
                );
            }
        }
        $now = $this->clock->now();
        $this->entityManager->wrapInTransaction(function () use ($records, $now): void {
            $this->synchronizer->sync(
                $this->units->findAllIndexedByNumber(),
                array_column(
                    array_map(static fn(GenerationUnitRecord $r): array => [$r->mastrNumber, $r], $records),
                    1,
                    0,
                ),
                static fn(GenerationUnitRecord $record): GenerationUnit => GenerationUnit::fromRecord($record, $now),
                static function (GenerationUnit $unit, GenerationUnitRecord $record) use ($now): void {
                    $unit->apply($record, $now);
                },
            );
        });
    }
}
