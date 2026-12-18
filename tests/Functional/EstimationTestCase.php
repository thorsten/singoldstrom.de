<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Estimation\OpenMeteoClient;
use App\Estimation\SatelliteIrradianceClient;
use App\Import\MastrImporter;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Shared setup: fixed clock (17.12.2026, 11:00 UTC), MaStR fixture imported, Open-Meteo (forecast and satellite) mocked.
 */
abstract class EstimationTestCase extends WebTestCase
{
    use ClockSensitiveTrait;

    protected const string NOW = '2026-12-17 11:00:00 UTC';

    protected static function importMastrFixture(): void
    {
        $payload = json_decode(
            (string) file_get_contents(__DIR__ . '/../Fixtures/mastr/mastr-schwabmuenchen.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        static::assertIsArray($payload);
        $importer = static::getContainer()->get(MastrImporter::class);
        static::assertInstanceOf(MastrImporter::class, $importer);
        $importer->import($payload);
    }

    protected static function mockOpenMeteo(
        ?MockResponse $response = null,
        ?MockResponse $satellite = null,
        ?MockHttpClient $forecast = null,
    ): void {
        $fixture = (string) file_get_contents(__DIR__ . '/../Fixtures/open-meteo/gti.json');
        $client = $forecast ?? new MockHttpClient(static fn(): MockResponse => $response ?? new MockResponse($fixture));
        static::getContainer()->set(OpenMeteoClient::class, new OpenMeteoClient($client, 48.1789, 10.7578));
        self::mockSatellite($satellite);
    }

    /** Satellite fixture: half the modelled irradiance (fog) until 10:30 UTC, the 10:45 scan is missing. */
    private static function mockSatellite(?MockResponse $response): void
    {
        $fixture = (string) file_get_contents(__DIR__ . '/../Fixtures/open-meteo/satellite.json');
        $client = new MockHttpClient(static fn(): MockResponse => $response ?? new MockResponse($fixture));
        static::getContainer()->set(
            SatelliteIrradianceClient::class,
            new SatelliteIrradianceClient($client, 48.1789, 10.7578, 'eumetsat_lsa_saf_msg'),
        );
    }
}
