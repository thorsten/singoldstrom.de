<?php

declare(strict_types=1);

namespace App\Tests\Unit\Plants;

use App\Plants\PlantKind;
use App\Plants\PlantVisibility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PlantVisibilityTest extends TestCase
{
    private static function rule(bool $showOrganisations = true): PlantVisibility
    {
        return new PlantVisibility(
            ['pv-ground', 'hydro', 'storage'],
            $showOrganisations,
            ['Herr Mustermann', 'BEISPIEL'],
        );
    }

    /**
     * @return iterable<string, array{PlantKind, bool, bool, ?float, bool, bool}>
     */
    public static function cases(): iterable
    {
        // kind, organisation, operating, latitude (longitude alike), expected point, expected name
        yield 'private 35 kW roof: no point, only the aggregate' => [
            PlantKind::PvRoof,
            false,
            true,
            48.17,
            false,
            false,
        ];
        yield 'commercial roof 120 kW: point with operator name' => [PlantKind::PvRoof, true, true, 48.17, true, true];
        yield 'private ground-mounted: point without name' => [PlantKind::PvGround, false, true, 48.17, true, false];
        yield 'private battery storage: point without name' => [PlantKind::Storage, false, true, 48.17, true, false];
        yield 'company battery storage: point with name' => [PlantKind::Storage, true, true, 48.17, true, true];
        yield 'private hydropower: point without name' => [PlantKind::Hydro, false, true, 48.17, true, false];
        yield 'company hydropower: point with name' => [PlantKind::Hydro, true, true, 48.17, true, true];
        yield 'up to 30 kW without coordinates: never a point' => [PlantKind::PvRoof, true, true, null, false, false];
        yield 'ground-mounted without coordinates: no point' => [PlantKind::PvGround, false, true, null, false, false];
        yield 'not operating: no point' => [PlantKind::PvRoof, true, false, 48.17, false, false];
    }

    #[DataProvider('cases')]
    public function testDecides(
        PlantKind $kind,
        bool $organisation,
        bool $operating,
        ?float $latitude,
        bool $point,
        bool $name,
    ): void {
        $decision = self::rule()
            ->decide($kind, $organisation, $operating, $latitude, null === $latitude ? null : 10.76);

        static::assertSame($point, $decision->point);
        static::assertSame($name, $decision->showName);
        // Operating units that are no point end up in the aggregate, the rest nowhere
        static::assertSame($operating && !$point, $decision->aggregated);
    }

    public function testLatitudeWithoutLongitudeIsNoPoint(): void
    {
        static::assertFalse(self::rule()->decide(PlantKind::Hydro, true, true, 48.17, null)->point);
    }

    public function testOrganisationsCanBeSwitchedOffInTheConfig(): void
    {
        $rule = self::rule(showOrganisations: false);

        static::assertFalse($rule->decide(PlantKind::PvRoof, true, true, 48.17, 10.76)->point);
        static::assertTrue($rule->decide(PlantKind::Hydro, true, true, 48.17, 10.76)->point);
        static::assertTrue($rule->decide(PlantKind::Hydro, true, true, 48.17, 10.76)->showName);
    }

    public function testUnknownKindsInTheConfigAreIgnored(): void
    {
        $rule = new PlantVisibility(['wind', 'hydro'], true, []);

        static::assertFalse($rule->decide(PlantKind::PvGround, false, true, 48.17, 10.76)->point);
        static::assertTrue($rule->decide(PlantKind::Hydro, false, true, 48.17, 10.76)->point);
    }

    public function testExcludedOperatorsOnlyCountInTheAggregate(): void
    {
        $rule = self::rule();

        // Company names that contain names of persons (configured by the operator of this site), case-insensitive
        foreach (['Beispiel Sport GmbH Herr Mustermann', 'Erika Muster und Max Beispiel'] as $name) {
            foreach ([PlantKind::PvRoof, PlantKind::Storage, PlantKind::Hydro] as $kind) {
                $decision = $rule->decide($kind, true, true, 48.17, 10.76, $name);
                static::assertFalse($decision->point, $name);
                static::assertFalse($decision->showName, $name);
                static::assertTrue($decision->aggregated, $name);
            }
        }
        static::assertTrue($rule->decide(PlantKind::PvRoof, true, true, 48.17, 10.76, 'Muster+CO GmbH')->point);
    }
}
