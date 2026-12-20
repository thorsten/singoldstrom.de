<?php

declare(strict_types=1);

namespace App\Tests\Functional\Plants;

use App\Import\MastrImporter;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PlantsApiTest extends WebTestCase
{
    private KernelBrowser $client;

    /**
     * Fixture plus the cases of the display rule: commercial roof 120 kW, private roof 35 kW and private
     * ground-mounted plant with coordinates, private storage with coordinates, company roof 20 kW without coordinates.
     */
    private function world(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        /** @var array<string, mixed> $payload */
        $payload = json_decode(
            (string) file_get_contents(__DIR__ . '/../../Fixtures/mastr/mastr-schwabmuenchen.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $unit = static fn(string $number, float $kwp, string $location, bool $organisation, ?float $lat): array => [
            'mastrNumber' => $number,
            'grossKwp' => $kwp,
            'commissionedAt' => '2022-05-01',
            'status' => 'operating',
            'location' => $location,
            'usage' => 'commercial',
            'postalCode' => '86830',
            'city' => 'Schwabmünchen',
            'municipalityKey' => '09772200',
            'latitude' => $lat,
            'longitude' => null === $lat ? null : 10.76,
            'operatorOrganisation' => $organisation,
            'operatorName' => $organisation ? 'Fiktiv Logistik GmbH' : null,
        ];
        static::assertIsArray($payload['pvUnits']);
        $payload['pvUnits'][] = $unit('SEE900000000301', 120.0, 'building', true, 48.171);
        $payload['pvUnits'][] = $unit('SEE900000000302', 35.0, 'building', false, 48.172);
        $payload['pvUnits'][] = $unit('SEE900000000303', 400.0, 'ground', false, 48.173);
        $payload['pvUnits'][] = $unit('SEE900000000304', 20.0, 'building', true, null);
        static::assertIsArray($payload['storageUnits']);
        static::assertIsArray($payload['storageUnits'][1]);
        $payload['storageUnits'][1] = [...$payload['storageUnits'][1], 'latitude' => 48.174, 'longitude' => 10.77];

        $generation = static fn(
            string $number,
            string $carrier,
            float $kw,
            bool $organisation,
            ?float $lat,
            string $status = 'operating',
        ): array => [
            'mastrNumber' => $number,
            'carrier' => $carrier,
            'grossKw' => $kw,
            'netKw' => $kw,
            'commissionedAt' => '2015-03-01',
            'decommissionedAt' => null,
            'status' => $status,
            'postalCode' => '86830',
            'city' => 'Schwabmünchen',
            'latitude' => $lat,
            'longitude' => null === $lat ? null : 10.78,
            'operatorOrganisation' => $organisation,
            'operatorName' => $organisation ? 'Fiktiv Wärme GmbH' : null,
        ];
        // Organisation with coordinates: points. Private units (even with coordinates) and 506 (decommissioned): none.
        $payload['generationUnits'] = [
            $generation('SEE900000000501', 'biomass', 50.0, true, 48.181),
            $generation('SEE900000000502', 'natural_gas', 600.0, true, 48.182),
            $generation('SEE900000000503', 'natural_gas', 4.7, false, null),
            $generation('SEE900000000504', 'natural_gas', 35.0, false, 48.183),
            $generation('SEE900000000505', 'other_gas', 48.0, false, null),
            $generation('SEE900000000506', 'natural_gas', 900.0, true, 48.184, 'decommissioned'),
            $generation('SEE900000000601', 'wind', 2000.0, true, 48.185),
        ];

        $importer = static::getContainer()->get(MastrImporter::class);
        static::assertInstanceOf(MastrImporter::class, $importer);
        static::assertTrue(MastrImporter::isSuccess($importer->import($payload, skipPlausibilityCheck: true)));
    }

    /**
     * @return array<string, mixed>
     */
    private function plants(): array
    {
        $this->client->request('GET', '/api/plants');
        static::assertResponseIsSuccessful();

        /** @var array<string, mixed> */
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, array<string, mixed>>
     */
    private static function byId(array $data): array
    {
        static::assertIsArray($data['features']);
        $byId = [];
        foreach ($data['features'] as $feature) {
            static::assertIsArray($feature);
            $id = $feature['id'] ?? null;
            static::assertIsString($id);
            /** @var array<string, mixed> $feature */
            $byId[$id] = $feature;
        }

        return $byId;
    }

    public function testOnlyPointsAllowedByTheRule(): void
    {
        $this->world();
        $data = $this->plants();

        static::assertResponseHeaderSame('Content-Type', 'application/geo+json');
        static::assertResponseHeaderSame('Cache-Control', 'max-age=3600, public');
        static::assertSame('FeatureCollection', $data['type']);
        $byId = self::byId($data);
        $ids = array_keys($byId);
        sort($ids);
        static::assertSame(
            [
                'SEE900000000003',
                'SEE900000000102',
                'SEE900000000201',
                'SEE900000000301',
                'SEE900000000303',
                'SEE900000000501',
                'SEE900000000502',
                'SEE900000000601',
            ],
            $ids,
        );
    }

    public function testFeaturesCarryOnlyAllowedFields(): void
    {
        $this->world();
        $data = $this->plants();
        $byId = self::byId($data);

        $roof = $byId['SEE900000000301'];
        static::assertSame(['type' => 'Point', 'coordinates' => [10.76, 48.171]], $roof['geometry']);
        static::assertSame(
            [
                'kind' => 'pv-roof',
                'kw' => 120.0,
                'kwh' => null,
                'commissioned' => '2022-05',
                'name' => 'Fiktiv Logistik GmbH',
                'municipal' => false,
                'fuel' => null,
                'renewable' => true,
            ],
            $roof['properties'],
        );
        static::assertSame('pv-ground', $byId['SEE900000000303']['properties']['kind']);
        static::assertNull($byId['SEE900000000303']['properties']['name']);
        static::assertSame('Stadt Musterstadt', $byId['SEE900000000003']['properties']['name']);
        static::assertTrue($byId['SEE900000000003']['properties']['municipal']);
        static::assertSame('storage', $byId['SEE900000000102']['properties']['kind']);
        static::assertSame(15.0, $byId['SEE900000000102']['properties']['kwh']);
        static::assertSame(10.0, $byId['SEE900000000102']['properties']['kw']);
        static::assertNull($byId['SEE900000000102']['properties']['name']);
        static::assertSame('hydro', $byId['SEE900000000201']['properties']['kind']);
        static::assertSame('Stadt Musterstadt', $byId['SEE900000000201']['properties']['name']);

        static::assertSame(
            [
                'kind' => 'biomass',
                'kw' => 50.0,
                'kwh' => null,
                'commissioned' => '2015-03',
                'name' => 'Fiktiv Wärme GmbH',
                'municipal' => false,
                'fuel' => 'Biomasse',
                'renewable' => true,
            ],
            $byId['SEE900000000501']['properties'],
        );
        static::assertSame('thermal', $byId['SEE900000000502']['properties']['kind']);
        static::assertSame('wind', $byId['SEE900000000601']['properties']['kind']);

        $body = (string) $this->client->getResponse()->getContent();
        static::assertStringNotContainsString('postalCode', $body);
        static::assertStringNotContainsString('SEE900000000504', $body);
        static::assertStringNotContainsString('carrier', $body);
        static::assertStringNotContainsString('SEE900000000302', $body);
    }

    public function testEverythingElseInOperationIsAggregatedForTheCity(): void
    {
        $this->world();
        $aggregate = $this->plants()['aggregate'];

        // PV in operation not shown: 001 (9.86), 002 (14.4), 004 (0.8), 006 (6.2), 302 (35), 304 (20)
        static::assertSame(
            [
                'pv' => ['units' => 6, 'kw' => 86.3],
                'storage' => ['units' => 2, 'kw' => 8.0, 'kwh' => 9.6],
                'hydro' => ['units' => 1, 'kw' => 12.0],
                // 503 (4.7), 504 (35), 505 (48): private combined heat and power units
                'generation' => ['units' => 3, 'kw' => 87.7],
            ],
            $aggregate,
        );
    }

    public function testFewOtherGenerationUnitsAreCountedWithoutCapacity(): void
    {
        $this->world();
        $payload = json_decode(
            (string) file_get_contents(__DIR__ . '/../../Fixtures/mastr/mastr-schwabmuenchen.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        static::assertIsArray($payload);
        $payload['generationUnits'] = [[
            'mastrNumber' => 'SEE900000000504',
            'carrier' => 'natural_gas',
            'grossKw' => 35.0,
            'netKw' => 35.0,
            'status' => 'operating',
            'latitude' => 48.183,
            'longitude' => 10.78,
        ]];
        $importer = static::getContainer()->get(MastrImporter::class);
        static::assertInstanceOf(MastrImporter::class, $importer);
        static::assertTrue(MastrImporter::isSuccess($importer->import($payload, skipPlausibilityCheck: true)));

        // One private unit: its capacity alone would describe a single household
        static::assertSame(['units' => 1, 'kw' => null], $this->plants()['aggregate']['generation']);
    }
}
