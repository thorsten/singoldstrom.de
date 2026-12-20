<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grid;

use App\Grid\EnergyChartsClient;
use App\Grid\PriceHistoryProvider;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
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
        // The real response of 18.12.2026 is in €/MWh: 122.86 to 186.95, that is 12.3 to 18.7 ct/kWh
        static::assertSame(122.86, min($prices));
        static::assertSame(186.95, max($prices));
        static::assertSame(12.3, PriceHistoryProvider::centsPerKwh(min($prices)));
        static::assertSame(18.7, PriceHistoryProvider::centsPerKwh(max($prices)));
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
            EnergyChartsClient::UNIT_KEY => EnergyChartsClient::PRICE_UNIT,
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

    #[DataProvider('units')]
    public function testAcceptsOnlyPricesInEuroPerMegawattHour(?string $unit, bool $accepted): void
    {
        $client = new MockHttpClient(new JsonMockResponse(array_filter(
            [
                EnergyChartsClient::LICENSE_KEY => 'CC BY 4.0',
                EnergyChartsClient::UNIT_KEY => $unit,
                EnergyChartsClient::TIME_KEY => [1_766_052_000],
                EnergyChartsClient::PRICE_KEY => [80.0],
            ],
            static fn(mixed $value): bool => null !== $value,
        )));

        if (!$accepted) {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessageIs('Energy-Charts price unit is not EUR / MWh: ' . ($unit ?? 'missing'));
        }

        $prices = new EnergyChartsClient($client)->prices(
            new DateTimeImmutable('2026-12-18'),
            new DateTimeImmutable('2026-12-19'),
        );

        static::assertSame([1_766_052_000 => 80.0], $prices);
    }

    /**
     * @return iterable<string, array{?string, bool}>
     */
    public static function units(): iterable
    {
        yield 'as delivered' => ['EUR / MWh', true];
        yield 'without spaces, lower case' => ['eur/mwh', true];
        yield 'already in ct/kWh' => ['ct / kWh', false];
        yield 'missing' => [null, false];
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

    public function testParsesTheRealTrafficLightResponse(): void
    {
        $urls = [];
        $client = new MockHttpClient(static function (string $_method, string $url) use (&$urls): MockResponse {
            $urls[] = $url;

            return new MockResponse((string) file_get_contents(self::FIXTURES . 'signal.json'));
        });

        $lights = new EnergyChartsClient($client)->trafficLights('86830');

        static::assertCount(96, $lights);
        static::assertSame([2], array_values(array_unique($lights)));
        static::assertStringContainsString('/signal?', $urls[0]);
        static::assertStringContainsString('country=de', $urls[0]);
        static::assertStringContainsString('postal_code=86830', $urls[0]);
    }

    public function testDropsUnknownTrafficLightValues(): void
    {
        $client = new MockHttpClient(new JsonMockResponse([
            EnergyChartsClient::TIME_KEY => [1_766_052_000, 1_766_052_900, 1_766_053_800, 1_766_054_700],
            EnergyChartsClient::SIGNAL_KEY => [-1, 3, 1.5, 0],
        ]));

        static::assertSame(
            [1_766_052_000 => -1, 1_766_054_700 => 0],
            new EnergyChartsClient($client)->trafficLights('86830'),
        );
    }

    public function testTrafficLightNeedsTheSignalField(): void
    {
        $client = new MockHttpClient(new JsonMockResponse([EnergyChartsClient::TIME_KEY => [1_766_052_000]]));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Energy-Charts response has no unix_seconds/signal');

        new EnergyChartsClient($client)->trafficLights('86830');
    }
}
