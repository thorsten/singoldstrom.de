<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Consumption\ConsumptionEstimator;
use App\Consumption\DayTypeResolver;
use App\Consumption\LoadProfiles;
use App\Enum\ImportStatus;
use App\Estimation\IrradianceUpdater;
use App\Import\MastrImporter;

final class DashboardApiTest extends ApiTestCase
{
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
        // The cron reads the consumption too (daily figures): replace the estimator before it runs
        $this->world(withEstimates: false);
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
        self::mockOpenMeteo();
        $updater = static::getContainer()->get(IrradianceUpdater::class);
        static::assertInstanceOf(IrradianceUpdater::class, $updater);
        $run = $updater->update();
        // The cron survives; only the daily figures fail
        static::assertSame(ImportStatus::Success, $run->status);
        static::assertStringContainsString('daily figures failed', (string) $run->message);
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
        // One new unit per year in the fixture: counts are given, a capacity only once three units have come together
        static::assertNull($byYear[2008]['addedKwp']);
        static::assertNull($byYear[2008]['cumulativeKwp']);
        static::assertSame(0.0, $byYear[2009]['addedKwp']);
        static::assertNull($byYear[2019]['cumulativeKwp']);
        static::assertSame(1, $byYear[2021]['addedUnits']);
        static::assertNull($byYear[2021]['addedKwp']);
        // Units from 2008, 2019 and 2021
        static::assertSame(763.9, $byYear[2021]['cumulativeKwp']);
        static::assertNull($byYear[2022]['cumulativeKwp']);
        static::assertSame(785.3, $byYear[2024]['cumulativeKwp']);
        // Unit from 2008 was decommissioned in 2025: the count shows it, the total would give its capacity away
        static::assertSame(5, $byYear[2025]['cumulativeUnits']);
        static::assertNull($byYear[2025]['cumulativeKwp']);
        static::assertSame(24.6, $byYear[2026]['cumulativeStorageKwh']);
        // A single storage unit in 2019: its capacity stays hidden, and so does the total until three have come together
        static::assertNull($byYear[2019]['addedStorageKwh']);
        static::assertNull($byYear[2019]['cumulativeStorageKwh']);
        static::assertSame(0.0, $byYear[2020]['addedStorageKwh']);
        static::assertNull($byYear[2023]['cumulativeStorageKwh']);
        static::assertSame(24.6, $byYear[2024]['cumulativeStorageKwh']);
        static::assertNull($byYear[2024]['addedStorageKwh']);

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

    public function testBalcony(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/balcony');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=3600, public');
        static::assertSame(1, $data['units']);
        static::assertSame(['year' => 2024, 'added' => 1, 'addedKwp' => null], $data['byYear'][0]);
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
        static::assertSame(
            [
                'renewable' => ['Sonne', 'Wasser', 'Wind', 'Biomasse'],
                'fossil' => [
                    'Erdgas',
                    'Heizöl und andere Mineralölprodukte',
                    'Steinkohle',
                    'Braunkohle',
                    'nicht biogener Abfall',
                ],
            ],
            $data['assumptions']['energyCarriers'],
        );
        static::assertSame('success', $data['imports']['mastr']['lastStatus']);
        static::assertSame('success', $data['imports']['irradiance']['lastStatus']);
        static::assertNull($data['imports']['charging']['lastRunAt']);
        static::assertCount(10, $data['sources']);
        static::assertContains('kba', array_column($data['sources'], 'key'));
        static::assertNull($data['imports']['evShare']['lastRunAt']);
        static::assertContains('energy-charts', array_column($data['sources'], 'key'));
        static::assertContains('energy-charts-grid', array_column($data['sources'], 'key'));
        static::assertContains('Netzfrequenz und Strommix Deutschland', array_column($data['sources'], 'name'));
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
}
