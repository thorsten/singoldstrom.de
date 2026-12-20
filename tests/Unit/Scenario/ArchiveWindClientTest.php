<?php

declare(strict_types=1);

namespace App\Tests\Unit\Scenario;

use App\Scenario\ArchiveWindClient;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ArchiveWindClientTest extends TestCase
{
    public function testRequestsTheWholeYearOfWindAt100Metres(): void
    {
        // Real answer of 20.12.2026 for 1 and 2 January 2025
        $fixture = (string) file_get_contents(__DIR__ . '/../../Fixtures/open-meteo/archive-wind.json');
        $urls = [];
        $client = new MockHttpClient(static function (string $_method, string $url) use (
            &$urls,
            $fixture,
        ): MockResponse {
            $urls[] = $url;

            return new MockResponse($fixture);
        });

        $series = new ArchiveWindClient($client, 48.1789, 10.7578)->fetch(2025);

        static::assertCount(1, $urls);
        static::assertStringStartsWith('https://archive-api.open-meteo.com/v1/archive', $urls[0]);
        static::assertStringContainsString('hourly=wind_speed_100m', $urls[0]);
        static::assertStringContainsString('wind_speed_unit=ms', $urls[0]);
        static::assertStringContainsString('start_date=2025-01-01', $urls[0]);
        static::assertStringContainsString('end_date=2025-12-31', $urls[0]);
        static::assertStringContainsString('timezone=GMT', $urls[0]);
        static::assertCount(48, $series);
        static::assertSame(10.58, $series[new DateTimeImmutable('2025-01-01T00:00:00Z')->getTimestamp()]);
        static::assertSame(10.59, $series[new DateTimeImmutable('2025-01-01T01:00:00Z')->getTimestamp()]);
    }

    public function testKeepsMissingValuesAsNull(): void
    {
        $client = new MockHttpClient(new JsonMockResponse([
            'hourly' => [
                'time' => ['2025-01-01T00:00', '2025-01-01T01:00', 'broken'],
                'wind_speed_100m' => [4.5, null, 3.0],
            ],
        ]));

        $series = new ArchiveWindClient($client, 48.1789, 10.7578)->fetch(2025);

        static::assertSame([4.5, null], array_values($series));
    }

    public function testAnAnswerWithoutTheSeriesIsAnError(): void
    {
        $client = new MockHttpClient(new JsonMockResponse(['hourly' => ['time' => ['2025-01-01T00:00']]]));

        $this->expectException(RuntimeException::class);
        new ArchiveWindClient($client, 48.1789, 10.7578)->fetch(2025);
    }

    public function testErrorsAreRaisedWithTheReason(): void
    {
        $client = new MockHttpClient(
            new JsonMockResponse(['error' => true, 'reason' => 'Invalid date'], [
                'http_code' => 400,
            ]),
        );

        try {
            new ArchiveWindClient($client, 48.1789, 10.7578)->fetch(2025);
            static::fail('Expected RuntimeException');
        } catch (RuntimeException $exception) {
            static::assertStringContainsString('Invalid date', $exception->getMessage());
        }
    }
}
