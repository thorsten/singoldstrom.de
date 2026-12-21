<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\EvShare;
use App\Entity\HydroUnit;
use App\Entity\ImportRun;
use App\Enum\ImportType;
use App\Scenario\ReferenceYear;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Phase 7 endpoints: municipal units, scenario, electric car share.
 */
final class ContextApiTest extends ApiTestCase
{
    public function testMunicipalUnitsWithTheFallbackYield(): void
    {
        $this->world(withEstimates: false);
        $data = $this->get('/api/municipal');

        static::assertSame(
            [[
                'name' => 'PV Grundschule',
                'kwp' => 749.5,
                'commissionedYear' => 2021,
                'estimatedAnnualKwh' => 712_030.0,
            ]],
            $data['units'],
        );
        static::assertSame(['count' => 1, 'kwp' => 749.5, 'estimatedAnnualKwh' => 712_030.0], $data['totals']);
        static::assertSame(950.0, $data['specificYieldKwhPerKwp']);
        static::assertSame('config', $data['specificYieldSource']);
    }

    public function testMunicipalUnitsUseTheReferenceYear(): void
    {
        $this->world(withEstimates: false);
        $file = (string) tempnam(sys_get_temp_dir(), 'ref');
        file_put_contents($file, json_encode([
            'year' => 2025,
            'pvPerKwp' => [600.0, 400.5],
            'consumptionKw' => [1.0, 1.0],
        ]));
        static::getContainer()->set(ReferenceYear::class, new ReferenceYear($file));

        try {
            $data = $this->get('/api/municipal');
        } finally {
            unlink($file);
        }

        static::assertSame(1001.0, $data['specificYieldKwhPerKwp']);
        static::assertSame('reference-2025', $data['specificYieldSource']);
        static::assertSame(749_870.0, $data['units'][0]['estimatedAnnualKwh']); // 749.5 × 1000.5
    }

    public function testScenarioIsUnavailableWithoutReferenceYear(): void
    {
        $this->world(withEstimates: false);
        $this->client->request('GET', '/api/scenario');

        static::assertResponseStatusCodeSame(503);
        static::assertStringContainsString(
            'private',
            (string) $this->client->getResponse()->headers->get('Cache-Control'),
        );
        static::assertStringContainsString(
            'no-store',
            (string) $this->client->getResponse()->headers->get('Cache-Control'),
        );
        static::assertStringContainsString(
            'app:scenario:build-reference',
            (string) $this->client->getResponse()->getContent(),
        );
    }

    public function testScenarioDeliversSeriesCurrentFleetAndAssumptions(): void
    {
        $this->world(withEstimates: false);
        $file = (string) tempnam(sys_get_temp_dir(), 'ref');
        file_put_contents($file, json_encode([
            'year' => 2025,
            'pvPerKwp' => [0.0, 0.5, 0.1],
            'consumptionKw' => [10.0, 12.0, 11.0],
        ]));
        static::getContainer()->set(ReferenceYear::class, new ReferenceYear($file));

        try {
            $data = $this->get('/api/scenario');
        } finally {
            unlink($file);
        }

        static::assertSame(2025, $data['year']);
        static::assertSame([0.0, 0.5, 0.1], $data['pvPerKwp']);
        static::assertSame([10.0, 12.0, 11.0], $data['consumptionKw']);
        // Operating units of the fixture: 9.86 + 14.4 + 749.5 + 0.8 + 6.2 kWp
        static::assertSame(
            // Hydropower: 161 kW × 4,132 h ÷ 8,760 h as a constant band
            ['pvKwp' => 780.8, 'pvUnits' => 5, 'storageKwh' => 24.6, 'storageUnits' => 3, 'hydroKw' => 75.9],
            $data['current'],
        );
        // A reference year built before wind was added: no wind series, no wind assumptions, no wind slider
        static::assertNull($data['windPerKw']);
        static::assertSame(
            [
                'roundTripEfficiency' => 0.9,
                'strategy' => 'greedy',
                'gridCharging' => false,
                'wind' => null,
                'hydro' => [
                    'fullLoadHours' => 4132,
                    'source' => 'Energienutzungsplan (bifa, 27.03.2025), Tabelle 29: 21.361 MWh/a bei 5.170 kW',
                    'constant' => true,
                ],
            ],
            $data['assumptions'],
        );
    }

    public function testScenarioWithoutHydropowerHasNoBand(): void
    {
        $this->world(withEstimates: false);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->createQuery('DELETE FROM ' . HydroUnit::class)->execute();
        $file = (string) tempnam(sys_get_temp_dir(), 'ref');
        file_put_contents($file, json_encode([
            'year' => 2025,
            'pvPerKwp' => [0.0, 0.5, 0.1],
            'consumptionKw' => [10.0, 12.0, 11.0],
        ]));
        static::getContainer()->set(ReferenceYear::class, new ReferenceYear($file));

        try {
            $data = $this->get('/api/scenario');
        } finally {
            unlink($file);
        }

        static::assertIsArray($data['current']);
        static::assertIsArray($data['assumptions']);
        static::assertSame(0.0, $data['current']['hydroKw']);
        static::assertNull($data['assumptions']['hydro']);
    }

    public function testScenarioDeliversTheWindSeriesAndTheImaginedTurbine(): void
    {
        $this->world(withEstimates: false);
        $file = (string) tempnam(sys_get_temp_dir(), 'ref');
        file_put_contents($file, json_encode([
            'year' => 2025,
            'pvPerKwp' => [0.0, 0.5, 0.1],
            'consumptionKw' => [10.0, 12.0, 11.0],
            'windPerKw' => [0.85, 0.0, 0.3],
        ]));
        static::getContainer()->set(ReferenceYear::class, new ReferenceYear($file));

        try {
            $data = $this->get('/api/scenario');
        } finally {
            unlink($file);
        }

        static::assertSame([0.85, 0.0, 0.3], $data['windPerKw']);
        static::assertIsArray($data['assumptions']);
        static::assertSame(
            ['turbineKw' => 5500.0, 'hubHeightM' => 160.0, 'maxTurbines' => 5, 'lossFactor' => 0.85],
            $data['assumptions']['wind'],
        );
    }

    public function testMetaNamesTheModelledFullLoadHoursOfTheReferenceYear(): void
    {
        $this->world(withEstimates: false);
        $file = (string) tempnam(sys_get_temp_dir(), 'ref');
        file_put_contents($file, json_encode([
            'year' => 2025,
            'pvPerKwp' => [0.0, 0.5, 0.1],
            'consumptionKw' => [10.0, 12.0, 11.0],
            'windPerKw' => [0.85, 0.0, 0.45],
        ]));
        static::getContainer()->set(ReferenceYear::class, new ReferenceYear($file));

        try {
            $data = $this->get('/api/meta');
        } finally {
            unlink($file);
        }

        static::assertIsArray($data['assumptions']);
        static::assertIsArray($data['assumptions']['scenario']);
        static::assertIsArray($data['assumptions']['scenario']['wind']);
        static::assertSame(1.3, $data['assumptions']['scenario']['wind']['fullLoadHours']);
        static::assertSame(2025, $data['assumptions']['scenario']['wind']['referenceYear']);
        static::assertSame('Testhinweis zum Windertrag.', $data['assumptions']['scenario']['wind']['note']);
    }

    public function testEvShareListsEveryConfiguredMunicipalityInOrder(): void
    {
        $this->world(withEstimates: false);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);
        $fetchedAt = new DateTimeImmutable('2026-12-01 03:00 UTC');
        foreach ([
            ['09772200', '2026-10-01', 8.2],
            ['09772200', '2023-01-01', 3.7],
            ['09772125', '2026-07-01', 7.1],
        ] as [$ags, $period, $share]) {
            $row = new EvShare($ags, new DateTimeImmutable($period), $fetchedAt);
            $row->update('x', $share, $fetchedAt);
            $em->persist($row);
        }
        $run = new ImportRun(ImportType::EvShare, $fetchedAt);
        $run->succeed(3, $fetchedAt);
        $em->persist($run);
        $em->flush();

        $data = $this->get('/api/ev-share');

        static::assertSame('09772200', $data['primaryAgs']);
        static::assertSame('2026-12-01', $data['fetchedAt']);
        static::assertSame(['09772200', '09772125', '09772163', '09761000'], array_column($data['series'], 'ags'));
        static::assertSame('Schwabmünchen', $data['series'][0]['name']);
        static::assertSame(
            [['period' => '2023-01', 'share' => 3.7], ['period' => '2026-10', 'share' => 8.2]],
            $data['series'][0]['points'],
        );
        static::assertSame([], $data['series'][2]['points']);
    }

    public function testMetaNamesTheLiveChargingSource(): void
    {
        $this->world(withEstimates: false);
        $data = $this->get('/api/meta');

        $sources = array_column($data['sources'], null, 'key');
        static::assertSame('MobiData BW', $sources['charging-live']['publisher'] ?? null);
        static::assertSame(
            'Datenlizenz Deutschland – Namensnennung 2.0; Eco-Movement, CC BY 4.0; EWE, CC0; chargecloud, CC0',
            $sources['charging-live']['license'],
        );
    }

    public function testMetaListsTheScenarioAssumptions(): void
    {
        $this->world(withEstimates: false);
        $data = $this->get('/api/meta');

        static::assertSame(
            [
                'roundTripEfficiency' => 0.9,
                'fallbackSpecificYield' => 950.0,
                'wind' => [
                    'turbineKw' => 5500.0,
                    'hubHeightM' => 160.0,
                    'maxTurbines' => 5,
                    'shearExponent' => 0.2,
                    'cutInMs' => 3.0,
                    'ratedMs' => 11.0,
                    'cutOutMs' => 25.0,
                    'lossFactor' => 0.85,
                    // No reference year in the test world: nothing to say about the modelled yield
                    'fullLoadHours' => null,
                    'referenceYear' => null,
                    'note' => null,
                ],
            ],
            $data['assumptions']['scenario'],
        );
        static::assertSame(0.8, $data['assumptions']['performanceRatio']);
    }

    public function testMetaNamesTheHydroAssumptionAndNoGaugeSource(): void
    {
        $this->world(withEstimates: false);

        $meta = $this->get('/api/meta');

        $sources = json_encode($meta['sources'], JSON_THROW_ON_ERROR);
        static::assertStringNotContainsString('"key":"gkd"', $sources);
        static::assertStringNotContainsString('"key":"hnd"', $sources);
        static::assertStringNotContainsString('lfu.bayern.de', $sources);
        static::assertIsArray($meta['assumptions']);
        static::assertSame(
            [
                'fullLoadHours' => 4132,
                'source' => 'Energienutzungsplan (bifa, 27.03.2025), Tabelle 29: 21.361 MWh/a bei 5.170 kW',
            ],
            $meta['assumptions']['hydro'],
        );
    }
}
