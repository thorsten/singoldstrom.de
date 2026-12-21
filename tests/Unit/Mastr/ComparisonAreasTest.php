<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mastr;

use App\Mastr\ComparisonAreas;
use PHPUnit\Framework\TestCase;

final class ComparisonAreasTest extends TestCase
{
    public const array AREAS = [
        ['key' => '09772200', 'name' => 'Schwabmünchen', 'population' => 10000, 'own' => true],
        ['key' => '09772125', 'name' => 'Bobingen', 'population' => 20000],
        ['key' => '09772163', 'name' => 'Königsbrunn', 'population' => 30000],
        ['key' => '09772', 'name' => 'Landkreis Augsburg', 'population' => 250000],
    ];

    public function testAMunicipalityAlsoCountsForItsDistrict(): void
    {
        $areas = new ComparisonAreas(self::AREAS);

        static::assertSame(['09772200', '09772'], $areas->matching('09772200'));
        static::assertSame(['09772125', '09772'], $areas->matching('09772125'));
        static::assertSame(['09772'], $areas->matching('09772999'));
    }

    public function testOtherDistrictsAndMissingKeysMatchNothing(): void
    {
        $areas = new ComparisonAreas(self::AREAS);

        static::assertSame([], $areas->matching('09771111'));
        // Not a prefix match in the middle of the key
        static::assertSame([], $areas->matching('10977212'));
        static::assertSame([], $areas->matching(null));
        static::assertSame([], $areas->matching(''));
        // A municipality key must match completely
        static::assertSame(['09772'], $areas->matching('097722001'));
    }

    public function testCheapCheckOnTheRawXml(): void
    {
        $areas = new ComparisonAreas(self::AREAS);

        static::assertTrue($areas->mightMatch('<Gemeindeschluessel>09772130</Gemeindeschluessel>'));
        static::assertFalse($areas->mightMatch('<Gemeindeschluessel>09771111</Gemeindeschluessel>'));
    }

    public function testNormalisesTheConfig(): void
    {
        $areas = new ComparisonAreas(self::AREAS);

        static::assertSame(['09772200', '09772125', '09772163', '09772'], $areas->keys());
        static::assertSame(
            ['key' => '09772125', 'name' => 'Bobingen', 'population' => 20000, 'own' => false, 'district' => false],
            $areas->all()[1],
        );
        static::assertTrue($areas->all()[0]['own']);
    }

    public function testAKeyOfFiveDigitsIsADistrict(): void
    {
        $areas = new ComparisonAreas(self::AREAS);

        static::assertSame([false, false, false, true], array_column($areas->all(), 'district'));
    }

    public function testWithoutAreasNothingMatches(): void
    {
        $areas = new ComparisonAreas([]);

        static::assertSame([], $areas->keys());
        static::assertSame([], $areas->matching('09772200'));
        static::assertFalse($areas->mightMatch('<Gemeindeschluessel>09772200</Gemeindeschluessel>'));
    }
}
