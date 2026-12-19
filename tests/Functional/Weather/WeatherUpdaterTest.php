<?php

declare(strict_types=1);

namespace App\Tests\Functional\Weather;

use App\Enum\ImportStatus;
use App\Repository\WeatherHourRepository;
use App\Tests\Functional\EstimationTestCase;
use App\Weather\WeatherClient;
use App\Weather\WeatherUpdater;
use ArrayObject;
use DateTimeImmutable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class WeatherUpdaterTest extends EstimationTestCase
{
    private static function updater(): WeatherUpdater
    {
        $updater = static::getContainer()->get(WeatherUpdater::class);
        static::assertInstanceOf(WeatherUpdater::class, $updater);

        return $updater;
    }

    private static function rows(): WeatherHourRepository
    {
        $rows = static::getContainer()->get(WeatherHourRepository::class);
        static::assertInstanceOf(WeatherHourRepository::class, $rows);

        return $rows;
    }

    /**
     * @return list<float>
     */
    private static function at(string $hour): array
    {
        $start = new DateTimeImmutable($hour);

        return array_values(self::rows()->temperatures($start, $start->modify('+1 hour')));
    }

    public function testFirstRunFetchesForecastAndBackfillsTheArchive(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::mockWeather();

        $run = self::updater()->updateIfDue();

        static::assertNotNull($run);
        static::assertSame(ImportStatus::Success, $run->status);
        static::assertEquals(new DateTimeImmutable('2025-01-01 00:00 UTC'), self::rows()->earliestHour());
        // Archive (0 °C) until 11.12., forecast (2 °C) from 15.12.
        static::assertSame([0.0], self::at('2025-06-01 00:00 UTC'));
        static::assertSame([0.0], self::at('2026-12-11 23:00 UTC'));
        static::assertSame([], self::at('2026-12-13 00:00 UTC'));
        static::assertSame([2.0], self::at('2026-12-15 00:00 UTC'));
        static::assertSame([2.0], self::at('2026-12-19 23:00 UTC'));
    }

    public function testSkipsWithinTheIntervalAndDoesNotBackfillTwice(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $calls = new ArrayObject();
        $factory = self::weatherFactory();
        self::mockWeather(new MockHttpClient(static function (string $method, string $url) use (
            $calls,
            $factory,
        ): JsonMockResponse {
            $calls->append($url);

            return $factory($method, $url);
        }));

        self::updater()->updateIfDue();
        static::assertCount(2, $calls);
        static::assertNull(self::updater()->updateIfDue());
        static::assertCount(2, $calls);

        static::mockTime('2026-12-17 12:01:00 UTC');
        static::assertNotNull(self::updater()->updateIfDue());
        // Only the forecast: the archive is complete
        static::assertCount(3, $calls);
    }

    public function testFailedFetchIsRecordedAndRetried(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::mockWeather(new MockHttpClient(new MockResponse('', ['http_code' => 503])));

        $run = self::updater()->updateIfDue();

        static::assertNotNull($run);
        static::assertSame(ImportStatus::Failed, $run->status);
        // No successful run within the interval: the next cron tries again
        static::assertNotNull(self::updater()->updateIfDue());
    }

    public function testEmptyArchiveAnswerFailsTheRun(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $factory = self::weatherFactory();
        self::mockWeather(new MockHttpClient(static fn(string $method, string $url): JsonMockResponse => (
            str_starts_with($url, WeatherClient::ARCHIVE)
                ? new JsonMockResponse(['hourly' => ['time' => [], 'temperature_2m' => []]])
                : $factory($method, $url)
        )));

        $run = self::updater()->updateIfDue();

        static::assertNotNull($run);
        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertStringContainsString('archive', (string) $run->message);
    }
}
