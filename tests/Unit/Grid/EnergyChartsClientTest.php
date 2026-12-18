<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grid;

use App\Grid\EnergyChartsClient;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class EnergyChartsClientTest extends TestCase
{
    /** Real responses of 18.12.2026, 13:01 local */
    private const string FIXTURES = __DIR__ . '/../../Fixtures/energy-charts/';

    public function testParsesTheRealPriceResponse(): void
    {
        $urls = [];
        $client = new MockHttpClient(static function (string $_method, string $url) use (&$urls): MockResponse {
            $urls[] = $url;

            return new MockResponse((string) file_get_contents(self::FIXTURES . 'price.json'));
        });

        $prices = new EnergyChartsClient($client)->prices(
            new DateTimeImmutable('2026-12-18'),
            new DateTimeImmutable('2026-12-19'),
        );

        static::assertCount(96, $prices);
        static::assertContainsOnlyFloat($prices);
        static::assertStringContainsString('bzn=DE-LU', $urls[0]);
        static::assertStringContainsString('start=2026-12-18', $urls[0]);
        static::assertStringContainsString('end=2026-12-19', $urls[0]);
    }

    public function testParsesTheRealRenewableShareResponse(): void
    {
        $client = new MockHttpClient(new MockResponse((string) file_get_contents(self::FIXTURES
        . 'ren_share_forecast.json')));

        $shares = new EnergyChartsClient($client)->renewableShares();

        static::assertCount(96, $shares);
        foreach ($shares as $share) {
            static::assertGreaterThanOrEqual(0.0, $share);
            static::assertLessThanOrEqual(100.0, $share);
        }
    }

    public function testSkipsNullValues(): void
    {
        $client = new MockHttpClient(new JsonMockResponse([
            EnergyChartsClient::TIME_KEY => [1_766_052_000, 1_766_052_900],
            EnergyChartsClient::SHARE_KEY => [55.5, null],
        ]));

        static::assertSame([1_766_052_000 => 55.5], new EnergyChartsClient($client)->renewableShares());
    }

    public function testRejectsAPriceLicenceOtherThanCcBy(): void
    {
        $client = new MockHttpClient(new JsonMockResponse([
            EnergyChartsClient::LICENSE_KEY => 'Only for private and internal use',
            EnergyChartsClient::TIME_KEY => [1_766_052_000],
            EnergyChartsClient::PRICE_KEY => [80.0],
        ]));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs(
            'Energy-Charts price licence is not CC BY 4.0: Only for private and internal use',
        );

        new EnergyChartsClient($client)->prices(
            new DateTimeImmutable('2026-12-18'),
            new DateTimeImmutable('2026-12-19'),
        );
    }

    public function testRateLimitNamesRetryAfter(): void
    {
        $client = new MockHttpClient(new MockResponse('', [
            'http_code' => 429,
            'response_headers' => ['Retry-After' => '30'],
        ]));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs(
            'Energy-Charts HTTP 429 on ' . EnergyChartsClient::SHARE_PATH . ', Retry-After: 30',
        );

        new EnergyChartsClient($client)->renewableShares();
    }

    public function testOtherErrorsAndBrokenResponsesFail(): void
    {
        $failing = new EnergyChartsClient(new MockHttpClient(new MockResponse('', ['http_code' => 503])));
        try {
            $failing->renewableShares();
            static::fail('Expected an exception');
        } catch (RuntimeException $exception) {
            static::assertSame('Energy-Charts HTTP 503 on ' . EnergyChartsClient::SHARE_PATH, $exception->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs(
            'Energy-Charts response has no ' . EnergyChartsClient::TIME_KEY . '/' . EnergyChartsClient::SHARE_KEY,
        );
        new EnergyChartsClient(new MockHttpClient(new JsonMockResponse(['foo' => 1])))->renewableShares();
    }
}
