<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mastr;

use App\Enum\EnergyCarrier;
use App\Enum\UnitStatus;
use App\Mastr\CatalogMapper;
use App\Mastr\GenerationUnitRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GenerationUnitExtractorTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/mastr';

    /**
     * @return array<string, GenerationUnitRecord>
     */
    private static function units(): array
    {
        $units = [];
        foreach (MastrExtractorTest::extractor()->extract(self::FIXTURES)->generationUnits as $unit) {
            $units[$unit->mastrNumber] = $unit;
        }

        return $units;
    }

    public function testExtractsBiomassAndCombustionUnitsOfTheMunicipality(): void
    {
        $result = MastrExtractorTest::extractor()->extract(self::FIXTURES);
        $units = self::units();

        // SEE…506 belongs to another municipality
        static::assertSame(
            ['SEE900000000501', 'SEE900000000502', 'SEE900000000503', 'SEE900000000504', 'SEE900000000505'],
            array_keys($units),
        );
        static::assertSame(5, $result->stats['generationMatched']);
        static::assertSame(EnergyCarrier::Biomass, $units['SEE900000000501']->carrier);
        static::assertSame(EnergyCarrier::NaturalGas, $units['SEE900000000502']->carrier);
        static::assertSame(EnergyCarrier::OtherGas, $units['SEE900000000505']->carrier);
        static::assertSame(600.0, $units['SEE900000000502']->grossKw);
        static::assertSame(600.0, $units['SEE900000000502']->netKw);
        static::assertSame('2015-03-01', $units['SEE900000000502']->commissionedAt?->format('Y-m-d'));
        static::assertSame(UnitStatus::Decommissioned, $units['SEE900000000505']->status);
        static::assertSame('2024-01-31', $units['SEE900000000505']->decommissionedAt?->format('Y-m-d'));
    }

    public function testCoordinatesOnlyFromThePublicCapacityOn(): void
    {
        $units = self::units();

        static::assertSame(48.1934, $units['SEE900000000502']->latitude);
        static::assertSame(10.76, $units['SEE900000000502']->longitude);
        static::assertSame(48.2009, $units['SEE900000000501']->latitude);
        // 4.7 kW: below the limit of the register, even if the file carried coordinates
        static::assertNull($units['SEE900000000503']->latitude);
        static::assertNull($units['SEE900000000503']->longitude);
    }

    public function testNamesOnlyOrganisationsAndNeverStreetOrUnitName(): void
    {
        $result = MastrExtractorTest::extractor()->extract(self::FIXTURES);
        $units = self::units();

        static::assertTrue($units['SEE900000000502']->operator->organisation);
        static::assertSame('Stadt Musterstadt', $units['SEE900000000502']->operator->name);
        static::assertFalse($units['SEE900000000504']->operator->organisation);
        static::assertNull($units['SEE900000000504']->operator->name);

        $json = json_encode($result->toArray([]), JSON_THROW_ON_ERROR);
        static::assertStringNotContainsString('Fiktives BHKW', $json);
        static::assertStringNotContainsString('Werkweg', $json);
        static::assertStringNotContainsString('ABR9', $json);
    }

    public function testRecordSurvivesTheRoundTripThroughJson(): void
    {
        $unit = self::units()['SEE900000000502'];

        static::assertEquals($unit, GenerationUnitRecord::fromArray($unit->toArray()));
    }

    /**
     * @return iterable<string, array{?string, EnergyCarrier}>
     */
    public static function carriers(): iterable
    {
        yield 'biomass label' => ['Biomasse', EnergyCarrier::Biomass];
        yield 'natural gas label' => ['Erdgas', EnergyCarrier::NaturalGas];
        yield 'other gases label' => ['andere Gase', EnergyCarrier::OtherGas];
        yield 'mine gas label' => ['Grubengas', EnergyCarrier::OtherGas];
        yield 'wind label' => ['Wind', EnergyCarrier::Wind];
        yield 'biomass id' => ['2493', EnergyCarrier::Biomass];
        yield 'natural gas id' => ['2410', EnergyCarrier::NaturalGas];
        yield 'other gases id' => ['2411', EnergyCarrier::OtherGas];
        yield 'wind id' => ['2497', EnergyCarrier::Wind];
        yield 'oil' => ['Mineralölprodukte', EnergyCarrier::Other];
        yield 'unknown id' => ['12345', EnergyCarrier::Other];
        yield 'missing' => [null, EnergyCarrier::Other];
    }

    #[DataProvider('carriers')]
    public function testCarrier(?string $value, EnergyCarrier $expected): void
    {
        static::assertSame($expected, new CatalogMapper()->carrier($value));
    }
}
