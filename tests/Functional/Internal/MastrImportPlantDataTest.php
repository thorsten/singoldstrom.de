<?php

declare(strict_types=1);

namespace App\Tests\Functional\Internal;

use App\Entity\HydroUnit;
use App\Entity\PvUnit;
use App\Entity\StorageUnit;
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
}
