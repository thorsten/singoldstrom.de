<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mastr;

use App\Energy\CarrierClassifier;
use App\Enum\Orientation;
use App\Enum\PvLocation;
use App\Enum\PvUsage;
use App\Enum\TiltClass;
use App\Enum\UnitStatus;
use App\Mastr\CatalogMapper;
use App\Mastr\ComparisonAreas;
use App\Mastr\ComparisonCounter;
use App\Mastr\DistrictResolver;
use App\Mastr\GenerationUnitExtractor;
use App\Mastr\HydroExtractor;
use App\Mastr\MastrExtractor;
use App\Mastr\MunicipalityFilter;
use App\Mastr\OperatorAssigner;
use App\Mastr\OperatorDirectory;
use App\Mastr\PvUnitRecord;
use App\Mastr\PvUnitRecordFactory;
use App\Mastr\StorageCapacities;
use App\Mastr\StorageExtractor;
use App\Mastr\StorageUnitRecord;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

final class MastrExtractorTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/mastr';

    /**
     * @param list<string> $municipalOperators
     * @param list<array{key: string, name: string, population: int, own?: bool}> $areas
     * @param list<string> $excludedOperators
     */
    public static function extractor(
        array $municipalOperators = [],
        array $areas = ComparisonAreasTest::AREAS,
        array $excludedOperators = [],
    ): MastrExtractor {
        $districts = new DistrictResolver('Schwabmünchen');
        $filter = new MunicipalityFilter('09772200', ['86830']);

        return new MastrExtractor(
            new CatalogMapper(),
            $filter,
            new StorageExtractor($districts, $filter, new StorageCapacities(), 30.0),
            new PvUnitRecordFactory($districts, 30.0),
            new OperatorDirectory(),
            new HydroExtractor($filter, 30.0),
            new OperatorAssigner(new OperatorDirectory(), $excludedOperators),
            new GenerationUnitExtractor($filter, 30.0, new CarrierClassifier(['solar', 'hydro', 'wind', 'biomass'], [
                'natural_gas',
                'mineral_oil',
            ])),
            new ComparisonCounter(new ComparisonAreas($areas)),
            $municipalOperators,
        );
    }

    public function testExtractsOnlyUnitsOfTheMunicipality(): void
    {
        $result = self::extractor()->extract(self::FIXTURES);

        $numbers = array_map(static fn(PvUnitRecord $unit): string => $unit->mastrNumber, $result->pvUnits);
        static::assertSame(
            [
                'SEE900000000001',
                'SEE900000000002',
                'SEE900000000003',
                'SEE900000000004',
                'SEE900000000005',
                'SEE900000000006',
                'SEE900000000009',
            ],
            $numbers,
        );
        static::assertSame(6, $result->stats['solarMatchedByKey']);
        static::assertSame(1, $result->stats['solarMatchedByPostalCodeOnly']);
        static::assertSame(1, $result->stats['solarPostalCodeWithOtherKey']);
    }

    public function testMapsCatalogValues(): void
    {
        $units = [];
        foreach (self::extractor()->extract(self::FIXTURES)->pvUnits as $unit) {
            $units[$unit->mastrNumber] = $unit;
        }

        $home = $units['SEE900000000001'];
        static::assertSame(Orientation::South, $home->orientation);
        static::assertSame(TiltClass::From21To40, $home->tilt);
        static::assertSame(PvUsage::Household, $home->usage);
        static::assertSame(PvLocation::Building, $home->location);
        static::assertSame(UnitStatus::Operating, $home->status);
        static::assertSame(9.86, $home->grossKwp);
        static::assertSame('2019-04-12', $home->commissionedAt?->format('Y-m-d'));
        static::assertNull($home->latitude);

        static::assertSame('Mittelstetten', $units['SEE900000000002']->district);
        static::assertSame(Orientation::EastWest, $units['SEE900000000002']->orientation);

        // Large ground-mounted unit keeps its coordinates
        static::assertSame(PvLocation::Ground, $units['SEE900000000003']->location);
        static::assertSame(48.162, $units['SEE900000000003']->latitude);

        // Small balcony unit loses its coordinates (privacy)
        static::assertSame(PvLocation::Balcony, $units['SEE900000000004']->location);
        static::assertNull($units['SEE900000000004']->latitude);

        static::assertSame(UnitStatus::Planned, $units['SEE900000000005']->status);
        static::assertSame(Orientation::Unknown, $units['SEE900000000005']->orientation);
        static::assertSame(TiltClass::Horizontal, $units['SEE900000000006']->tilt);
        static::assertSame(TiltClass::Vertical, $units['SEE900000000004']->tilt);
        static::assertSame(PvUsage::Unknown, $units['SEE900000000004']->usage);
        static::assertSame(PvUsage::Agriculture, $units['SEE900000000003']->usage);

        // From the UTF-16 file
        $old = $units['SEE900000000009'];
        static::assertSame(UnitStatus::Decommissioned, $old->status);
        static::assertSame(Orientation::Tracked, $old->orientation);
        static::assertSame(TiltClass::Tracked, $old->tilt);
        static::assertSame('2025-12-31', $old->decommissionedAt?->format('Y-m-d'));
        static::assertSame('Klimmach', $old->district);
    }

    public function testExtractsStorageWithCapacityAndLink(): void
    {
        $result = self::extractor()->extract(self::FIXTURES);
        $storage = [];
        foreach ($result->storageUnits as $unit) {
            $storage[$unit->mastrNumber] = $unit;
        }

        static::assertSame(
            ['SEE900000000101', 'SEE900000000102', 'SEE900000000103', 'SEE900000000105', 'SEE900000000106'],
            array_keys($storage),
        );
        static::assertSame(9.6, $storage['SEE900000000101']->usableKwh);
        static::assertSame('SEE900000000001', $storage['SEE900000000101']->linkedPvUnitNumber);
        static::assertSame(15.0, $storage['SEE900000000102']->usableKwh);
        static::assertNull($storage['SEE900000000102']->linkedPvUnitNumber);
        static::assertSame('Mittelstetten', $storage['SEE900000000102']->district);
        static::assertSame(0.0, $storage['SEE900000000103']->usableKwh);
        static::assertSame(2, $result->stats['storageWithoutCapacity']);
        static::assertSame(5, $result->stats['storageMatched']);
        // Coordinates only from 30 kW on, like for PV
        static::assertSame(48.1755, $storage['SEE900000000105']->latitude);
        static::assertSame(10.76, $storage['SEE900000000105']->longitude);
        static::assertSame(500.0, $storage['SEE900000000105']->usableKwh);
        static::assertNull($storage['SEE900000000106']->latitude);
        static::assertNull($storage['SEE900000000106']->longitude);
    }

    public function testOutputContainsNoPersonalData(): void
    {
        $result = self::extractor()->extract(self::FIXTURES);
        $json = json_encode($result->toArray(['source' => 'test']), JSON_THROW_ON_ERROR);

        static::assertStringNotContainsString('Fiktive Anlage', $json);
        static::assertStringNotContainsString('ABR900000000999', $json);
        static::assertStringNotContainsString('SEL9', $json);
        static::assertArrayHasKey('stats', $result->toArray([])['meta']);
        static::assertInstanceOf(StorageUnitRecord::class, $result->storageUnits[0]);
    }

    public function testMarksMunicipalUnitsOnlyForOrganisations(): void
    {
        $result = self::extractor(['ABR900000000777', 'ABR900000000888', 'ABR900000000000'])->extract(self::FIXTURES);
        $municipal = array_values(array_filter(
            $result->pvUnits,
            static fn(PvUnitRecord $record): bool => null !== $record->municipal,
        ));

        static::assertCount(1, $municipal);
        static::assertSame('SEE900000000003', $municipal[0]->mastrNumber);
        static::assertSame('PV Grundschule', $municipal[0]->municipal?->name);
        // One solar unit and three combined heat and power units
        static::assertSame(4, $result->stats['municipalUnits']);
        static::assertSame(1, $result->stats['municipalOperatorIsPerson']);
        static::assertSame(1, $result->stats['municipalOperatorUnknown']);
        foreach ($result->pvUnits as $record) {
            static::assertSame('SEE900000000003' === $record->mastrNumber, null !== $record->municipal);
        }

        $json = json_encode($result->toArray([]), JSON_THROW_ON_ERROR);
        static::assertStringNotContainsString('Fiktive Anlage', $json);
        static::assertStringNotContainsString('ABR900000000', $json);
    }

    public function testWithoutConfiguredOperatorsNoUnitIsMunicipal(): void
    {
        $result = self::extractor()->extract(self::FIXTURES);

        static::assertSame(
            [],
            array_filter($result->pvUnits, static fn(PvUnitRecord $record): bool => null !== $record->municipal),
        );
        static::assertSame(0, $result->stats['municipalUnits']);
    }

    public function testReadsDirectlyFromZip(): void
    {
        $zipFile = sys_get_temp_dir() . '/mastr-' . uniqid() . '.zip';
        $zip = new ZipArchive();
        $zip->open($zipFile, ZipArchive::CREATE);
        foreach ([
            'Katalogwerte',
            'EinheitenSolar_1',
            'EinheitenSolar_2',
            'EinheitenSolar_3',
            'EinheitenStromSpeicher_1',
            'AnlagenStromSpeicher_1',
            'EinheitenWasser',
            'EinheitenBiomasse',
            'EinheitenVerbrennung',
            'Marktakteure_1',
        ] as $name) {
            $zip->addFile(self::FIXTURES . '/' . $name . '.xml', 'Gesamtdatenexport/' . $name . '.xml');
        }
        // Entries at the root of the archive must work, too
        $zip->addFromString('EinheitenWind.xml', '<EinheitenWind/>');
        $zip->renameName('Gesamtdatenexport/Katalogwerte.xml', 'Katalogwerte.xml');
        $zip->close();

        try {
            $fromZip = self::extractor()->extract($zipFile)->toArray([]);
            $fromDirectory = self::extractor()->extract(self::FIXTURES)->toArray([]);
            static::assertSame($fromDirectory, $fromZip);
        } finally {
            unlink($zipFile);
        }
    }

    public function testBrokenZipFails(): void
    {
        $zipFile = sys_get_temp_dir() . '/broken-' . uniqid() . '.zip';
        file_put_contents($zipFile, 'nope');

        try {
            $this->expectException(RuntimeException::class);
            self::extractor()->extract($zipFile);
        } finally {
            unlink($zipFile);
        }
    }

    public function testEmptyDirectory(): void
    {
        $result = self::extractor()->extract(sys_get_temp_dir() . '/does-not-exist-' . uniqid());

        static::assertSame([], $result->pvUnits);
        static::assertSame([], $result->storageUnits);
    }

    public function testCountsOperatingCapacityPerComparisonArea(): void
    {
        $result = self::extractor()->extract(self::FIXTURES);

        // Own town by key only: 9.86 + 14.4 + 749.5 + 0.8 kWp; planned, decommissioned and the unit without key do not count
        static::assertEqualsWithDelta(774.56, $result->comparison['09772200']['kwp'], 0.001);
        static::assertSame(4, $result->comparison['09772200']['units']);
        // Bobingen: one operating unit, the decommissioned one does not count
        static::assertSame(['kwp' => 10.0, 'units' => 1], $result->comparison['09772125']);
        // Configured, but no unit in the export
        static::assertSame(['kwp' => 0.0, 'units' => 0], $result->comparison['09772163']);
        // District: the town, Bobingen and the units of 09772130, 09772157 and 09772999
        static::assertEqualsWithDelta(774.56 + 10.0 + 10.0 + 8.0 + 5.5, $result->comparison['09772']['kwp'], 0.001);
        static::assertSame(8, $result->comparison['09772']['units']);
    }

    public function testComparisonSumsAreRoundedInTheOutput(): void
    {
        $payload = self::extractor()->extract(self::FIXTURES)->toArray([]);

        static::assertSame(
            [
                ['key' => '09772200', 'kwp' => 774.6, 'units' => 4],
                ['key' => '09772125', 'kwp' => 10.0, 'units' => 1],
                ['key' => '09772163', 'kwp' => 0.0, 'units' => 0],
                ['key' => '09772', 'kwp' => 808.1, 'units' => 8],
            ],
            $payload['comparison'],
        );
    }

    public function testComparisonRowsTouchNeitherUnitsNorStatistics(): void
    {
        $with = self::extractor()->extract(self::FIXTURES);
        $without = self::extractor(areas: [])->extract(self::FIXTURES);

        static::assertSame($without->stats, $with->stats);
        static::assertEquals($without->pvUnits, $with->pvUnits);
        static::assertSame([], $without->comparison);
        static::assertSame([], $without->toArray([])['comparison']);
        // No unit of another municipality leaves the extract
        static::assertStringNotContainsString('SEE9000000003', json_encode($with->toArray([]), JSON_THROW_ON_ERROR));
    }
}
