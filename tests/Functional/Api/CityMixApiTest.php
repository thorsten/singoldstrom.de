<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Hydro\RiverFlowUpdater;
use App\Import\MastrImporter;

/**
 * City mix: installed capacity per kind of generation, small groups without capacity, solar with a live value.
 */
final class CityMixApiTest extends ApiTestCase
{
    /**
     * @return array<string, scalar|null>
     */
    private static function unit(string $number, string $carrier, float $netKw, string $status = 'operating'): array
    {
        return [
            'mastrNumber' => $number,
            'carrier' => $carrier,
            'grossKw' => $netKw + 5.0,
            'netKw' => $netKw,
            'commissionedAt' => '2015-03-01',
            'decommissionedAt' => null,
            'status' => $status,
            'postalCode' => '86830',
            'city' => 'Schwabmünchen',
            'latitude' => null,
            'longitude' => null,
            'operatorOrganisation' => false,
            'operatorName' => null,
        ];
    }

    /**
     * @param list<array<string, scalar|null>> $units
     */
    private static function importGeneration(array $units): void
    {
        /** @var array<string, mixed> $payload */
        $payload = json_decode(
            (string) file_get_contents(__DIR__ . '/../../Fixtures/mastr/mastr-schwabmuenchen.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $payload['generationUnits'] = $units;
        $importer = static::getContainer()->get(MastrImporter::class);
        static::assertInstanceOf(MastrImporter::class, $importer);
        static::assertTrue(MastrImporter::isSuccess($importer->import($payload)));
    }

    /**
     * Three natural gas units and one biomass unit in operation, one decommissioned gas unit.
     *
     * @return list<array<string, scalar|null>>
     */
    private static function thermalUnits(): array
    {
        return [
            self::unit('SEE900000000502', 'natural_gas', 580.0),
            self::unit('SEE900000000503', 'natural_gas', 4.7),
            self::unit('SEE900000000504', 'natural_gas', 35.0),
            self::unit('SEE900000000501', 'biomass', 50.0),
            self::unit('SEE900000000505', 'other_gas', 48.0, 'decommissioned'),
        ];
    }

    /**
     * @param array<string, mixed> $mix
     *
     * @return array<string, array<string, mixed>>
     */
    private static function byKey(array $mix): array
    {
        static::assertIsArray($mix['groups']);
        $groups = [];
        foreach ($mix['groups'] as $group) {
            static::assertIsArray($group);
            $key = $group['key'] ?? null;
            static::assertIsString($key);
            /** @var array<string, mixed> $group */
            $groups[$key] = $group;
        }

        return $groups;
    }

    public function testGroupsInFixedOrderWithCapacityAndShare(): void
    {
        $this->world();
        self::importGeneration(self::thermalUnits());
        $mix = $this->get('/api/mix');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=900, public');
        $groups = self::byKey($mix);
        static::assertSame(['solar', 'hydro', 'chp-renewable', 'chp-fossil'], array_keys($groups));
        static::assertSame('Sonne', $groups['solar']['label']);
        static::assertSame(5, $groups['solar']['units']);
        static::assertSame(780.8, $groups['solar']['kw']);
        static::assertSame('Kraft-Wärme-Kopplung (Erdgas)', $groups['chp-fossil']['label']);
        static::assertSame(619.7, $groups['chp-fossil']['kw']);
        static::assertSame('Kraft-Wärme-Kopplung (Biomasse, Biogas, Klärgas)', $groups['chp-renewable']['label']);
        // One private biomass unit: its capacity would point at a single operator
        static::assertNull($groups['chp-renewable']['kw']);
        // 780.76 kW solar + 619.7 kW natural gas; hydropower has too few units to count
        static::assertSame(1400.5, $mix['totalKw']);
        static::assertSame(0.558, $groups['solar']['share']);
        static::assertSame(0.442, $groups['chp-fossil']['share']);
        static::assertSame(3, $mix['minGroup']);
        static::assertSame('2026-12-17T12:00:00+01:00', $mix['asOf']);
    }

    public function testSharesSumToOne(): void
    {
        $this->world();
        self::importGeneration([
            ...self::thermalUnits(),
            self::unit('SEE900000000601', 'wind', 2000.0),
            self::unit('SEE900000000602', 'wind', 2000.0),
            self::unit('SEE900000000603', 'wind', 3000.0),
        ]);
        $groups = self::byKey($this->get('/api/mix'));

        static::assertSame(['solar', 'hydro', 'wind', 'chp-renewable', 'chp-fossil'], array_keys($groups));
        static::assertSame('Wind', $groups['wind']['label']);
        static::assertSame(7000.0, $groups['wind']['kw']);
        $sum = 0.0;
        foreach ($groups as $group) {
            $sum += is_float($group['share']) ? $group['share'] : 0.0;
        }
        static::assertEqualsWithDelta(1.0, $sum, 0.002);
    }

    public function testSmallGroupsShowOnlyTheirCount(): void
    {
        $this->world();
        self::importGeneration([self::unit('SEE900000000601', 'wind', 2000.0)]);
        $mix = $this->get('/api/mix');
        $groups = self::byKey($mix);

        // Two hydropower units and one wind turbine: the capacity would point at single operators
        static::assertSame(
            [
                'key' => 'hydro',
                'label' => 'Wasserkraft',
                'renewable' => true,
                'units' => 2,
                'kw' => null,
                'share' => null,
            ],
            $groups['hydro'],
        );
        static::assertSame(
            ['key' => 'wind', 'label' => 'Wind', 'renewable' => true, 'units' => 1, 'kw' => null, 'share' => null],
            $groups['wind'],
        );
        static::assertSame(780.8, $mix['totalKw']);
        static::assertSame(1.0, $groups['solar']['share']);
        static::assertStringNotContainsString('2000', (string) $this->client->getResponse()->getContent());
    }

    /**
     * A unit of an organisation with coordinates is a point on the plant map with its capacity.
     *
     * @return array<string, scalar|null>
     */
    private static function shownUnit(string $number, float $netKw): array
    {
        return [
            ...self::unit($number, 'natural_gas', $netKw),
            'grossKw' => $netKw,
            'latitude' => 48.18,
            'longitude' => 10.76,
            'operatorOrganisation' => true,
            'operatorName' => 'Wärme GmbH',
        ];
    }

    public function testCapacityIsHiddenWhenTheMapWouldRevealTheRest(): void
    {
        $this->world();
        self::importGeneration([
            self::shownUnit('SEE900000000701', 100.0),
            self::shownUnit('SEE900000000702', 200.0),
            self::shownUnit('SEE900000000703', 300.0),
            self::unit('SEE900000000704', 'natural_gas', 77.0),
        ]);
        $mix = $this->get('/api/mix');
        $thermal = self::byKey($mix)['chp-fossil'];
        $shown = 0.0;
        $features = $this->get('/api/plants')['features'];
        static::assertIsArray($features);
        foreach ($features as $feature) {
            static::assertIsArray($feature);
            static::assertIsArray($feature['properties']);
            static::assertIsFloat($feature['properties']['kw']);
            $shown += 'thermal' === $feature['properties']['kind'] ? $feature['properties']['kw'] : 0.0;
        }

        // Total minus the three points on the map would be the capacity of the one private unit
        static::assertSame(600.0, $shown);
        static::assertSame(4, $thermal['units']);
        static::assertNull($thermal['kw']);
        static::assertNull($thermal['share']);
        static::assertSame(780.8, $mix['totalKw']);
    }

    public function testCapacityIsShownWhenEveryUnitIsOnTheMap(): void
    {
        $this->world();
        self::importGeneration([
            self::shownUnit('SEE900000000701', 100.0),
            self::shownUnit('SEE900000000702', 200.0),
            self::shownUnit('SEE900000000703', 300.0),
        ]);

        static::assertSame(600.0, self::byKey($this->get('/api/mix'))['chp-fossil']['kw']);
    }

    public function testCapacityOfASmallGroupIsShownWhenEveryUnitIsOnTheMap(): void
    {
        $this->world();
        self::importGeneration([[
            ...self::shownUnit('SEE900000000701', 50.0),
            'carrier' => 'biomass',
            'fuel' => 'Klärgas',
        ]]);
        $mix = $this->get('/api/mix');
        $group = self::byKey($mix)['chp-renewable'];

        // A single unit, but a point on the plant map with its capacity anyway
        static::assertSame(1, $group['units']);
        static::assertSame(50.0, $group['kw']);
        static::assertSame([['key' => 'biomass', 'label' => 'Klärgas', 'units' => 1]], $group['fuels']);
        static::assertSame(830.8, $mix['totalKw']);
    }

    public function testFuelsNeverCarryPower(): void
    {
        $this->world();
        self::importGeneration([...self::thermalUnits(), self::unit('SEE900000000507', 'other', 20.0)]);
        $groups = self::byKey($this->get('/api/mix'));

        static::assertSame(
            [
                ['key' => 'natural_gas', 'label' => 'Erdgas', 'units' => 3],
                ['key' => 'other', 'label' => 'Sonstige', 'units' => 1],
            ],
            $groups['chp-fossil']['fuels'],
        );
        static::assertSame(
            [['key' => 'biomass', 'label' => 'Biomasse', 'units' => 1]],
            $groups['chp-renewable']['fuels'],
        );
    }

    public function testDecommissionedUnitsDoNotCount(): void
    {
        $this->world();
        self::importGeneration(self::thermalUnits());
        $groups = self::byKey($this->get('/api/mix'));

        static::assertSame(3, $groups['chp-fossil']['units']);
        static::assertSame(1, $groups['chp-renewable']['units']);
        static::assertStringNotContainsString('other_gas', (string) $this->client->getResponse()->getContent());
    }

    public function testAnswersWithoutGenerationUnits(): void
    {
        $this->world();
        $mix = $this->get('/api/mix');

        static::assertSame(['solar', 'hydro'], array_keys(self::byKey($mix)));
        static::assertSame(780.8, $mix['totalKw']);
    }

    public function testSolarCarriesTheCurrentEstimate(): void
    {
        $this->world();
        $mix = $this->get('/api/mix');
        $summary = $this->get('/api/summary');

        static::assertIsArray($summary['live']);
        static::assertIsFloat($mix['solarNowKw']);
        static::assertGreaterThan(0.0, $mix['solarNowKw']);
        static::assertSame($summary['live']['currentKw'], $mix['solarNowKw']);
        static::assertSame(round($mix['solarNowKw'] / 780.76, 3), $mix['solarNowShareOfCapacity']);
    }

    public function testNoLiveValueWithoutEstimates(): void
    {
        $this->world(withEstimates: false);
        $mix = $this->get('/api/mix');

        static::assertNull($mix['solarNowKw']);
        static::assertNull($mix['solarNowShareOfCapacity']);
    }

    public function testAnswersWithoutAnyImport(): void
    {
        static::mockTime(self::NOW);
        $this->client = static::createClient();
        $mix = $this->get('/api/mix');

        static::assertSame([], $mix['groups']);
        static::assertSame(0.0, $mix['totalKw']);
        static::assertNull($mix['asOf']);
    }

    public function testHydropowerHasALiveValueOnceTheGaugesAreStored(): void
    {
        $this->world();
        static::assertNull($this->get('/api/mix')['hydroNowKw']);

        $updater = static::getContainer()->get(RiverFlowUpdater::class);
        static::assertInstanceOf(RiverFlowUpdater::class, $updater);
        // world() ran the irradiance updater, not the cron: the gauges are still empty
        $updater->updateIfDue();

        // 150 kW × 5 ÷ 10
        static::assertSame(75.0, $this->get('/api/mix')['hydroNowKw']);
    }
}
