<?php

declare(strict_types=1);

namespace App\Tests\Unit\Estimation;

use App\Estimation\OpenMeteoClient;
use App\Estimation\PlaneOfArray;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OpenMeteoClientTest extends TestCase
{
    public function testRequestsOnePlanePerCallAndParsesSeries(): void
    {
        $fixture = (string) file_get_contents(__DIR__ . '/../../Fixtures/open-meteo/gti.json');
        $urls = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (
            &$urls,
            $fixture,
        ): MockResponse {
            $urls[] = $url;

            return new MockResponse($fixture);
        });

        $series = new OpenMeteoClient($client, 48.1789, 10.7578)->fetch([
            'south' => new PlaneOfArray(0, 30),
            'east' => new PlaneOfArray(-90, 13, 0.5),
        ]);

        static::assertCount(2, $urls);
        static::assertStringContainsString('minutely_15=global_tilted_irradiance', $urls[1]);
        static::assertStringContainsString('azimuth=-90', $urls[1]);
        static::assertStringContainsString('tilt=13', $urls[1]);
        static::assertStringContainsString('latitude=48.1789', $urls[0]);
        static::assertStringContainsString('timezone=GMT', $urls[0]);
        static::assertSame(['south', 'east'], array_keys($series));
        static::assertCount(384, $series['south']);

        $noonUtc = new DateTimeImmutable('2026-12-17T11:15:00Z')->getTimestamp();
        static::assertGreaterThan(400.0, $series['south'][$noonUtc]);
        static::assertNull($series['south'][new DateTimeImmutable('2026-12-18T23:45:00Z')->getTimestamp()]);
    }

    public function testNegativeValuesAreClampedAndBrokenTimesSkipped(): void
    {
        $series = new OpenMeteoClient(new MockHttpClient(), 48.0, 10.0)->parse([
            'minutely_15' => ['time' => ['2026-12-17T12:00', 'kaputt', 7], 'global_tilted_irradiance' => [-3, 5, 1]],
        ]);

        static::assertSame([new DateTimeImmutable('2026-12-17T12:00:00Z')->getTimestamp() => 0.0], $series);
    }

    public function testRateLimitReportsTheReasonFromTheResponseBody(): void
    {
        $client = new MockHttpClient(
            new JsonMockResponse([
                'error' => true,
                'reason' => 'Daily API request limit exceeded. Please try again tomorrow.',
            ], ['http_code' => 429]),
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs(
            'Open-Meteo HTTP 429: Daily API request limit exceeded. Please try again tomorrow.',
        );

        new OpenMeteoClient($client, 48.0, 10.0)->fetch(['south' => new PlaneOfArray(0, 30)]);
    }

    public function testRateLimitReasonSurvivesTheOtherPendingRequests(): void
    {
        $body = ['error' => true, 'reason' => 'Daily API request limit exceeded. Please try again tomorrow.'];
        $client = new MockHttpClient([
            new JsonMockResponse($body, ['http_code' => 429]),
            new JsonMockResponse($body, ['http_code' => 429]),
            new JsonMockResponse($body, ['http_code' => 429]),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs(
            'Open-Meteo HTTP 429: Daily API request limit exceeded. Please try again tomorrow.',
        );

        new OpenMeteoClient($client, 48.0, 10.0)->fetch([
            'south' => new PlaneOfArray(0, 30),
            'east' => new PlaneOfArray(-90, 30),
            'west' => new PlaneOfArray(90, 30),
        ]);
    }

    public function testErrorWithoutReasonReportsTheStatusCode(): void
    {
        $client = new MockHttpClient(new MockResponse('<html>Bad Gateway</html>', ['http_code' => 502]));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Open-Meteo HTTP 502: no reason given');

        new OpenMeteoClient($client, 48.0, 10.0)->fetch(['south' => new PlaneOfArray(0, 30)]);
    }

    public function testInvalidResponseFails(): void
    {
        $client = new OpenMeteoClient(
            new MockHttpClient(new JsonMockResponse(['error' => true, 'reason' => 'x'])),
            48.0,
            10.0,
        );

        $this->expectException(RuntimeException::class);
        $client->fetch(['s' => new PlaneOfArray(0, 30)]);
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
            new OpenMeteoClient($client, 48.0, 10.0)->fetch([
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
