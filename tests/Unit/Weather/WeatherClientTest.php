<?php

declare(strict_types=1);

namespace App\Tests\Unit\Weather;

use App\Weather\WeatherClient;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class WeatherClientTest extends TestCase
{
    public function testForecastAsksForHourlyTemperatureInGmt(): void
    {
        $requested = '';
        $client = new MockHttpClient(static function (string $_method, string $url) use (
            &$requested,
        ): JsonMockResponse {
            $requested = $url;

            return new JsonMockResponse([
                'hourly' => [
                    'time' => ['2026-12-17T00:00', '2026-12-17T01:00', '2026-12-17T02:00', 'broken'],
                    'temperature_2m' => [1.5, null, -0.5, 3.0],
                ],
            ]);
        });

        $values = new WeatherClient($client, 48.18, 10.76)->forecast();

        static::assertStringStartsWith(WeatherClient::FORECAST, $requested);
        static::assertStringContainsString('hourly=temperature_2m', $requested);
        static::assertStringContainsString('timezone=GMT', $requested);
        static::assertStringContainsString('past_days=2', $requested);
        static::assertStringContainsString('forecast_days=2', $requested);
        $midnight = new DateTimeImmutable('2026-12-17 00:00 UTC')->getTimestamp();
        static::assertSame([$midnight => 1.5, $midnight + 7200 => -0.5], $values);
    }

    public function testArchiveAsksForTheDateRange(): void
    {
        $requested = '';
        $client = new MockHttpClient(static function (string $_method, string $url) use (
            &$requested,
        ): JsonMockResponse {
            $requested = $url;

            return new JsonMockResponse(['hourly' => ['time' => ['2025-01-01T00:00'], 'temperature_2m' => [-3]]]);
        });

        $values = new WeatherClient($client, 48.18, 10.76)->archive(
            new DateTimeImmutable('2025-01-01 UTC'),
            new DateTimeImmutable('2026-12-11 UTC'),
        );

        static::assertStringStartsWith(WeatherClient::ARCHIVE, $requested);
        static::assertStringContainsString('start_date=2025-01-01', $requested);
        static::assertStringContainsString('end_date=2026-12-11', $requested);
        static::assertSame([new DateTimeImmutable('2025-01-01 00:00 UTC')->getTimestamp() => -3.0], $values);
    }

    public function testBrokenAnswerThrows(): void
    {
        $this->expectException(RuntimeException::class);

        new WeatherClient(new MockHttpClient(new JsonMockResponse(['hourly' => []])), 48.18, 10.76)->forecast();
    }
}
