<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grid;

use App\Api\LocalTime;
use App\Grid\EnergyChartsFrequencyClient;
use App\Grid\FrequencyProvider;
use App\Grid\FrequencyUnavailableException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class FrequencyProviderTest extends TestCase
{
    /** Real answer of 20.12.2026: the last reading is from 08:06:53 UTC, fetched 155 s later */
    private const string FIXTURE = __DIR__ . '/../../Fixtures/energy-charts/frequency.json';
    private const string NOW = '2026-12-20 08:09:28 UTC';

    /** @var list<string> */
    private array $urls = [];

    /** @var list<MockResponse|null> null answers with the fixture */
    private array $answers = [];

    private MockClock $clock;

    /** @var (callable(): void)|null runs while the request to Energy-Charts is under way */
    private $duringRequest = null;

    /** @var list<array<array-key, mixed>> */
    private array $options = [];

    private function provider(): FrequencyProvider
    {
        $this->clock = new MockClock(self::NOW);
        $client = new MockHttpClient(function (string $_method, string $url, array $options): MockResponse {
            $this->urls[] = $url;
            $this->options[] = $options;
            if (null !== $this->duringRequest) {
                ($this->duringRequest)();
            }

            return array_shift($this->answers) ?? new MockResponse((string) file_get_contents(self::FIXTURE));
        });

        return new FrequencyProvider(
            new EnergyChartsFrequencyClient($client),
            new ArrayAdapter(),
            new LocalTime($this->clock, 'Europe/Berlin'),
            region: 'DE-Freiburg',
            windowSeconds: 300,
            cacheSeconds: 30,
            staleSeconds: 300,
            scaleMinHz: 49.8,
            scaleMaxHz: 50.2,
            normalMhz: 20,
            fullReserveMhz: 200,
        );
    }

    public function testServesTheNewestReading(): void
    {
        $frequency = $this->provider()->frequency();

        static::assertSame(50.023, $frequency['hz']);
        static::assertSame(23, $frequency['deviationMhz']);
        static::assertSame('2026-12-20T09:06:53+01:00', $frequency['timestamp']);
        static::assertSame(155, $frequency['ageSeconds']);
        static::assertLessThanOrEqual($frequency['hz'], $frequency['minHz']);
        static::assertGreaterThanOrEqual($frequency['hz'], $frequency['maxHz']);
        static::assertSame(
            ['minHz' => 49.8, 'maxHz' => 50.2, 'normalMhz' => 20, 'fullReserveMhz' => 200],
            $frequency['scale'],
        );
        static::assertStringContainsString('region=DE-Freiburg', $this->urls[0]);
        static::assertStringContainsString('start=2026-12-20T07:59Z', $this->urls[0]);
        static::assertStringContainsString('end=2026-12-20T08:10Z', $this->urls[0]);
    }

    public function testSecondCallWithin30SecondsHitsTheCache(): void
    {
        $provider = $this->provider();
        $provider->frequency();
        $this->clock->sleep(20);

        $frequency = $provider->frequency();

        static::assertCount(1, $this->urls);
        static::assertSame(175, $frequency['ageSeconds']);
    }

    public function testRefetchesAfterTheCacheExpired(): void
    {
        $provider = $this->provider();
        $provider->frequency();
        $this->clock->sleep(31);

        $provider->frequency();

        static::assertCount(2, $this->urls);
    }

    public function testServesTheLastValueWhenTheApiFails(): void
    {
        $provider = $this->provider();
        $this->answers = [null, new MockResponse('', ['http_code' => 500])];
        $provider->frequency();
        $this->clock->sleep(31);

        $frequency = $provider->frequency();

        static::assertCount(2, $this->urls);
        static::assertSame(50.023, $frequency['hz']);
    }

    public function testDoesNotHammerAFailingApi(): void
    {
        $provider = $this->provider();
        $this->answers = [null, new MockResponse('', ['http_code' => 500])];
        $provider->frequency();
        $this->clock->sleep(31);
        $provider->frequency();
        $this->clock->sleep(10);

        $provider->frequency();

        static::assertCount(2, $this->urls);
    }

    public function testGivesUpWhenTheLastValueIsTooOld(): void
    {
        $provider = $this->provider();
        $this->answers = [null, new MockResponse('', ['http_code' => 500])];
        $provider->frequency();
        $this->clock->sleep(301);

        $this->expectException(FrequencyUnavailableException::class);
        $provider->frequency();
    }

    public function testFailsWithoutAnyValueAndWaitsBeforeTheNextTry(): void
    {
        $provider = $this->provider();
        $this->answers = [new MockResponse('', ['http_code' => 500])];
        try {
            $provider->frequency();
            static::fail('Expected FrequencyUnavailableException');
        } catch (FrequencyUnavailableException) {
        }
        $this->clock->sleep(5);

        try {
            $provider->frequency();
            static::fail('Expected FrequencyUnavailableException');
        } catch (FrequencyUnavailableException) {
        }

        static::assertCount(1, $this->urls);
    }

    public function testAVisitorArrivingDuringTheFetchDoesNotFetchAgain(): void
    {
        $provider = $this->provider();
        $provider->frequency();
        $this->clock->sleep(31);
        $concurrent = null;
        $this->duringRequest = function () use ($provider, &$concurrent): void {
            $this->duringRequest = null;
            $concurrent = $provider->frequency();
        };

        $provider->frequency();

        static::assertCount(2, $this->urls);
        // The second visitor gets the last value instead of waiting for Energy-Charts
        static::assertIsArray($concurrent);
        static::assertSame(50.023, $concurrent['hz']);
    }

    public function testAVisitorArrivingDuringTheFirstFetchGetsNoValueAndDoesNotFetch(): void
    {
        $provider = $this->provider();
        $failed = false;
        $this->duringRequest = function () use ($provider, &$failed): void {
            $this->duringRequest = null;
            try {
                $provider->frequency();
            } catch (FrequencyUnavailableException) {
                $failed = true;
            }
        };

        $provider->frequency();

        static::assertCount(1, $this->urls);
        static::assertTrue($failed);
    }

    public function testRetryAfterZeroStillWaitsForTheCacheTime(): void
    {
        $provider = $this->provider();
        $this->answers = [null, new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 0']])];
        $provider->frequency();
        $this->clock->sleep(31);
        $provider->frequency();
        $this->clock->sleep(5);
        $provider->frequency();

        static::assertCount(2, $this->urls);
    }

    public function testTheRequestCannotBlockAWorkerForLong(): void
    {
        $this->provider()->frequency();

        static::assertSame(5.0, $this->options[0]['timeout']);
        static::assertSame(10.0, $this->options[0]['max_duration']);
    }

    public function testRespectsRetryAfter(): void
    {
        $provider = $this->provider();
        $this->answers = [null, new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 120']])];
        $provider->frequency();
        $this->clock->sleep(31);
        $provider->frequency(); // 429, serves the last value
        $this->clock->sleep(100);
        $provider->frequency(); // still inside the back-off

        static::assertCount(2, $this->urls);

        $this->clock->sleep(21);
        $provider->frequency();

        static::assertCount(3, $this->urls);
    }

    public function testIgnoresReadingsOutsideTheWindow(): void
    {
        $provider = $this->provider();
        // The API ignores start and end: a spike 10 minutes ago must not reach min and max
        $times = [];
        $values = [];
        $newest = new \DateTimeImmutable('2026-12-20 08:07:00 UTC')->getTimestamp();
        for ($second = $newest - 900; $second <= $newest; ++$second) {
            $times[] = $second;
            $values[] = $second < ($newest - 600) ? 49.5 : 50.01;
        }
        $this->answers = [new MockResponse(json_encode([
            'unix_seconds' => $times,
            'data' => $values,
        ], JSON_THROW_ON_ERROR))];

        $frequency = $provider->frequency();

        static::assertSame(50.01, $frequency['minHz']);
        static::assertSame(50.01, $frequency['maxHz']);
    }

    public function testAnEmptyAnswerCountsAsFailure(): void
    {
        $provider = $this->provider();
        $this->answers = [new MockResponse('{"unix_seconds":[],"data":[]}')];

        $this->expectException(FrequencyUnavailableException::class);
        $provider->frequency();
    }
}
