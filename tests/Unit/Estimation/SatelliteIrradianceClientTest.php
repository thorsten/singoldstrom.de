<?php

declare(strict_types=1);

namespace App\Tests\Unit\Estimation;

use App\Estimation\PlaneOfArray;
use App\Estimation\SatelliteIrradianceClient;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SatelliteIrradianceClientTest extends TestCase
{
    public function testRequestsTheNamedModelInNativeResolutionAndParsesTheHourlyBlock(): void
    {
        $fixture = (string) file_get_contents(__DIR__ . '/../../Fixtures/open-meteo/satellite.json');
        $urls = [];
        $client = new MockHttpClient(static function (string $_method, string $url) use (
            &$urls,
            $fixture,
        ): MockResponse {
            $urls[] = $url;

            return new MockResponse($fixture);
        });

        $series = new SatelliteIrradianceClient($client, 48.1789, 10.7578, 'eumetsat_lsa_saf_msg')->fetch([
            'south' => new PlaneOfArray(0, 30),
            'east' => new PlaneOfArray(-90, 13),
        ]);

        static::assertCount(2, $urls);
        static::assertStringStartsWith(SatelliteIrradianceClient::ENDPOINT, $urls[0]);
        static::assertStringContainsString('models=eumetsat_lsa_saf_msg', $urls[0]);
        static::assertStringContainsString('temporal_resolution=native', $urls[0]);
        static::assertStringContainsString('hourly=global_tilted_irradiance', $urls[0]);
        static::assertStringContainsString('past_days=2', $urls[0]);
        static::assertStringContainsString('azimuth=-90', $urls[1]);
        static::assertStringContainsString('tilt=13', $urls[1]);

        static::assertSame(['south', 'east'], array_keys($series));
        static::assertSame(188.0, $series['south'][new DateTimeImmutable('2026-12-17T10:00:00Z')->getTimestamp()]);
        static::assertNull($series['south'][new DateTimeImmutable('2026-12-17T10:45:00Z')->getTimestamp()]);
    }

    public function testEmptyModelDisablesTheCorrection(): void
    {
        static::assertTrue(
            new SatelliteIrradianceClient(new MockHttpClient(), 48.0, 10.0, 'eumetsat_lsa_saf_msg')->isEnabled(),
        );
        static::assertFalse(new SatelliteIrradianceClient(new MockHttpClient(), 48.0, 10.0, '')->isEnabled());
    }

    public function testRateLimitReportsTheReasonFromTheResponseBody(): void
    {
        $client = new MockHttpClient(
            new JsonMockResponse([
                'error' => true,
                'reason' => 'Hourly API request limit exceeded. Please try again in the next hour.',
            ], ['http_code' => 429]),
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs(
            'Open-Meteo HTTP 429: Hourly API request limit exceeded. Please try again in the next hour.',
        );

        new SatelliteIrradianceClient($client, 48.0, 10.0, 'eumetsat_lsa_saf_msg')->fetch([
            'south' => new PlaneOfArray(0, 30),
        ]);
    }

    public function testRequestsThePlanesOneAfterAnother(): void
    {
        // Open-Meteo answers 429 "Too many concurrent requests" to parallel calls from one IP
        $requests = 0;
        $client = new MockHttpClient(static function () use (&$requests): JsonMockResponse {
            $requests++;

            return new JsonMockResponse(['error' => true, 'reason' => 'Invalid tilt'], ['http_code' => 400]);
        });

        try {
            new SatelliteIrradianceClient($client, 48.0, 10.0, 'eumetsat_lsa_saf_msg')->fetch([
                'south' => new PlaneOfArray(0, 30),
                'east' => new PlaneOfArray(-90, 30),
                'west' => new PlaneOfArray(90, 30),
            ]);
            static::fail('Expected an exception');
        } catch (RuntimeException $exception) {
            static::assertSame('Open-Meteo HTTP 400: Invalid tilt', $exception->getMessage());
        }

        static::assertSame(1, $requests);
    }
}
