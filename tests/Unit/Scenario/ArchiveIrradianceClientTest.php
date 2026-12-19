<?php

declare(strict_types=1);

namespace App\Tests\Unit\Scenario;

use App\Estimation\PlaneOfArray;
use App\Scenario\ArchiveIrradianceClient;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ArchiveIrradianceClientTest extends TestCase
{
    public function testRequestsTheWholeYearHourlyPerPlane(): void
    {
        $fixture = (string) file_get_contents(__DIR__ . '/../../Fixtures/open-meteo/archive-gti.json');
        $urls = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (
            &$urls,
            $fixture,
        ): MockResponse {
            $urls[] = $url;

            return new MockResponse($fixture);
        });

        $series = new ArchiveIrradianceClient($client, 48.1789, 10.7578)->fetch([
            'south' => new PlaneOfArray(0, 30),
            'east' => new PlaneOfArray(-90, 13),
        ], 2025);

        static::assertCount(2, $urls);
        static::assertStringStartsWith('https://archive-api.open-meteo.com/v1/archive', $urls[0]);
        static::assertStringContainsString('start_date=2025-01-01', $urls[0]);
        static::assertStringContainsString('end_date=2025-12-31', $urls[0]);
        static::assertStringContainsString('hourly=global_tilted_irradiance', $urls[0]);
        static::assertStringContainsString('timezone=GMT', $urls[0]);
        static::assertStringContainsString('azimuth=-90', $urls[1]);
        static::assertSame(['south', 'east'], array_keys($series));
        static::assertCount(48, $series['south']);
        static::assertGreaterThan(
            300.0,
            $series['south'][new DateTimeImmutable('2025-01-01T11:00:00Z')->getTimestamp()],
        );
        static::assertNull($series['south'][new DateTimeImmutable('2025-01-01T13:00:00Z')->getTimestamp()]);
    }

    public function testErrorsAreRaised(): void
    {
        $client = new MockHttpClient(
            new JsonMockResponse(['error' => true, 'reason' => 'Invalid date'], [
                'http_code' => 400,
            ]),
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid date');
        new ArchiveIrradianceClient($client, 48.1789, 10.7578)->fetch(['south' => new PlaneOfArray(0, 30)], 2025);
    }
}
