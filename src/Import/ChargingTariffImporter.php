<?php

declare(strict_types=1);

namespace App\Import;

use App\Charging\Tariff\TariffRecord;
use App\Entity\ChargePointTariff;
use App\Entity\ImportRun;
use App\Enum\ImportType;
use App\Mastr\InvalidRecordException;
use App\Repository\ChargePointTariffRepository;
use App\Repository\ImportRunRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Replaces the ad hoc tariffs with the posted delivery of the weekly extraction (GitHub Actions). Single unusable
 * entries are skipped and counted; a delivery without any usable entry is rejected and the stock stays.
 */
final readonly class ChargingTariffImporter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ChargePointTariffRepository $tariffs,
        private ImportRunRepository $importRuns,
        private EventDispatcherInterface $dispatcher,
        private ClockInterface $clock,
    ) {}

    /**
     * @param array<array-key, mixed> $payload
     */
    public function import(array $payload): ImportRun
    {
        $now = $this->clock->now();
        $run = new ImportRun(ImportType::ChargingTariff, $now);
        $rows = $payload['tariffs'] ?? null;
        $records = [];
        $skipped = 0;
        foreach (is_array($rows) ? $rows : [] as $row) {
            try {
                $record = TariffRecord::fromArray(is_array($row) ? $row : []);
            } catch (InvalidRecordException) {
                $skipped++;
                continue;
            }
            $skipped += array_key_exists($record->evseId, $records) ? 1 : 0;
            $records[$record->evseId] = $record;
        }

        if ([] === $records) {
            $run->fail(
                is_array($rows)
                    ? sprintf('No usable tariff in the delivery (%d skipped), keeping the stored ones', $skipped)
                    : 'Payload must contain a "tariffs" list.',
                $now,
            );

            return $this->finish($run);
        }

        $this->entityManager->wrapInTransaction(function () use ($records, $now): void {
            $this->tariffs->deleteAll();
            foreach ($records as $record) {
                $this->entityManager->persist(new ChargePointTariff($record, $now));
            }
        });
        $run->succeed(count($records), $now, sprintf('%d tariffs, %d skipped', count($records), $skipped));

        return $this->finish($run);
    }

    private function finish(ImportRun $run): ImportRun
    {
        $this->importRuns->save($run);
        $this->dispatcher->dispatch(new ImportFinishedEvent($run));

        return $run;
    }
}
