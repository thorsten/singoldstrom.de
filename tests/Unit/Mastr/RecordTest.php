<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mastr;

use App\Enum\Orientation;
use App\Enum\PvLocation;
use App\Enum\PvUsage;
use App\Enum\TiltClass;
use App\Enum\UnitStatus;
use App\Mastr\HydroUnitRecord;
use App\Mastr\InvalidRecordException;
use App\Mastr\Operator;
use App\Mastr\PvUnitRecord;
use App\Mastr\RecordReader;
use App\Mastr\StorageUnitRecord;
use PHPUnit\Framework\TestCase;

final class RecordTest extends TestCase
{
    public function testPvRecordRoundTrip(): void
    {
        $data = [
            'mastrNumber' => 'SEE900000000001',
            'grossKwp' => 9.86,
            'netKw' => '8.5',
            'commissionedAt' => '2021-05-03',
            'decommissionedAt' => null,
            'status' => 'operating',
            'location' => 'building',
            'orientation' => 'SW',
            'tilt' => '21-40',
            'usage' => 'commercial',
            'postalCode' => '86830',
            'city' => ' Schwabmünchen ',
            'district' => 'Mittelstetten',
            'municipalityKey' => '09772200',
            'latitude' => null,
            'longitude' => null,
        ];

        $record = PvUnitRecord::fromArray($data);

        static::assertSame(8.5, $record->netKw);
        static::assertSame('86830', $record->postalCode);
        static::assertSame('Schwabmünchen', $record->city);
        static::assertSame(Orientation::SouthWest, $record->orientation);
        static::assertSame(TiltClass::From21To40, $record->tilt);
        static::assertSame(PvUsage::Commercial, $record->usage);
        static::assertSame(PvLocation::Building, $record->location);
        static::assertSame('2021-05-03', $record->toArray()['commissionedAt']);
        static::assertSame(PvUnitRecord::fromArray($record->toArray())->toArray(), $record->toArray());
    }

    public function testPvRecordKeepsTheMunicipalFlagAndName(): void
    {
        $record = PvUnitRecord::fromArray([
            'mastrNumber' => 'SEE1',
            'municipal' => true,
            'municipalName' => 'PV Grundschule',
        ]);

        static::assertSame('PV Grundschule', $record->municipal?->name);
        static::assertSame(PvUnitRecord::fromArray($record->toArray())->toArray(), $record->toArray());
    }

    public function testOperatorRoundTripAndNoNameForPersons(): void
    {
        $organisation = PvUnitRecord::fromArray([
            'mastrNumber' => 'SEE1',
            'operatorOrganisation' => true,
            'operatorName' => ' Stadtwerke ',
        ]);
        static::assertTrue($organisation->operator->organisation);
        static::assertSame('Stadtwerke', $organisation->operator->name);
        static::assertSame(PvUnitRecord::fromArray($organisation->toArray())->toArray(), $organisation->toArray());

        // A name next to a natural person is dropped on reading
        $person = PvUnitRecord::fromArray([
            'mastrNumber' => 'SEE2',
            'operatorOrganisation' => false,
            'operatorName' => 'Max',
        ]);
        static::assertFalse($person->operator->organisation);
        static::assertNull($person->operator->name);
        static::assertNull($person->toArray()['operatorName']);

        // Older JSON without the fields: natural person
        static::assertFalse(PvUnitRecord::fromArray(['mastrNumber' => 'SEE3'])->operator->organisation);
        static::assertSame('Werk', $person->withOperator(new Operator(true, 'Werk'))->operator->name);
        // The register writes the full-width ampersand
        static::assertSame('Bau GmbH & Co. KG', new Operator(true, 'Bau GmbH ＆ Co. KG')->name);
    }

    public function testStorageAndHydroRecordsCarryCoordinatesAndOperator(): void
    {
        $storage = StorageUnitRecord::fromArray([
            'mastrNumber' => 'SEE5',
            'usableKwh' => 500,
            'powerKw' => 250,
            'latitude' => 48.17,
            'longitude' => 10.76,
            'operatorOrganisation' => true,
            'operatorName' => 'Speicher GmbH',
        ]);
        static::assertSame(48.17, $storage->latitude);
        static::assertSame('Speicher GmbH', $storage->operator->name);
        static::assertSame(StorageUnitRecord::fromArray($storage->toArray())->toArray(), $storage->toArray());
        static::assertSame('X', $storage->withOperator(new Operator(true, 'X'))->operator->name);

        $hydro = HydroUnitRecord::fromArray([
            'mastrNumber' => 'SEE6',
            'grossKw' => '160',
            'netKw' => 150,
            'commissionedAt' => '1952-06-01',
            'status' => 'operating',
            'latitude' => 48.18,
            'longitude' => 10.75,
            'operatorOrganisation' => false,
            'operatorName' => 'Privat',
        ]);
        static::assertSame(160.0, $hydro->grossKw);
        static::assertNull($hydro->operator->name);
        static::assertSame(HydroUnitRecord::fromArray($hydro->toArray())->toArray(), $hydro->toArray());
        static::assertSame('Y', $hydro->withOperator(new Operator(true, 'Y'))->operator->name);
    }

    public function testOlderRecordsWithoutTheMunicipalFieldsStayReadable(): void
    {
        $record = PvUnitRecord::fromArray(['mastrNumber' => 'SEE1', 'municipal' => 'yes']);

        static::assertNull($record->municipal);
        static::assertFalse($record->toArray()['municipal']);
    }

    public function testPvRecordDefaultsForUnknownValues(): void
    {
        $record = PvUnitRecord::fromArray(['mastrNumber' => 'SEE1', 'orientation' => 'sideways', 'status' => []]);

        static::assertSame(Orientation::Unknown, $record->orientation);
        static::assertSame(TiltClass::Unknown, $record->tilt);
        static::assertSame(UnitStatus::Operating, $record->status);
        static::assertSame(0.0, $record->grossKwp);
        static::assertNull($record->commissionedAt);
    }

    public function testMissingNumberIsRejected(): void
    {
        $this->expectException(InvalidRecordException::class);
        PvUnitRecord::fromArray(['grossKwp' => 5]);
    }

    public function testInvalidDateIsRejected(): void
    {
        $this->expectException(InvalidRecordException::class);
        StorageUnitRecord::fromArray(['mastrNumber' => 'SSE1', 'commissionedAt' => 'gestern']);
    }

    public function testStorageRecordRoundTrip(): void
    {
        $record = StorageUnitRecord::fromArray([
            'mastrNumber' => 'SEE900000000101',
            'usableKwh' => 10.2,
            'powerKw' => 5,
            'commissionedAt' => '2023-02-01T00:00:00',
            'status' => 'decommissioned',
            'linkedPvUnitNumber' => 'SEE900000000001',
        ]);

        static::assertSame(UnitStatus::Decommissioned, $record->status);
        static::assertFalse($record->status->counts());
        static::assertSame('2023-02-01', $record->toArray()['commissionedAt']);
        static::assertSame(StorageUnitRecord::fromArray($record->toArray())->toArray(), $record->toArray());
    }

    public function testReaderIntRoundsFloats(): void
    {
        $reader = new RecordReader(['a' => '3.6', 'b' => 'x', 'n' => 42]);
        static::assertSame('42', $reader->string('n'));
        static::assertSame(4, $reader->int('a'));
        static::assertNull($reader->int('b'));
        static::assertNull($reader->float('missing'));
    }
}
