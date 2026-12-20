<?php

declare(strict_types=1);

namespace App\Tests\Unit\Import;

use App\Energy\CarrierClassifier;
use App\Import\EntitySynchronizer;
use App\Import\GenerationUnitImporter;
use App\Repository\GenerationUnitRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;
use Symfony\Component\Clock\MockClock;

/**
 * A unit with an unknown or missing energy carrier is logged by the import: it never counts as renewable.
 */
final class GenerationUnitImporterTest extends TestCase
{
    public function testLogsUnitsWhoseCarrierIsUnknownOrMissing(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<array{mixed, string, array<array-key, mixed>}> */
            public array $records = [];

            #[\Override]
            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->records[] = [$level, (string) $message, $context];
            }
        };
        $entityManager = static::createStub(EntityManagerInterface::class);
        $importer = new GenerationUnitImporter(
            $entityManager,
            static::createStub(GenerationUnitRepository::class),
            new EntitySynchronizer($entityManager),
            new MockClock('2026-12-20 12:00:00'),
            new CarrierClassifier(['biomass', 'wind'], ['natural_gas']),
            $logger,
        );

        $importer->store($importer->parse([
            'generationUnits' => [
                ['mastrNumber' => 'SEE900000000901', 'carrier' => 'natural_gas'],
                ['mastrNumber' => 'SEE900000000902', 'carrier' => 'biomass'],
                ['mastrNumber' => 'SEE900000000903', 'carrier' => 'other_gas'],
                ['mastrNumber' => 'SEE900000000904'],
                ['mastrNumber' => 'SEE900000000905', 'carrier' => 'not a carrier'],
            ],
        ]));

        static::assertCount(3, $logger->records);
        static::assertSame(
            [
                ['unit' => 'SEE900000000903', 'carrier' => 'other_gas'],
                ['unit' => 'SEE900000000904', 'carrier' => 'other'],
                ['unit' => 'SEE900000000905', 'carrier' => 'other'],
            ],
            array_column($logger->records, 2),
        );
        static::assertSame('warning', $logger->records[0][0]);
        static::assertStringContainsString('does not count as renewable', $logger->records[0][1]);
    }

    public function testLogsNothingWithoutGenerationUnitsInThePayload(): void
    {
        $logger = static::createMock(\Psr\Log\LoggerInterface::class);
        $logger->expects(static::never())->method('warning');
        $entityManager = static::createStub(EntityManagerInterface::class);
        $importer = new GenerationUnitImporter(
            $entityManager,
            static::createStub(GenerationUnitRepository::class),
            new EntitySynchronizer($entityManager),
            new MockClock('2026-12-20 12:00:00'),
            new CarrierClassifier(['biomass'], ['natural_gas']),
            $logger,
        );

        $importer->store($importer->parse([]));
    }
}
