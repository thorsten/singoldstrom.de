<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Import\MastrImporter;

/**
 * The energy carrier decides, not the kind of plant: fossil combined heat and power is shown in the city mix with its
 * installed capacity, but never enters live values, the self-sufficiency share, avoided CO₂ or records. Combined heat
 * and power with a renewable carrier counts as renewable. An unknown or missing carrier never counts as renewable.
 */
final class RenewableRuleApiTest extends ApiTestCase
{
    /** Endpoints whose figures count renewable generation only */
    private const array RENEWABLE_ONLY = ['/api/summary', '/api/now', '/api/records', '/api/generation'];

    /**
     * A unit of an organisation above 30 kW: a point on the plant map.
     *
     * @return array<string, scalar|null>
     */
    private static function unit(string $number, ?string $carrier, float $kw, ?string $fuel = null): array
    {
        $unit = [
            'mastrNumber' => $number,
            'carrier' => $carrier,
            'grossKw' => $kw,
            'netKw' => $kw,
            'commissionedAt' => '2019-05-16',
            'decommissionedAt' => null,
            'status' => 'operating',
            'postalCode' => '86830',
            'city' => 'Schwabmünchen',
            'latitude' => 48.18,
            'longitude' => 10.76,
            'operatorOrganisation' => true,
            'operatorName' => 'Stadt Musterstadt',
            'fuel' => $fuel,
            'municipal' => true,
            'municipalName' => 'BHKW ' . $number,
        ];
        if (null === $carrier) {
            unset($unit['carrier']);
        }

        return $unit;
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
     * @return array<string, array<string, mixed>>
     */
    private function mixGroups(): array
    {
        $groups = [];
        $mix = $this->get('/api/mix');
        static::assertIsArray($mix['groups']);
        foreach ($mix['groups'] as $group) {
            static::assertIsArray($group);
            $key = $group['key'] ?? null;
            static::assertIsString($key);
            /** @var array<string, mixed> $group */
            $groups[$key] = $group;
        }

        return $groups;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function renewableOnlyFigures(): array
    {
        $answers = [];
        foreach (self::RENEWABLE_ONLY as $url) {
            $answers[$url] = $this->get($url);
        }

        return $answers;
    }

    public function testNaturalGasChpIsInTheMixButNotInTheSelfSufficiencyShare(): void
    {
        $this->world();
        $before = $this->renewableOnlyFigures();
        $summary = $before['/api/summary'];
        static::assertIsArray($summary['consumption']);
        static::assertIsFloat($summary['consumption']['shareNow']);
        static::assertIsFloat($summary['consumption']['shareToday']);

        self::importGeneration([
            self::unit('SEE900000000801', 'natural_gas', 1999.0),
            self::unit('SEE900000000802', 'natural_gas', 600.0),
        ]);

        // Live value, self-sufficiency share (now and today), avoided CO₂ and records: unchanged to the last digit
        static::assertSame($before, $this->renewableOnlyFigures());

        $mix = $this->get('/api/mix');
        $group = $this->mixGroups()['chp-fossil'];
        static::assertSame('Kraft-Wärme-Kopplung (Erdgas)', $group['label']);
        static::assertFalse($group['renewable']);
        static::assertSame(2, $group['units']);
        static::assertSame(2599.0, $group['kw']);
        static::assertSame([['key' => 'natural_gas', 'label' => 'Erdgas', 'units' => 2]], $group['fuels']);
        // Installed capacity only: 780.76 kW solar are renewable, the 2,599 kW are not
        static::assertSame(3379.8, $mix['totalKw']);
        static::assertSame(780.8, $mix['renewableKw']);
        static::assertSame(0.231, $mix['renewableShare']);
        static::assertArrayNotHasKey('chp-renewable', $this->mixGroups());
    }

    public function testSewageGasAndBiogasChpCountAsRenewable(): void
    {
        $this->world();
        self::importGeneration([
            self::unit('SEE900000000811', 'biomass', 50.0, 'Klärgas'),
            self::unit('SEE900000000812', 'biomass', 250.0, 'Biogas'),
        ]);
        $mix = $this->get('/api/mix');
        $group = $this->mixGroups()['chp-renewable'];

        static::assertTrue($group['renewable']);
        static::assertSame(300.0, $group['kw']);
        static::assertSame(
            [
                ['key' => 'biomass', 'label' => 'Biogas', 'units' => 1],
                ['key' => 'biomass', 'label' => 'Klärgas', 'units' => 1],
            ],
            $group['fuels'],
        );
        static::assertSame(1080.8, $mix['renewableKw']);
        static::assertSame(1.0, $mix['renewableShare']);
        static::assertArrayNotHasKey('chp-fossil', $this->mixGroups());

        // On the plant map in the renewable layer, with the fuel
        $kinds = [];
        $features = $this->get('/api/plants')['features'];
        static::assertIsArray($features);
        foreach ($features as $feature) {
            static::assertIsArray($feature);
            static::assertIsArray($feature['properties']);
            if (in_array($feature['id'], ['SEE900000000811', 'SEE900000000812'], true)) {
                $kinds[] = [
                    $feature['properties']['kind'],
                    $feature['properties']['fuel'],
                    $feature['properties']['renewable'],
                ];
            }
        }
        static::assertSame(
            [
                ['biomass', 'Biogas',  true],
                ['biomass', 'Klärgas', true],
            ],
            $kinds,
        );
    }

    public function testUnknownOrMissingCarrierNeverCountsAsRenewable(): void
    {
        $this->world();
        $before = $this->renewableOnlyFigures();
        self::importGeneration([
            self::unit('SEE900000000821', 'other_gas', 100.0),
            self::unit('SEE900000000822', null, 200.0),
            self::unit('SEE900000000823', 'something_new', 300.0),
        ]);
        $mix = $this->get('/api/mix');
        $groups = $this->mixGroups();

        static::assertSame($before, $this->renewableOnlyFigures());
        static::assertArrayNotHasKey('chp-renewable', $groups);
        static::assertFalse($groups['chp-fossil']['renewable']);
        static::assertSame(3, $groups['chp-fossil']['units']);
        static::assertSame(
            [
                ['key' => 'other', 'label' => 'Sonstige', 'units' => 2],
                ['key' => 'other_gas', 'label' => 'andere Gase', 'units' => 1],
            ],
            $groups['chp-fossil']['fuels'],
        );
        static::assertSame(780.8, $mix['renewableKw']);

        $features = $this->get('/api/plants')['features'];
        static::assertIsArray($features);
        foreach ($features as $feature) {
            static::assertIsArray($feature);
            static::assertIsArray($feature['properties']);
            if (str_starts_with((string) $feature['id'], 'SEE90000000082')) {
                static::assertSame('thermal', $feature['properties']['kind']);
                static::assertFalse($feature['properties']['renewable']);
            }
        }
    }

    public function testMunicipalChpUnitsAppearWithTheirCarrier(): void
    {
        $this->world(withEstimates: false);
        self::importGeneration([
            self::unit('SEE900000000831', 'natural_gas', 100.0, 'Erdgas, Erdölgas'),
            self::unit('SEE900000000832', 'biomass', 50.0, 'Klärgas'),
            [...self::unit('SEE900000000833', 'natural_gas', 49.2), 'status' => 'decommissioned'],
            [...self::unit('SEE900000000834', 'natural_gas', 600.0), 'municipal' => false, 'municipalName' => null],
        ]);
        $data = $this->get('/api/municipal');

        static::assertSame(
            [
                [
                    'name' => 'BHKW SEE900000000831',
                    'kw' => 100.0,
                    'commissionedYear' => 2019,
                    'fuel' => 'Erdgas',
                    'renewable' => false,
                ],
                [
                    'name' => 'BHKW SEE900000000832',
                    'kw' => 50.0,
                    'commissionedYear' => 2019,
                    'fuel' => 'Klärgas',
                    'renewable' => true,
                ],
            ],
            $data['generationUnits'],
        );
        // Solar totals and yield estimate stay solar only
        static::assertSame(['count' => 1, 'kwp' => 749.5, 'estimatedAnnualKwh' => 712_030.0], $data['totals']);
    }
}
