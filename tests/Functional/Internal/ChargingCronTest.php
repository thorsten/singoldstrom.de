<?php

declare(strict_types=1);

namespace App\Tests\Functional\Internal;

use App\Charging\Live\ChargingLiveClient;
use App\Tests\Functional\EstimationTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ChargingCronTest extends EstimationTestCase
{
    private static function mockMobiData(MockResponse ...$responses): void
    {
        static::getContainer()->set(
            ChargingLiveClient::class,
            new ChargingLiveClient(
                new MockHttpClient($responses),
                'https://api.mobidata-bw.de/ocpdb',
                48.1789,
                10.7578,
                5.0,
                ['datex2_ecomovement', 'datex2_ewe'],
            ),
        );
    }

    public function testRequiresCronToken(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/internal/cron/charging?token=wrong');
        static::assertResponseStatusCodeSame(401);
        $client->request('GET', '/api/internal/cron/charging?token=test-import-token');
        static::assertResponseStatusCodeSame(401);
    }

    public function testRunsTheUpdate(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        $fixtures = __DIR__ . '/../../Fixtures/mobidata/';
        self::mockMobiData(
            new MockResponse((string) file_get_contents($fixtures . 'locations-page1.json')),
            new MockResponse((string) file_get_contents($fixtures . 'locations-page2.json')),
        );

        $client->request('GET', '/api/internal/cron/charging?token=test-cron-token');

        static::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        static::assertSame('success', $data['status']);
        static::assertSame(5, $data['rowCount']);
    }

    public function testReportsFailureWith502(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        self::mockMobiData(new MockResponse('', ['http_code' => 500]));

        $client->request('GET', '/api/internal/cron/charging?token=test-cron-token');

        static::assertResponseStatusCodeSame(502);
    }
}
