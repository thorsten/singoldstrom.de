<?php

declare(strict_types=1);

namespace App\Tests\Functional\Grid;

use App\Entity\GridForecast;
use App\Grid\ForecastUpdater;
use App\Repository\GridForecastRepository;
use App\Tests\Functional\EstimationTestCase;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Fixtures: solar in 96 quarter hours of 17.12.2026 UTC (the last four without value), load in 24 hours. A step
 * without any value gets no row: 92 steps with solar, plus 23:00 UTC with load only.
 */
final class ForecastUpdaterTest extends EstimationTestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/energy-charts/';
    private const string DAY_START = '2026-12-17 00:00 UTC';

    private static function updater(): ForecastUpdater
    {
        $updater = static::getContainer()->get(ForecastUpdater::class);
        static::assertInstanceOf(ForecastUpdater::class, $updater);

        return $updater;
    }

    private static function repository(): GridForecastRepository
    {
        $repository = static::getContainer()->get(GridForecastRepository::class);
        static::assertInstanceOf(GridForecastRepository::class, $repository);

        return $repository;
    }

    private static function row(string $time): GridForecast
    {
        $at = new DateTimeImmutable($time);
        $row = self::repository()->findIndexedBetween($at, $at->modify('+1 second'))[$at->getTimestamp()] ?? null;
        static::assertInstanceOf(GridForecast::class, $row);

        return $row;
    }

    /**
     * The client can be set only once per kernel, so the answers are passed by reference and may change later.
     *
     * @param array<string, MockResponse|string> $answers production type => response or fixture file
     * @param list<string> $urls
     */
    private static function mock(array &$answers, array &$urls): void
    {
        self::mockEnergyCharts(new MockHttpClient(static function (string $_method, string $url) use (
            &$urls,
            &$answers,
        ): MockResponse {
            $urls[] = $url;
            foreach ($answers as $type => $answer) {
                if (!str_contains($url, 'production_type=' . $type)) {
                    continue;
                }

                return is_string($answer)
                    ? new MockResponse((string) file_get_contents(self::FIXTURES . $answer))
                    : $answer;
            }

            return new MockResponse('', ['http_code' => 404]);
        }));
    }

    /** @var array<string, string> */
    private const array BOTH = [
        'solar' => 'public_power_forecast_solar.json',
        'load' => 'public_power_forecast_load.json',
    ];

    public function testStoresBothSeriesOnTheirOwnGrids(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $urls = [];
        $answers = self::BOTH;
        self::mock($answers, $urls);

        static::assertSame('forecast updated', self::updater()->updateIfDue());

        static::assertCount(2, $urls);
        static::assertStringContainsString('production_type=solar&forecast_type=intraday', $urls[0]);
        static::assertStringContainsString('production_type=load&forecast_type=day-ahead', $urls[1]);
        static::assertSame(93, self::repository()->count());
        $noon = self::row('2026-12-17 11:00 UTC');
        static::assertGreaterThan(10_000.0, $noon->solarMw);
        static::assertGreaterThan(40_000.0, $noon->loadMw);
        // The load comes hourly: a quarter past has solar only
        $quarterPast = self::row('2026-12-17 11:15 UTC');
        static::assertNotNull($quarterPast->solarMw);
        static::assertNull($quarterPast->loadMw);
        // A missing forecast value stays missing, it is not stored as zero
        $lastHour = self::row('2026-12-17 23:00 UTC');
        static::assertNull($lastHour->solarMw);
        static::assertNotNull($lastHour->loadMw);
        $end = new DateTimeImmutable('2026-12-17 23:45 UTC');
        static::assertSame([], self::repository()->findIndexedBetween($end, $end->modify('+1 second')));
        static::assertEquals(new DateTimeImmutable(self::NOW), self::repository()->findLatestFetchedAt());
    }

    public function testOneFailingSeriesKeepsTheOther(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $urls = [];
        $answers = [
            'solar' => 'public_power_forecast_solar.json',
            'load' => new MockResponse('', ['http_code' => 500]),
        ];
        self::mock($answers, $urls);

        $message = self::updater()->updateIfDue();

        static::assertStringStartsWith('forecast partly failed: load: Energy-Charts HTTP 500', $message);
        static::assertSame(92, self::repository()->count());
        static::assertNull(self::row('2026-12-17 11:00 UTC')->loadMw);
    }

    public function testAnotherShapeIsAFailureForThatSeries(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $urls = [];
        $answers = [
            'solar' => new MockResponse('{"unix_seconds":[1797465600],"production_types":[]}'),
            'load' => 'public_power_forecast_load.json',
        ];
        self::mock($answers, $urls);

        $message = self::updater()->updateIfDue();

        static::assertStringStartsWith('forecast partly failed: solar: ', $message);
        static::assertStringContainsString('forecast_values', $message);
        static::assertSame(24, self::repository()->count());
    }

    public function testRateLimitOnBothIsAFailureWithoutRows(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $urls = [];
        $limited = static fn(): MockResponse => new MockResponse('', [
            'http_code' => 429,
            'response_headers' => ['Retry-After' => '60'],
        ]);
        $answers = ['solar' => $limited(), 'load' => $limited()];
        self::mock($answers, $urls);

        $message = self::updater()->updateIfDue();

        static::assertStringStartsWith('forecast failed: ', $message);
        static::assertStringContainsString('solar: Energy-Charts HTTP 429', $message);
        static::assertStringContainsString('load: Energy-Charts HTTP 429', $message);
        static::assertSame(0, self::repository()->count());
    }

    public function testNotDueWithinTheRefreshWindow(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $urls = [];
        $answers = self::BOTH;
        self::mock($answers, $urls);
        self::updater()->updateIfDue();

        static::mockTime('2026-12-17 11:59:00 UTC');
        static::assertSame('', self::updater()->updateIfDue());
        static::assertCount(2, $urls);

        static::mockTime('2026-12-17 12:00:00 UTC');
        static::assertSame('forecast updated', self::updater()->updateIfDue());
        static::assertCount(4, $urls);
        static::assertSame(93, self::repository()->count());
    }

    public function testASecondFetchKeepsValuesTheNewAnswerLacks(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $urls = [];
        $answers = self::BOTH;
        self::mock($answers, $urls);
        self::updater()->updateIfDue();
        $before = self::row('2026-12-17 11:00 UTC')->solarMw;

        static::mockTime('2026-12-17 13:00:00 UTC');
        $answers['solar'] = new MockResponse('{"unix_seconds":[1797505200,1797506100],"forecast_values":[null,123.4]}');
        static::assertSame('forecast updated', self::updater()->updateIfDue());

        // 1797505200 = 17.12.2026 11:00 UTC
        static::assertSame($before, self::row('2026-12-17 11:00 UTC')->solarMw);
        static::assertSame(123.4, self::row('2026-12-17 11:15 UTC')->solarMw);
    }

    public function testDeletesRowsOlderThanTwoDays(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);
        $old = new DateTimeImmutable('2026-12-15 10:00 UTC');
        $row = new GridForecast($old, $old);
        $row->record(1.0, 2.0, $old);
        $em->persist($row);
        $em->flush();
        $urls = [];
        $answers = self::BOTH;
        self::mock($answers, $urls);

        self::updater()->updateIfDue();

        static::assertSame(93, self::repository()->count());
        static::assertEquals(
            new DateTimeImmutable(self::DAY_START),
            self::repository()->findBetweenOrdered($old, new DateTimeImmutable('2026-12-19 00:00 UTC'))[0]->timestamp,
        );
    }
}
