<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Estimation\OpenMeteoClient;
use App\Estimation\SatelliteIrradianceClient;
use App\Grid\EnergyChartsClient;
use App\Grid\EnergyChartsFrequencyClient;
use App\Grid\EnergyChartsGridClient;
use App\Hydro\HndClient;
use App\Import\MastrImporter;
use App\Weather\WeatherClient;
use Closure;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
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

    /**
     * @param array<string, float> $rows local time "d.m.Y H:i" => m³/s
     */
    protected static function hndHtml(array $rows): string
    {
        $html = '<table  class="tblsort"><thead><tr><th>Datum</th><th>Abfluss m³/s</th></tr></thead><tbody>';
        foreach ($rows as $date => $flow) {
            $html .= sprintf(
                '<tr  class="row"><td >%s</td><td  class="center">%s</td></tr>',
                $date,
                str_replace('.', ',', (string) $flow),
            );
        }

        return $html . '</tbody></table>';
    }

    /**
     * Quarter-hour values of $flow m³/s from 17.12.2026 00:00 to 11:45 local time.
     */
    protected static function hndDay(float $flow = 5.0): string
    {
        $rows = [];
        for (
            $at = new DateTimeImmutable('2026-12-17 00:00');
            $at < new DateTimeImmutable('2026-12-17 12:00');
            $at = $at->modify('+15 minutes')
        ) {
            $rows[$at->format('d.m.Y H:i')] = $flow;
        }

        return self::hndHtml($rows);
    }

    protected static function mockHnd(?MockHttpClient $client = null): void
    {
        $client ??= new MockHttpClient(static fn(): MockResponse => new MockResponse(self::hndDay()));
        static::getContainer()->set(HndClient::class, new HndClient($client, 'Europe/Berlin'));
    }

    protected static function mockOpenMeteo(
        ?MockResponse $response = null,
        ?MockResponse $satellite = null,
        ?MockHttpClient $forecast = null,
        ?MockHttpClient $energyCharts = null,
        ?MockHttpClient $weather = null,
        ?MockHttpClient $hnd = null,
    ): void {
        $fixture = (string) file_get_contents(__DIR__ . '/../Fixtures/open-meteo/gti.json');
        $client = $forecast ?? new MockHttpClient(static fn(): MockResponse => $response ?? new MockResponse($fixture));
        static::getContainer()->set(OpenMeteoClient::class, new OpenMeteoClient($client, 48.1789, 10.7578));
        self::mockSatellite($satellite);
        self::mockEnergyCharts($energyCharts);
        // The irradiance cron also fetches the heat pump weather
        self::mockWeather($weather);
        // ... and the river gauges
        self::mockHnd($hnd);
    }

    /**
     * Synthetic hourly temperatures: forecast constant $forecastC from NOW − 2 days to NOW + 2 days (whole UTC days),
     * archive constant $archiveC for the requested start_date..end_date.
     *
     * @return Closure(string, string): JsonMockResponse
     */
    protected static function weatherFactory(float $forecastC = 2.0, float $archiveC = 0.0): Closure
    {
        return static function (string $_method, string $url) use ($forecastC, $archiveC): JsonMockResponse {
            $query = [];
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $archive = str_starts_with($url, WeatherClient::ARCHIVE);
            $day = new DateTimeImmutable(self::NOW)->setTime(0, 0);
            $start = $archive ? self::queryDay($query, 'start_date') : $day->modify('-2 days');
            $end = $archive ? self::queryDay($query, 'end_date')->modify('+1 day') : $day->modify('+3 days');
            $times = [];
            $values = [];
            for ($hour = $start; $hour < $end; $hour = $hour->modify('+1 hour')) {
                $times[] = $hour->format('Y-m-d\\TH:i');
                $values[] = $archive ? $archiveC : $forecastC;
            }

            return new JsonMockResponse(['hourly' => ['time' => $times, 'temperature_2m' => $values]]);
        };
    }

    protected static function weatherResponses(float $forecastC = 2.0, float $archiveC = 0.0): MockHttpClient
    {
        return new MockHttpClient(self::weatherFactory($forecastC, $archiveC));
    }

    protected static function mockWeather(?MockHttpClient $client = null): void
    {
        static::getContainer()->set(
            WeatherClient::class,
            new WeatherClient($client ?? self::weatherResponses(), 48.1789, 10.7578),
        );
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private static function queryDay(array $query, string $key): DateTimeImmutable
    {
        $value = $query[$key] ?? null;

        return new DateTimeImmutable((is_string($value) ? $value : '2025-01-01') . ' 00:00 UTC');
    }

    /**
     * Synthetic Energy-Charts data in 15-minute steps for the local days 17. and 18.12.2026: price 120 €/MWh at night and
     * 60 €/MWh from 10 to 14 UTC, renewable share 40 % and 80 % from 10 to 14 UTC. Traffic light green from 10 to
     * 14 UTC, red from 16 to 18 UTC with a regional congestion at exactly 17:00 UTC, yellow otherwise.
     */
    protected static function energyChartsResponse(string $url): JsonMockResponse
    {
        $times = [];
        $prices = [];
        $shares = [];
        $lights = [];
        // Local days 17. and 18.12. (Europe/Berlin), so that 19.12. has no price
        $start = new DateTimeImmutable('2026-12-16 23:00 UTC')->getTimestamp();
        for ($timestamp = $start; $timestamp < ($start + (2 * 86_400)); $timestamp += 900) {
            $hour = (int) gmdate('G', $timestamp);
            $good = $hour >= 10 && $hour < 14;
            $times[] = $timestamp;
            $prices[] = $good ? 60.0 : 120.0;
            $shares[] = $good ? 80.0 : 40.0;
            $lights[] = match (true) {
                $good => 2,
                17 === $hour && '00' === gmdate('i', $timestamp) => -1,
                $hour >= 16 && $hour < 18 => 0,
                default => 1,
            };
        }

        return match (true) {
            str_contains($url, EnergyChartsGridClient::POWER_PATH) => new JsonMockResponse([
                EnergyChartsClient::TIME_KEY => $times,
                EnergyChartsGridClient::POWER_KEY => [
                    ['name' => 'Solar', 'data' => array_fill(0, count($times), 1000.0)],
                    ['name' => 'Wind onshore', 'data' => array_fill(0, count($times), 3000.0)],
                    ['name' => 'Load', 'data' => array_fill(0, count($times), 5000.0)],
                ],
            ]),
            str_contains($url, EnergyChartsClient::PRICE_PATH) => new JsonMockResponse([
                EnergyChartsClient::LICENSE_KEY => 'CC BY 4.0 from Bundesnetzagentur | SMARD.de',
                EnergyChartsClient::UNIT_KEY => EnergyChartsClient::PRICE_UNIT,
                EnergyChartsClient::TIME_KEY => $times,
                EnergyChartsClient::PRICE_KEY => $prices,
            ]),
            str_contains($url, EnergyChartsClient::SIGNAL_PATH) => new JsonMockResponse([
                EnergyChartsClient::TIME_KEY => $times,
                EnergyChartsClient::SIGNAL_KEY => $lights,
            ]),
            default => new JsonMockResponse([
                EnergyChartsClient::TIME_KEY => $times,
                EnergyChartsClient::SHARE_KEY => $shares,
            ]),
        };
    }

    protected static function energyChartsResponses(): MockHttpClient
    {
        return new MockHttpClient(
            static fn(string $_method, string $url): JsonMockResponse => self::energyChartsResponse($url),
        );
    }

    protected static function mockEnergyCharts(?MockHttpClient $client = null): void
    {
        $client ??= self::energyChartsResponses();
        static::getContainer()->set(EnergyChartsClient::class, new EnergyChartsClient($client));
        static::getContainer()->set(EnergyChartsGridClient::class, new EnergyChartsGridClient($client));
        static::getContainer()->set(EnergyChartsFrequencyClient::class, new EnergyChartsFrequencyClient($client));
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
