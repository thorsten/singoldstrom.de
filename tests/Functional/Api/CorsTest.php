<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

/**
 * The public API may be read from any origin; internal endpoints and pages never get the header.
 */
final class CorsTest extends ApiTestCase
{
    private const string HEADER = 'Access-Control-Allow-Origin';

    public function testPublicApiAllowsAnyOrigin(): void
    {
        $this->world(withEstimates: false);
        $this->client->request('GET', '/api/summary', server: ['HTTP_ORIGIN' => 'https://example.org']);

        static::assertResponseIsSuccessful();
        static::assertResponseHeaderSame(self::HEADER, '*');
    }

    public function testErrorsOfThePublicApiAllowAnyOriginToo(): void
    {
        $this->world(withEstimates: false);
        $this->client->request('GET', '/api/data/unknown.csv');

        static::assertResponseStatusCodeSame(404);
        static::assertResponseHeaderSame(self::HEADER, '*');
    }

    public function testInternalApiDoesNotAllowOtherOrigins(): void
    {
        $this->world(withEstimates: false);
        self::mockOpenMeteo();
        $this->client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseIsSuccessful();
        static::assertFalse($this->client->getResponse()->headers->has(self::HEADER));

        $this->client->request('GET', '/api/internal/cron/irradiance?token=wrong');
        static::assertFalse($this->client->getResponse()->headers->has(self::HEADER));
    }

    public function testPagesDoNotGetTheHeader(): void
    {
        $this->world(withEstimates: false);
        $this->client->request('GET', '/');

        static::assertResponseIsSuccessful();
        static::assertFalse($this->client->getResponse()->headers->has(self::HEADER));
    }

    public function testOtherMethodsDoNotGetTheHeader(): void
    {
        $this->world(withEstimates: false);
        $this->client->request('POST', '/api/summary');

        static::assertFalse($this->client->getResponse()->headers->has(self::HEADER));
    }
}
