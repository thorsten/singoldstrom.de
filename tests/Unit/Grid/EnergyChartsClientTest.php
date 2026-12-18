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
