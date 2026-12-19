<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Consumption\ConsumptionEstimator;
use App\Consumption\DayTypeResolver;
use App\Consumption\LoadProfiles;
use App\Entity\EvShare;
use App\Entity\ImportRun;
use App\Enum\ImportType;
use App\Estimation\IrradianceUpdater;
use App\Import\MastrImporter;
use App\Scenario\ReferenceYear;
use App\Tests\Functional\EstimationTestCase;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class DashboardApiTest extends EstimationTestCase
{
    private KernelBrowser $client;

    /**
     * Fixture world: 17.12.2026 12:00 local time, MaStR fixture imported, estimates for 15.–18.12.
     */
    private function world(bool $withEstimates = true): void
    {
        static::mockTime(self::NOW);
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::importMastrFixture();
        if ($withEstimates) {
            self::mockOpenMeteo();
            $updater = static::getContainer()->get(IrradianceUpdater::class);
            static::assertInstanceOf(IrradianceUpdater::class, $updater);
            $updater->update();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $url): array
    {
        $this->client->request('GET', $url);
        static::assertResponseIsSuccessful();

        /** @var array<string, mixed> */
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function testSummary(): void
    {
        $this->world();
        $data = $this->get('/api/summary');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=300, public');
        static::assertSame(780.8, $data['pv']['installedKwp']);
        static::assertSame(5, $data['pv']['unitCount']);
        static::assertSame(0, $data['pv']['addedUnitsThisYear']);
        static::assertSame(24.6, $data['storage']['capacityKwh']);
        static::assertSame(3, $data['storage']['unitCount']);
        static::assertSame(2026, $data['year']);

        $live = $data['live'];
        static::assertGreaterThan(200.0, $live['currentKw']);
        static::assertSame('2026-12-17T12:00:00+01:00', $live['timestamp']);
        static::assertTrue($live['greenCharging']);
        static::assertGreaterThan($live['todayKwhSoFar'], $live['todayKwhForecast']);
        // 16.12. was the dull day of the fixture
        static::assertLessThan($live['todayKwhForecast'], $live['yesterdayKwh']);

        $consumption = $data['consumption'];
        \assert(is_float($live['currentKw']) && is_float($consumption['nowKw']), 'kW values are floats');
        // 17.12.2026 12:00, Thursday: roughly 7–14 MW for 76.5 GWh/a
        static::assertGreaterThan(7000.0, $consumption['nowKw']);
        static::assertLessThan(14_000.0, $consumption['nowKw']);
        static::assertEqualsWithDelta($live['currentKw'] / $consumption['nowKw'], $consumption['shareNow'], 0.0001);
        static::assertGreaterThan(0.0, $consumption['shareToday']);
    }

    public function testSummaryWithoutEstimates(): void
    {
        $this->world(false);
        $data = $this->get('/api/summary');
        $live = $data['live'];

        static::assertSame(0.0, $live['currentKw']);
        static::assertNull($live['timestamp']);
        static::assertFalse($live['greenCharging']);
        static::assertNull($data['consumption']['shareNow']);
        static::assertNull($data['consumption']['shareToday']);
        static::assertGreaterThan(0.0, $data['consumption']['nowKw']);
    }

    public function testSummarySurvivesBrokenLoadProfiles(): void
    {
        $this->world();
        static::getContainer()->set(
            ConsumptionEstimator::class,
            new ConsumptionEstimator(
                new LoadProfiles('/nonexistent/profiles.json'),
                new DayTypeResolver(),
                17_300.0,
                56_800.0,
                2_400.0,
                0.5,
                'Europe/Berlin',
            ),
        );
        $data = $this->get('/api/summary');

        static::assertSame(['nowKw' => null, 'shareNow' => null, 'shareToday' => null], $data['consumption']);
        static::assertSame(5, $data['pv']['unitCount']);
        static::assertGreaterThan(200.0, $data['live']['currentKw']);
    }

    public function testGenerationOfToday(): void
    {
        $this->world();
        $data = $this->get('/api/generation');

        static::assertSame('2026-12-17', $data['date']);
        static::assertCount(96, $data['points']);
        static::assertCount(96, $data['previous']);
        static::assertSame('2026-12-17T00:00:00+01:00', $data['points'][0]['time']);
        static::assertFalse($data['points'][48]['forecast']);
        static::assertTrue($data['points'][49]['forecast']);
        static::assertSame('2026-12-16T00:00:00+01:00', $data['previous'][0]['time']);
        static::assertGreaterThan(0.0, $data['totals']['peakKw']);
        static::assertNotNull($data['totals']['peakTime']);
    }

    public function testGenerationOfAnotherDay(): void
    {
        $this->world();
        $data = $this->get('/api/generation?date=2026-12-18');

        static::assertSame('2026-12-18', $data['date']);
        static::assertTrue($data['points'][0]['forecast']);
        static::assertCount(96, $data['points']);
    }

    public function testGenerationRejectsInvalidDate(): void
    {
        $this->world(false);
        $this->client->request('GET', '/api/generation?date=17.12.2026');
        static::assertResponseStatusCodeSame(400);
        $this->client->request('GET', '/api/generation?date=2026-02-30');
        static::assertResponseStatusCodeSame(400);
    }

    public function testEmptyDay(): void
    {
        $this->world(false);
        $data = $this->get('/api/generation?date=2020-01-01');

        static::assertSame([], $data['points']);
        static::assertSame(0.0, $data['totals']['peakKw']);
        static::assertNull($data['totals']['peakTime']);
    }

    public function testBuildout(): void
    {
        $this->world(false);
        $years = $this->get('/api/buildout')['years'];
        static::assertResponseHeaderSame('Cache-Control', 'max-age=3600, public');

        $byYear = array_column($years, null, 'year');
        static::assertSame(2008, $years[0]['year']);
        static::assertSame(2026, $years[count($years) - 1]['year']);
        static::assertSame(4.5, $byYear[2008]['cumulativeKwp']);
        static::assertSame(749.5, $byYear[2021]['addedKwp']);
        static::assertSame(1, $byYear[2021]['addedUnits']);
        // Unit from 2008 was decommissioned in 2025
        static::assertSame(780.8, $byYear[2025]['cumulativeKwp']);
        static::assertSame(5, $byYear[2025]['cumulativeUnits']);
        static::assertSame(785.3, $byYear[2024]['cumulativeKwp']);
        static::assertSame(24.6, $byYear[2026]['cumulativeStorageKwh']);
        static::assertSame(9.6, $byYear[2019]['addedStorageKwh']);

        // Only one import so far: nothing to compare with
        static::assertNull($this->get('/api/buildout')['latestChanges']);
    }

    public function testBuildoutLatestChanges(): void
    {
        $this->world(false);
        $payload = json_decode(
            (string) file_get_contents(__DIR__ . '/../../Fixtures/mastr/mastr-schwabmuenchen.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        static::assertIsArray($payload);
        static::assertIsArray($payload['pvUnits']);
        foreach (['SEE900000000011', 'SEE900000000012', 'SEE900000000013'] as $number) {
            $payload['pvUnits'][] = [
                'mastrNumber' => $number,
                'grossKwp' => 0.8,
                'status' => 'operating',
                'location' => 'balcony',
            ];
        }
        $importer = static::getContainer()->get(MastrImporter::class);
        static::assertInstanceOf(MastrImporter::class, $importer);
        $importer->import($payload);

        $changes = $this->get('/api/buildout')['latestChanges'];
        static::assertIsArray($changes);
        static::assertSame(3, $changes['minGroup']);
        static::assertSame(['added' => 3, 'addedKwp' => 2.4, 'removed' => 0, 'removedKwp' => null], $changes['pv']);
        static::assertSame(['added' => 3], $changes['balcony']);
        static::assertSame(
            ['added' => 0, 'addedKwh' => null, 'removed' => 0, 'removedKwh' => null],
            $changes['storage'],
        );
        static::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $changes['comparedTo']);
    }

    public function testBuildoutWithoutData(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/buildout');
        static::assertResponseIsSuccessful();
        static::assertSame('{"years":[],"latestChanges":null}', $client->getResponse()->getContent());
    }

    public function testSegments(): void
    {
        $this->world(false);
        $data = $this->get('/api/segments');

        static::assertSame(780.8, $data['totalKwp']);
        $usage = array_column($data['usage'], null, 'key');
        static::assertSame(749.5, $usage['agriculture']['kwp']);
        static::assertSame(30.5, $usage['household']['kwp']);
        static::assertSame(3, $usage['household']['units']);
        static::assertSame(0.8, $usage['unknown']['kwp']);
        static::assertSame('agriculture', $data['usage'][0]['key']);

        $location = array_column($data['location'], null, 'key');
        static::assertSame(749.5, $location['ground']['kwp']);
        static::assertSame(0.8, $location['balcony']['kwp']);
        static::assertEqualsWithDelta(0.96, $location['ground']['share'], 0.01);
    }

    public function testMeta(): void
    {
        $this->world();
        $data = $this->get('/api/meta');

        static::assertSame(0.8, $data['assumptions']['performanceRatio']);
        static::assertSame(30, $data['assumptions']['fallbackTilt']);
        static::assertSame(0.0, $data['assumptions']['fallbackShare']);
        static::assertSame('success', $data['imports']['mastr']['lastStatus']);
        static::assertSame('success', $data['imports']['irradiance']['lastStatus']);
        static::assertNull($data['imports']['charging']['lastRunAt']);
        static::assertCount(8, $data['sources']);
        static::assertContains('kba', array_column($data['sources'], 'key'));
        static::assertNull($data['imports']['evShare']['lastRunAt']);
        static::assertContains('energy-charts', array_column($data['sources'], 'key'));
        static::assertSame(
            ['weightRenewable' => 0.5, 'weightPrice' => 0.3, 'weightPv' => 0.2, 'windowHours' => 3],
            $data['assumptions']['bestTimes'],
        );
        static::assertSame(['minPricedShare' => 0.95], $data['assumptions']['market']);
        static::assertContains('consumption', array_column($data['sources'], 'key'));
        static::assertContains('load-profiles', array_column($data['sources'], 'key'));
        static::assertSame(76_500.0, $data['assumptions']['consumption']['annualMwh']);
        static::assertSame(0.5, $data['assumptions']['consumption']['commercialBandShare']);
        static::assertSame(2022, $data['assumptions']['consumption']['dataYear']);
        static::assertSame(0.44, $data['assumptions']['consumption']['reportRenewableShare']);
    }

    public function testMetaListsEquivalents(): void
    {
        $this->world(withEstimates: false);
        $data = $this->get('/api/meta');

        static::assertSame('household_day', $data['equivalents'][0]['key']);
        static::assertSame(18.0, $data['equivalents'][1]['kwh']);
        static::assertNotSame('', $data['equivalents'][2]['source']);
    }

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
            ['pvKwp' => 780.8, 'pvUnits' => 5, 'storageKwh' => 24.6, 'storageUnits' => 3],
            $data['current'],
        );
        static::assertSame(
            ['roundTripEfficiency' => 0.9, 'strategy' => 'greedy', 'gridCharging' => false],
            $data['assumptions'],
        );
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
        static::assertSame(['09772200', '09772125', '09772147', '09761000'], array_column($data['series'], 'ags'));
        static::assertSame('Schwabmünchen', $data['series'][0]['name']);
        static::assertSame(
            [['period' => '2023-01', 'share' => 3.7], ['period' => '2026-10', 'share' => 8.2]],
            $data['series'][0]['points'],
        );
        static::assertSame([], $data['series'][2]['points']);
    }
}
