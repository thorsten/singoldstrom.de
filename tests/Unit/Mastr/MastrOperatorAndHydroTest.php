<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mastr;

use App\Enum\UnitStatus;
use App\Mastr\HydroUnitRecord;
use PHPUnit\Framework\TestCase;

final class MastrOperatorAndHydroTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/mastr';

    public function testCarriesTheOperatorTypeAndOnlyNamesOfOrganisations(): void
    {
        // Fixture catalog: 518 = Organisation, 517 = Natürliche Person
        $result = MastrExtractorTest::extractor()->extract(self::FIXTURES);
        $pv = [];
        foreach ($result->pvUnits as $unit) {
            $pv[$unit->mastrNumber] = $unit;
        }
        $storage = [];
        foreach ($result->storageUnits as $unit) {
            $storage[$unit->mastrNumber] = $unit;
        }

        static::assertTrue($pv['SEE900000000001']->operator->organisation);
        static::assertSame('Fiktive Solar GmbH', $pv['SEE900000000001']->operator->name);
        static::assertTrue($pv['SEE900000000003']->operator->organisation);
        static::assertSame('Stadt Musterstadt', $pv['SEE900000000003']->operator->name);
        static::assertFalse($pv['SEE900000000004']->operator->organisation);
        static::assertNull($pv['SEE900000000004']->operator->name);
        // Storage without operator number: counts as natural person
        static::assertFalse($storage['SEE900000000101']->operator->organisation);
        static::assertTrue($storage['SEE900000000105']->operator->organisation);
        static::assertFalse($storage['SEE900000000106']->operator->organisation);
        static::assertNull($storage['SEE900000000106']->operator->name);
        static::assertSame(2, $result->stats['operatorsOrganisation']);
    }

    public function testExcludedOperatorsCountAsNaturalPersonsWithoutName(): void
    {
        $result = MastrExtractorTest::extractor(excludedOperators: ['ABR900000000999'])->extract(self::FIXTURES);
        $pv = [];
        foreach ($result->pvUnits as $unit) {
            $pv[$unit->mastrNumber] = $unit;
        }

        static::assertFalse($pv['SEE900000000001']->operator->organisation);
        static::assertNull($pv['SEE900000000001']->operator->name);
        // Other organisations keep their name
        static::assertTrue($pv['SEE900000000003']->operator->organisation);
        static::assertSame('Stadt Musterstadt', $pv['SEE900000000003']->operator->name);
        static::assertSame(1, $result->stats['operatorsExcluded']);
        static::assertSame(1, $result->stats['operatorsOrganisation']);
    }

    public function testExtractsHydroUnitsOfTheMunicipality(): void
    {
        $result = MastrExtractorTest::extractor()->extract(self::FIXTURES);
        $hydro = [];
        foreach ($result->hydroUnits as $unit) {
            $hydro[$unit->mastrNumber] = $unit;
        }

        static::assertSame(['SEE900000000201', 'SEE900000000202'], array_keys($hydro));
        $mill = $hydro['SEE900000000201'];
        static::assertInstanceOf(HydroUnitRecord::class, $mill);
        static::assertSame(160.0, $mill->grossKw);
        static::assertSame(150.0, $mill->netKw);
        static::assertSame('1952-06-01', $mill->commissionedAt?->format('Y-m-d'));
        static::assertSame(UnitStatus::Operating, $mill->status);
        static::assertSame(48.1801, $mill->latitude);
        static::assertTrue($mill->operator->organisation);
        static::assertSame('Stadt Musterstadt', $mill->operator->name);
        $private = $hydro['SEE900000000202'];
        static::assertNull($private->latitude);
        static::assertFalse($private->operator->organisation);
        static::assertSame(2, $result->stats['hydroMatched']);

        $json = json_encode($result->toArray([]), JSON_THROW_ON_ERROR);
        static::assertStringNotContainsString('Fiktive Mühle', $json);
        static::assertStringNotContainsString('Mühlstraße', $json);
    }
}
