<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

/**
 * MaStR fixture, operating units: 9.86 kWp south (2019), 14.4 kWp east-west (2022), 749.5 kWp south on the ground
 * (2021), a 0.8 kWp balcony unit facing south-west (2024) and 6.2 kWp east (2023). Now is 17.12.2026.
 */
final class InsightsApiTest extends ApiTestCase
{
    public function testEegExpiryPerYearWithoutBalconyUnits(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/eeg-expiry');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=3600, public');
        static::assertSame(20, $data['fundingYears']);
        static::assertSame(2026, $data['currentYear']);
        static::assertSame(780.0, $data['totalKwp']);
        static::assertSame(4, $data['totalUnits']);
        static::assertSame(
            [
                ['year' => 2039, 'kwp' => 9.9, 'units' => 1],
                ['year' => 2040, 'kwp' => 0.0, 'units' => 0],
                ['year' => 2041, 'kwp' => 749.5, 'units' => 1],
                ['year' => 2042, 'kwp' => 14.4, 'units' => 1],
                ['year' => 2043, 'kwp' => 6.2, 'units' => 1],
            ],
            $data['years'],
        );
        static::assertSame(['kwp' => 0.0, 'units' => 0], $data['expired']);
        static::assertSame(['untilYear' => 2030, 'kwp' => 0.0, 'units' => 0], $data['outlook']);
    }

    /**
     * Fixture storage: 9.6 kWh (2019, linked), 15 kWh (2023) and one without capacity (2024); 780.76 kWp operating.
     */
    public function testStorageTotalsAndYears(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/storage');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=3600, public');
        static::assertSame(3, $data['units']);
        static::assertSame(24.6, $data['capacityKwh']);
        static::assertSame(18.0, $data['powerKw']);
        // Two units with a capacity: below the group size of three
        static::assertNull($data['medianKwh']);
        static::assertSame(0.03, $data['kwhPerKwp']);
        static::assertSame(0.3333, $data['linkedShare']);
        static::assertIsArray($data['years']);
        static::assertSame(
            ['year' => 2019, 'added' => 1, 'medianKwh' => null, 'addedPvUnits' => 1, 'perHundredPvUnits' => 100.0],
            $data['years'][0],
        );
        static::assertSame(2026, $data['years'][count($data['years']) - 1]['year']);
    }

    public function testOrientationGroupsOfTheOperatingUnits(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/orientation');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=3600, public');
        static::assertSame(780.8, $data['totalKwp']);
        static::assertSame(
            [
                ['key' => 'south', 'kwp' => 759.4, 'units' => 2, 'share' => 0.9726],
                ['key' => 'southEastWest', 'kwp' => 0.8, 'units' => 1, 'share' => 0.001],
                ['key' => 'eastWest', 'kwp' => 20.6, 'units' => 2, 'share' => 0.0264],
                ['key' => 'other', 'kwp' => 0.0, 'units' => 0, 'share' => 0.0],
                ['key' => 'unknown', 'kwp' => 0.0, 'units' => 0, 'share' => 0.0],
            ],
            $data['groups'],
        );
    }

    public function testProfileComparesTheFleetWithAllSouthOnTheReferenceDay(): void
    {
        $this->world(withEstimates: false);

        $profile = $this->get('/api/orientation')['profile'];

        static::assertIsArray($profile);
        static::assertSame('2026-06-21', $profile['date']);
        static::assertSame(30, $profile['southTilt']);
        static::assertIsArray($profile['points']);
        // Daylight only, in local time
        static::assertGreaterThan(50, count($profile['points']));
        static::assertLessThan(80, count($profile['points']));
        static::assertIsArray($profile['south']);
        static::assertIsArray($profile['fleet']);
        // Scaled to the south peak; solar noon is at 13:19 local summer time
        static::assertSame(1.0, $profile['south']['peak']);
        static::assertContains($profile['south']['peakTime'], ['13:15', '13:30']);
        // The fixture fleet is almost all south: nearly the same curve, a little lower and never narrower
        static::assertGreaterThan(0.95, $profile['fleet']['peak']);
        static::assertLessThanOrEqual(1.0, $profile['fleet']['peak']);
        static::assertGreaterThanOrEqual($profile['south']['halfPeakHours'], $profile['fleet']['halfPeakHours']);
        static::assertGreaterThan(6.0, $profile['south']['halfPeakHours']);
        static::assertGreaterThan(0.9, $profile['energyRatio']);
        static::assertLessThan(1.1, $profile['energyRatio']);
    }

    public function testNoProfileBeforeTheFirstImport(): void
    {
        static::mockTime(self::NOW);
        $this->client = static::createClient();

        $data = $this->get('/api/orientation');

        static::assertSame(0.0, $data['totalKwp']);
        static::assertNull($data['profile']);
        static::assertSame([], $this->get('/api/eeg-expiry')['years']);
    }
}
