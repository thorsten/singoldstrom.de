<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grid;

use App\Grid\EnergyChartsGridClient;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class EnergyChartsGridClientTest extends TestCase
{
    /** Real responses of 20.12.2026, 08:09 UTC */
    private const string FIXTURES = __DIR__ . '/../../Fixtures/energy-charts/';

    public function testParsesTheRealPublicPowerResponse(): void
    {
        $urls = [];
        $client = new MockHttpClient(static function (string $_method, string $url) use (&$urls): MockResponse {
            $urls[] = $url;

            return new MockResponse((string) file_get_contents(self::FIXTURES . 'public_power.json'));
        });

        $power = new EnergyChartsGridClient($client)->publicPower(
            new DateTimeImmutable('2026-12-20 23:20 UTC'),
            new DateTimeImmutable('2026-12-21 05:20 UTC'),
        );

        // An explicit window: without it the API answers with the current day only, which is empty after midnight
        static::assertStringContainsString(
            '/public_power?country=de&start=2026-12-20T23:20Z&end=2026-12-21T05:20Z',
            $urls[0],
        );
        static::assertCount(31, $power['times']);
        static::assertCount(21, $power['series']);
        static::assertSame(10813.6, $power['series']['Wind onshore'][30]);
        static::assertSame(46278.7, $power['series']['Load'][30]);
    }

    public function testKeepsNullsInPublicPowerSeries(): void
    {
        $client = new MockHttpClient(new MockResponse((string) file_get_contents(self::FIXTURES
        . 'public_power_trailing_nulls.json')));

        $power = new EnergyChartsGridClient($client)->publicPower(
            new DateTimeImmutable('2026-12-20 23:20 UTC'),
            new DateTimeImmutable('2026-12-21 05:20 UTC'),
        );

        static::assertNull($power['series']['Solar'][30]);
        static::assertNull($power['series']['Fossil gas'][29]);
    }

    public function testRejectsPublicPowerWithoutSeries(): void
    {
        $client = new MockHttpClient(new JsonMockResponse([EnergyChartsGridClient::TIME_KEY => [1_766_052_000]]));

        $this->expectException(RuntimeException::class);
        new EnergyChartsGridClient($client)->publicPower(
            new DateTimeImmutable('2026-12-20 23:20 UTC'),
            new DateTimeImmutable('2026-12-21 05:20 UTC'),
        );
    }

    public function testRejectsPublicPowerSeriesOfTheWrongLength(): void
    {
        $client = new MockHttpClient(new JsonMockResponse([
            EnergyChartsGridClient::TIME_KEY => [1_766_052_000, 1_766_052_900],
            'production_types' => [['name' => 'Solar', 'data' => [1.0]]],
        ]));

        $this->expectException(RuntimeException::class);
        new EnergyChartsGridClient($client)->publicPower(
            new DateTimeImmutable('2026-12-20 23:20 UTC'),
            new DateTimeImmutable('2026-12-21 05:20 UTC'),
        );
    }
}
