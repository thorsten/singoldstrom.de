<?php

declare(strict_types=1);

namespace App\Tests\Functional\Internal;

use App\Entity\GenerationUnit;
use App\Entity\HydroUnit;
use App\Entity\PvUnit;
use App\Entity\StorageUnit;
use App\Enum\EnergyCarrier;
use App\Enum\UnitStatus;
use App\Import\MastrImporter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Operator type, coordinates and hydropower units for the plant map (Phase 11).
 */
final class MastrImportPlantDataTest extends KernelTestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function payload(): array
    {
        /** @var array<string, mixed> */
        return json_decode(
            (string) file_get_contents(__DIR__ . '/../../Fixtures/mastr/mastr-schwabmuenchen.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function import(array $payload): void
    {
        $importer = static::getContainer()->get(MastrImporter::class);
        static::assertInstanceOf(MastrImporter::class, $importer);
        static::assertTrue(MastrImporter::isSuccess($importer->import($payload)));
        self::em()->clear();
    }

    private static function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    public function testStoresOperatorTypeNameAndHydroUnits(): void
    {
        static::bootKernel();
        $payload = self::payload();
        static::assertIsArray($payload['storageUnits']);
        static::assertIsArray($payload['storageUnits'][1]);
        $payload['storageUnits'][1] = [
            ...$payload['storageUnits'][1],
            'latitude' => 48.1755,
            'longitude' => 10.76,
            'operatorOrganisation' => true,
            'operatorName' => 'Speicher GmbH',
        ];
        self::import($payload);

        $school = self::em()->getRepository(PvUnit::class)->findOneBy(['mastrNumber' => 'SEE900000000003']);
        static::assertInstanceOf(PvUnit::class, $school);
        static::assertTrue($school->operatorOrganisation);
        static::assertSame('Stadt Musterstadt', $school->operatorName);
        $private = self::em()->getRepository(PvUnit::class)->findOneBy(['mastrNumber' => 'SEE900000000001']);
        static::assertInstanceOf(PvUnit::class, $private);
        static::assertFalse($private->operatorOrganisation);
        static::assertNull($private->operatorName);

        $storage = self::em()->getRepository(StorageUnit::class)->findOneBy(['mastrNumber' => 'SEE900000000102']);
        static::assertInstanceOf(StorageUnit::class, $storage);
        static::assertSame(48.1755, $storage->latitude);
        static::assertSame(10.76, $storage->longitude);
        static::assertTrue($storage->operatorOrganisation);
        static::assertSame('Speicher GmbH', $storage->operatorName);

        $hydro = self::em()->getRepository(HydroUnit::class)->findBy([], ['mastrNumber' => 'ASC']);
        static::assertCount(2, $hydro);
        static::assertSame(160.0, $hydro[0]->grossKw);
        static::assertSame(48.1801, $hydro[0]->latitude);
        static::assertSame('Stadt Musterstadt', $hydro[0]->operatorName);
        static::assertNull($hydro[1]->operatorName);
    }

    public function testPayloadWithoutHydroUnitsKeepsTheStoredOnes(): void
    {
        static::bootKernel();
        self::import(self::payload());

        $older = self::payload();
        unset($older['hydroUnits']);
        self::import($older);

        static::assertSame(2, self::em()->getRepository(HydroUnit::class)->count());

        $without = self::payload();
        $without['hydroUnits'] = [];
        self::import($without);

        static::assertSame(0, self::em()->getRepository(HydroUnit::class)->count());
    }

    /**
     * @return list<array<string, scalar|null>>
     */
    private static function generationUnits(): array
    {
        $base = [
            'grossKw' => 600.0,
            'netKw' => 580.0,
            'commissionedAt' => '2015-03-01',
            'decommissionedAt' => null,
            'status' => 'operating',
            'postalCode' => '86830',
            'city' => 'Schwabmünchen',
            'latitude' => null,
            'longitude' => null,
            'operatorOrganisation' => false,
            'operatorName' => null,
        ];

        return [
            [
                ...$base,
                'mastrNumber' => 'SEE900000000502',
                'carrier' => 'natural_gas',
                'latitude' => 48.1934,
                'longitude' => 10.76,
                'operatorOrganisation' => true,
                'operatorName' => 'Stadt Musterstadt',
            ],
            [...$base, 'mastrNumber' => 'SEE900000000503', 'carrier' => 'natural_gas', 'grossKw' => 4.7],
            [...$base, 'mastrNumber' => 'SEE900000000501', 'carrier' => 'biomass', 'grossKw' => 50.0],
        ];
    }

    public function testStoresGenerationUnits(): void
    {
        static::bootKernel();
        $payload = self::payload();
        $payload['generationUnits'] = self::generationUnits();
        $importer = static::getContainer()->get(MastrImporter::class);
        static::assertInstanceOf(MastrImporter::class, $importer);
        $run = $importer->import($payload);
        static::assertTrue(MastrImporter::isSuccess($run));
        static::assertStringContainsString('3 other generation units', (string) $run->message);
        self::em()->clear();

        $units = self::em()->getRepository(GenerationUnit::class)->findBy([], ['mastrNumber' => 'ASC']);
        static::assertCount(3, $units);
        static::assertSame(EnergyCarrier::Biomass, $units[0]->carrier);
        static::assertSame(50.0, $units[0]->grossKw);
        static::assertSame(EnergyCarrier::NaturalGas, $units[1]->carrier);
        static::assertSame(UnitStatus::Operating, $units[1]->status);
        static::assertSame(580.0, $units[1]->netKw);
        static::assertSame('2015-03-01', $units[1]->commissionedAt?->format('Y-m-d'));
        static::assertSame(48.1934, $units[1]->latitude);
        static::assertSame('86830', $units[1]->postalCode);
        static::assertTrue($units[1]->operatorOrganisation);
        static::assertSame('Stadt Musterstadt', $units[1]->operatorName);
        static::assertFalse($units[2]->operatorOrganisation);
        static::assertNull($units[2]->operatorName);

        // A second import updates in place and removes what is gone
        $payload['generationUnits'] = [[...self::generationUnits()[0], 'grossKw' => 650.0]];
        self::import($payload);

        $units = self::em()->getRepository(GenerationUnit::class)->findAll();
        static::assertCount(1, $units);
        static::assertSame(650.0, $units[0]->grossKw);
    }

    public function testPayloadWithoutGenerationUnitsKeepsTheStoredOnes(): void
    {
        static::bootKernel();
        $payload = self::payload();
        $payload['generationUnits'] = self::generationUnits();
        self::import($payload);

        // Older extract: no key at all
        self::import(self::payload());
        static::assertSame(3, self::em()->getRepository(GenerationUnit::class)->count());

        $payload['generationUnits'] = [];
        self::import($payload);
        static::assertSame(0, self::em()->getRepository(GenerationUnit::class)->count());
    }

    public function testRejectsGenerationUnitsThatAreNoList(): void
    {
        static::bootKernel();
        $importer = static::getContainer()->get(MastrImporter::class);
        static::assertInstanceOf(MastrImporter::class, $importer);

        $payload = self::payload();
        $payload['generationUnits'] = 'nope';
        $run = $importer->import($payload);
        static::assertFalse(MastrImporter::isSuccess($run));
        static::assertSame('"generationUnits" must be a list.', $run->message);

        $payload['generationUnits'] = [['carrier' => 'wind']];
        $run = $importer->import($payload);
        static::assertFalse(MastrImporter::isSuccess($run));
        static::assertStringStartsWith('Invalid record: ', (string) $run->message);
    }
}
