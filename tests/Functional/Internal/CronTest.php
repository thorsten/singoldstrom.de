<?php

declare(strict_types=1);

namespace App\Tests\Functional\Internal;

use App\Entity\DailyGeneration;
use App\Entity\GenerationEstimate;
use App\Entity\GridForecast;
use App\Entity\GridSignal;
use App\Entity\ImportRun;
use App\Entity\OrientationBucket;
use App\Enum\ImportStatus;
use App\Enum\ImportType;
use App\Tests\Functional\EstimationTestCase;
use App\Tests\Functional\EvShare\EvShareUpdaterTest;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\Clock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class CronTest extends EstimationTestCase
{
    private static function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    public function testMastrImportBuildsOrientationBuckets(): void
    {
        static::bootKernel();
        self::importMastrFixture();

        $buckets = self::em()->getRepository(OrientationBucket::class)->findAll();
        $byPlane = [];
        foreach ($buckets as $bucket) {
            $byPlane[$bucket->azimuthDeg . '/' . $bucket->tiltDeg . '/' . $bucket->factor] = $bucket->totalKwp;
        }

        // Operating units of the fixture: S/30 (9.86 + 749.5), EW/13 (14.4 split), SW/90 (0.8), E/3 (6.2)
        static::assertEqualsWithDelta(759.36, $byPlane['0/30/1'], 0.001);
        static::assertEqualsWithDelta(7.2, $byPlane['-90/13/1'], 0.001);
        static::assertEqualsWithDelta(7.2, $byPlane['90/13/1'], 0.001);
        static::assertEqualsWithDelta(0.8, $byPlane['45/90/1'], 0.001);
        static::assertEqualsWithDelta(6.2, $byPlane['-90/3/1'], 0.001);
        static::assertCount(5, $buckets);
    }

    public function testCronRequiresToken(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/internal/cron/irradiance?token=wrong');
        static::assertResponseStatusCodeSame(401);

        // The import token does not open cron endpoints
        $client->request('GET', '/api/internal/cron/irradiance?token=test-import-token');
        static::assertResponseStatusCodeSame(401);
    }

    public function testCronStoresEstimatesIdempotently(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo();

        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        static::assertSame('success', $data['status']);
        // 384 quarter hours, the last one is null in every series
        static::assertSame(383, $data['rowCount']);

        // Second run updates instead of inserting
        $client->request('POST', '/api/internal/cron/irradiance', server: [
            'HTTP_AUTHORIZATION' => 'Bearer test-cron-token',
        ]);
        static::assertResponseIsSuccessful();

        $repository = self::em()->getRepository(GenerationEstimate::class);
        static::assertSame(383, $repository->count());

        $noon = $repository->findOneBy(['timestamp' => new DateTimeImmutable('2026-12-17 11:15:00')]);
        static::assertInstanceOf(GenerationEstimate::class, $noon);
        // ≈ 759 kWp × ~420 W/m² × 0.8 plus the small buckets
        static::assertEqualsWithDelta(262.0, $noon->estimatedKw, 15.0);
        static::assertSame('open-meteo', $noon->source);
    }

    public function testCronReportsFailures(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        self::mockOpenMeteo(new MockResponse('', ['http_code' => 503]));

        // No buckets yet
        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseStatusCodeSame(502);

        // Open-Meteo down
        self::importMastrFixture();
        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseStatusCodeSame(502);

        $run = self::em()
            ->getRepository(ImportRun::class)
            ->findOneBy(['type' => ImportType::Irradiance], ['id' => 'DESC']);
        static::assertInstanceOf(ImportRun::class, $run);
        static::assertSame(ImportStatus::Failed, $run->status);
    }

    public function testSatelliteCorrectsThePastOncePerHourAndIsNotOverwritten(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo();

        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseIsSuccessful();

        $run = self::latestRun();
        static::assertStringContainsString('corrected by satellite', (string) $run->message);

        $repository = self::em()->getRepository(GenerationEstimate::class);
        $corrected = $repository->findOneBy(['timestamp' => new DateTimeImmutable('2026-12-17 10:00:00')]);
        static::assertInstanceOf(GenerationEstimate::class, $corrected);
        static::assertSame('satellite', $corrected->source);
        $correctedKw = $corrected->estimatedKw;

        // Missing scan: the model value stays
        $missing = $repository->findOneBy(['timestamp' => new DateTimeImmutable('2026-12-17 10:45:00')]);
        static::assertInstanceOf(GenerationEstimate::class, $missing);
        static::assertSame('open-meteo', $missing->source);
        // The fixture halves the irradiance, so the corrected value is about half the model value
        static::assertEqualsWithDelta($missing->estimatedKw / 2, $correctedKw, $missing->estimatedKw * 0.15);
        // The model value is kept next to the correction; an uncorrected row has none
        static::assertNotNull($corrected->modelKw);
        static::assertGreaterThan($correctedKw * 1.5, $corrected->modelKw);
        static::assertNull($missing->modelKw);
        $modelKw = $corrected->modelKw;

        // A quarter past: forecast only (no satellite message), and it must not overwrite the correction
        static::mockTime('2026-12-17 11:15:00 UTC');
        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseIsSuccessful();
        static::assertStringNotContainsString('satellite', (string) self::latestRun()->message);

        self::em()->clear();
        $again = $repository->findOneBy(['timestamp' => new DateTimeImmutable('2026-12-17 10:00:00')]);
        static::assertInstanceOf(GenerationEstimate::class, $again);
        static::assertSame('satellite', $again->source);
        static::assertSame($correctedKw, $again->estimatedKw);

        // The next correction replaces a satellite value: the first model value stays
        static::mockTime('2026-12-17 12:00:00 UTC');
        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseIsSuccessful();
        static::assertStringContainsString('corrected by satellite', (string) self::latestRun()->message);
        self::em()->clear();
        $later = $repository->findOneBy(['timestamp' => new DateTimeImmutable('2026-12-17 10:00:00')]);
        static::assertInstanceOf(GenerationEstimate::class, $later);
        static::assertSame($modelKw, $later->modelKw);

        // The day carries both sums: the model alone would have given more than the corrected day
        $day = self::em()
            ->getRepository(DailyGeneration::class)
            ->findOneBy(['day' => new DateTimeImmutable('2026-12-17')]);
        static::assertInstanceOf(DailyGeneration::class, $day);
        static::assertTrue($day->corrected);
        static::assertNotNull($day->modelEnergyKwh);
        static::assertGreaterThan($day->energyKwh, $day->modelEnergyKwh);
    }

    public function testSatelliteFailureDoesNotFailTheRun(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo(satellite: new MockResponse('', ['http_code' => 503]));

        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseIsSuccessful();

        $run = self::latestRun();
        static::assertSame(ImportStatus::Success, $run->status);
        static::assertStringContainsString('satellite correction failed', (string) $run->message);
    }

    public function testRateLimitedRunWaitsForTheNextMinuteAndRetriesOnce(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        // The fixture has 5 planes, requested one after another: the first request is rate limited (which ends the
        // attempt), the retry requests all 5
        $requests = 0;
        self::mockForecast(1, $requests);

        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseIsSuccessful();

        static::assertSame(6, $requests);
        static::assertEquals(new DateTimeImmutable('2026-12-17 11:01:10 UTC'), Clock::get()->now());
        static::assertStringContainsString('retried after HTTP 429', (string) self::latestRun()->message);
    }

    public function testPersistentRateLimitFailsWithTheReasonAfterOneRetry(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        $requests = 0;
        self::mockForecast(PHP_INT_MAX, $requests);

        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseStatusCodeSame(502);

        static::assertSame(2, $requests);
        $run = self::latestRun();
        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertStringStartsWith(
            'Open-Meteo HTTP 429: Minutely API request limit exceeded.',
            (string) $run->message,
        );
    }

    public function testOverloadedServiceIsRetriedOnce(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        $requests = 0;
        self::mockForecast(1, $requests, 503, 'The service is overloaded');

        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseIsSuccessful();

        static::assertSame(6, $requests);
        static::assertStringContainsString('retried after HTTP 503', (string) self::latestRun()->message);
    }

    public function testOtherServerErrorsAreNotRetried(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        $requests = 0;
        self::mockForecast(PHP_INT_MAX, $requests, 500, 'Internal error');

        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseStatusCodeSame(502);

        static::assertSame(1, $requests);
        static::assertEquals(new DateTimeImmutable(self::NOW), Clock::get()->now());
    }

    public function testGridFailureDoesNotFailTheRun(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo(energyCharts: new MockHttpClient(new MockResponse('', ['http_code' => 503])));

        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseIsSuccessful();

        $run = self::latestRun();
        static::assertSame(ImportStatus::Success, $run->status);
        static::assertStringContainsString(', grid signals failed: Energy-Charts HTTP 503', (string) $run->message);
    }

    public function testGridSignalsAreFetchedEvenIfOpenMeteoFails(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo(new MockResponse('', ['http_code' => 503]));

        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseStatusCodeSame(502);

        $run = self::latestRun();
        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertStringContainsString(', market days updated', (string) $run->message);
        static::assertStringEndsWith(', daily figures updated', (string) $run->message);
        static::assertSame(192, self::em()->getRepository(GridSignal::class)->count());
    }

    /**
     * Forecast mock whose first $failing requests answer with $status and an Open-Meteo reason; $requests counts all
     * requests.
     */
    private static function mockForecast(
        int $failing,
        int &$requests,
        int $status = 429,
        string $reason = 'Minutely API request limit exceeded.',
    ): void {
        $fixture = (string) file_get_contents(__DIR__ . '/../../Fixtures/open-meteo/gti.json');
        $http = new MockHttpClient(static function () use (
            &$requests,
            $failing,
            $status,
            $reason,
            $fixture,
        ): MockResponse {
            return (
                $requests++ < $failing
                    ? new JsonMockResponse(['error' => true, 'reason' => $reason], ['http_code' => $status])
                    : new MockResponse($fixture)
            );
        });
        self::mockOpenMeteo(forecast: $http);
    }

    private static function latestRun(): ImportRun
    {
        $run = self::em()
            ->getRepository(ImportRun::class)
            ->findOneBy(['type' => ImportType::Irradiance], ['id' => 'DESC']);
        static::assertInstanceOf(ImportRun::class, $run);

        return $run;
    }

    public function testEvShareCronNeedsTheCronTokenAndStoresRows(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $client->request('GET', '/api/internal/cron/ev-share?token=wrong');
        static::assertResponseStatusCodeSame(401);

        EvShareUpdaterTest::mockKba();
        $client->request('GET', '/api/internal/cron/ev-share?token=test-cron-token');
        static::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        static::assertSame('success', $data['status']);
        static::assertSame(3, $data['rowCount']);
    }

    public function testEvShareCronReportsFailures(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        EvShareUpdaterTest::mockKba([new JsonMockResponse(['error' => ['message' => 'down']])]);

        $client->request('GET', '/api/internal/cron/ev-share?token=test-cron-token');
        static::assertResponseStatusCodeSame(502);
    }

    public function testWeatherFailureDoesNotChangeTheIrradianceResponse(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo(weather: new MockHttpClient(new MockResponse('', ['http_code' => 503])));

        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');

        static::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        static::assertIsArray($data);
        static::assertSame('success', $data['status']);
        $weather = self::em()->getRepository(ImportRun::class)->findOneBy(['type' => ImportType::Weather]);
        static::assertInstanceOf(ImportRun::class, $weather);
        static::assertSame(ImportStatus::Failed, $weather->status);
    }

    public function testForecastIsStoredByTheCronAndItsFailureDoesNotChangeTheResponse(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        // The client can be set only once per kernel: the forecast endpoint breaks through this switch
        $broken = false;
        self::mockOpenMeteo(energyCharts: new MockHttpClient(static function (string $_method, string $url) use (
            &$broken,
        ): MockResponse {
            return (
                $broken && str_contains($url, '/public_power_forecast')
                    ? new MockResponse('', ['http_code' => 503])
                    : self::energyChartsResponse($url)
            );
        }));

        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');

        static::assertResponseIsSuccessful();
        $forecasts = self::em()->getRepository(GridForecast::class);
        $before = $forecasts->count();
        static::assertGreaterThan(0, $before);

        static::mockTime('2026-12-17 12:15:00 UTC');
        $broken = true;
        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');

        static::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        static::assertIsArray($data);
        static::assertSame('success', $data['status']);
        static::assertSame($before, $forecasts->count());
    }
}
