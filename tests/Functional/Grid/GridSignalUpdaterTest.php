<?php

declare(strict_types=1);

namespace App\Tests\Functional\Grid;

use App\Entity\GridSignal;
use App\Grid\EnergyChartsClient;
use App\Grid\GridSignalUpdater;
use App\Repository\GridSignalRepository;
use App\Tests\Functional\EstimationTestCase;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GridSignalUpdaterTest extends EstimationTestCase
{
    private static function updater(): GridSignalUpdater
    {
        $updater = static::getContainer()->get(GridSignalUpdater::class);
        static::assertInstanceOf(GridSignalUpdater::class, $updater);

        return $updater;
    }

    private static function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    private static function repository(): GridSignalRepository
    {
        $repository = static::getContainer()->get(GridSignalRepository::class);
        static::assertInstanceOf(GridSignalRepository::class, $repository);

        return $repository;
    }

    public function testFirstRunFetchesAndStores(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::mockEnergyCharts();

        static::assertSame('grid signals updated', self::updater()->updateIfDue());

        $signal = self::repository()->findOneBy(['timestamp' => new DateTimeImmutable('2026-12-17 11:00 UTC')]);
        static::assertInstanceOf(GridSignal::class, $signal);
        static::assertSame(60.0, $signal->priceEurMwh);
        static::assertSame(80.0, $signal->renewableShare);
        static::assertSame(2, $signal->trafficLight);
        static::assertSame(192, self::repository()->count());
    }

    public function testRequestsPricesWithAMarginAroundTodayAndTomorrow(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $urls = [];
        self::mockEnergyCharts(new MockHttpClient(static function (string $_method, string $url) use (
            &$urls,
        ): JsonMockResponse {
            $urls[] = $url;

            return new JsonMockResponse([
                EnergyChartsClient::LICENSE_KEY => 'CC BY 4.0',
                EnergyChartsClient::UNIT_KEY => EnergyChartsClient::PRICE_UNIT,
                EnergyChartsClient::TIME_KEY => [1_766_052_000],
                EnergyChartsClient::PRICE_KEY => [80.0],
                EnergyChartsClient::SHARE_KEY => [50.0],
                EnergyChartsClient::SIGNAL_KEY => [2],
            ]);
        }));

        self::updater()->updateIfDue();

        // Date-only bounds may be read as UTC or as exclusive: one day of margin on each side covers both local days
        static::assertStringContainsString('start=2026-12-16', $urls[0]);
        static::assertStringContainsString('end=2026-12-19', $urls[0]);
    }

    public function testRequestsTheTrafficLightForThePostalCode(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $urls = [];
        self::mockEnergyCharts(new MockHttpClient(static function (string $_method, string $url) use (
            &$urls,
        ): JsonMockResponse {
            $urls[] = $url;

            return self::energyChartsResponse($url);
        }));

        static::assertSame('grid signals updated', self::updater()->updateIfDue());

        $signalUrls = array_values(array_filter($urls, static fn(string $url): bool => str_contains(
            $url,
            EnergyChartsClient::SIGNAL_PATH,
        )));
        static::assertCount(1, $signalUrls);
        static::assertStringContainsString('postal_code=86830', $signalUrls[0]);
        static::assertStringContainsString('country=de', $signalUrls[0]);
    }

    public function testTrafficLightFailureKeepsPricesAndShares(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::mockEnergyCharts(new MockHttpClient(static fn(string $_method, string $url): MockResponse => (
            str_contains($url, EnergyChartsClient::SIGNAL_PATH)
                ? new MockResponse('', ['http_code' => 503])
                : self::energyChartsResponse($url)
        )));

        static::assertSame(
            'grid signals updated, traffic light failed: Energy-Charts HTTP 503 on /signal',
            self::updater()->updateIfDue(),
        );

        $signal = self::repository()->findOneBy(['timestamp' => new DateTimeImmutable('2026-12-17 11:00 UTC')]);
        static::assertInstanceOf(GridSignal::class, $signal);
        static::assertSame(60.0, $signal->priceEurMwh);
        static::assertSame(80.0, $signal->renewableShare);
        static::assertNull($signal->trafficLight);
    }

    public function testStoresFetchTimeInUtc(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::mockEnergyCharts();
        self::updater()->updateIfDue();

        self::em()->clear();
        static::assertEquals(new DateTimeImmutable(self::NOW), self::repository()->findLatestFetchedAt());
    }

    public function testNotDueRightAfterAFetchBeforeThePublishHour(): void
    {
        static::mockTime(self::NOW); // 12:00 local
        static::bootKernel();
        self::mockEnergyCharts();
        self::updater()->updateIfDue();

        static::mockTime('2026-12-17 11:15:00 UTC');
        static::assertFalse(self::updater()->isDue());
        static::assertSame('', self::updater()->updateIfDue());
    }

    public function testDueAfterThePublishHourWhileTomorrowHasNoPrice(): void
    {
        static::mockTime('2026-12-18 11:00:00 UTC'); // fixture covers 17.–18.12.; nothing for 19.12.
        static::bootKernel();
        self::mockEnergyCharts();
        self::updater()->updateIfDue();

        static::mockTime('2026-12-18 12:15:00 UTC'); // 13:15 local
        static::assertTrue(self::updater()->isDue());
    }

    public function testDueAgainAfterTheRefreshInterval(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::mockEnergyCharts();
        self::updater()->updateIfDue();

        static::mockTime('2026-12-17 14:00:00 UTC');
        static::assertTrue(self::updater()->isDue());
    }

    public function testFailureIsReportedNotThrown(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::mockEnergyCharts(new MockHttpClient(new MockResponse('', ['http_code' => 503])));

        static::assertStringStartsWith('grid signals failed: Energy-Charts HTTP 503', self::updater()->updateIfDue());
        static::assertSame(0, self::repository()->count());
    }

    public function testOldSignalsAreRemoved(): void
    {
        static::mockTime('2026-12-25 11:00:00 UTC');
        static::bootKernel();
        $em = self::em();
        $em->persist(
            new GridSignal(
                new DateTimeImmutable('2026-11-10 10:00 UTC'),
                new DateTimeImmutable('2026-11-10 09:00 UTC'),
            ),
        );
        $em->flush();
        self::mockEnergyCharts();

        self::updater()->updateIfDue();

        static::assertNull(
            self::repository()->findOneBy(['timestamp' => new DateTimeImmutable('2026-11-10 10:00 UTC')]),
        );
    }

    /**
     * Prices for every day the request asks for (one value at noon UTC), everything else as in the fixture.
     *
     * @param list<string> $priceUrls
     */
    private static function historyClient(array &$priceUrls, bool $failHistory = false): MockHttpClient
    {
        return new MockHttpClient(static function (string $_method, string $url) use (
            &$priceUrls,
            $failHistory,
        ): MockResponse {
            if (!str_contains($url, EnergyChartsClient::PRICE_PATH)) {
                return self::energyChartsResponse($url);
            }
            $priceUrls[] = $url;
            if (1 === count($priceUrls)) {
                return self::energyChartsResponse($url);
            }
            if ($failHistory) {
                return new MockResponse('', ['http_code' => 503]);
            }
            static::assertSame(1, preg_match('/start=(\d{4}-\d{2}-\d{2}).*end=(\d{4}-\d{2}-\d{2})/', $url, $range));
            $times = [];
            $prices = [];
            $end = new DateTimeImmutable($range[2] . ' 12:00 UTC');
            for ($day = new DateTimeImmutable($range[1] . ' 12:00 UTC'); $day <= $end; $day = $day->modify('+1 day')) {
                $times[] = $day->getTimestamp();
                $prices[] = 90.0;
            }

            return new JsonMockResponse([
                EnergyChartsClient::LICENSE_KEY => 'CC BY 4.0',
                EnergyChartsClient::UNIT_KEY => EnergyChartsClient::PRICE_UNIT,
                EnergyChartsClient::TIME_KEY => $times,
                EnergyChartsClient::PRICE_KEY => $prices,
            ]);
        });
    }

    public function testLoadsMissingDaysOfThePriceHistoryInOneRequest(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $priceUrls = [];
        self::mockEnergyCharts(self::historyClient($priceUrls));

        static::assertSame('grid signals updated', self::updater()->updateIfDue());

        static::assertCount(2, $priceUrls);
        static::assertStringContainsString('start=2026-11-16', $priceUrls[1]);
        static::assertStringContainsString('end=2026-12-17', $priceUrls[1]);
        $old = self::repository()->findOneBy(['timestamp' => new DateTimeImmutable('2026-11-20 12:00 UTC')]);
        static::assertInstanceOf(GridSignal::class, $old);
        static::assertSame(90.0, $old->priceEurMwh);
    }

    public function testDoesNotLoadTheHistoryWhenEveryDayHasPrices(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $em = self::em();
        for (
            $day = new DateTimeImmutable('2026-11-17 12:00 UTC');
            $day < new DateTimeImmutable('2026-12-17');
            $day = $day->modify('+1 day')
        ) {
            $signal = new GridSignal($day, $day);
            $signal->recordPrice(70.0, $day);
            $em->persist($signal);
        }
        $em->flush();
        $priceUrls = [];
        self::mockEnergyCharts(self::historyClient($priceUrls));

        self::updater()->updateIfDue();

        static::assertCount(1, $priceUrls);
    }

    public function testAFailingHistoryRequestKeepsTheRegularUpdate(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $priceUrls = [];
        self::mockEnergyCharts(self::historyClient($priceUrls, failHistory: true));

        static::assertSame(
            'grid signals updated, price history failed: Energy-Charts HTTP 503 on /price',
            self::updater()->updateIfDue(),
        );

        $signal = self::repository()->findOneBy(['timestamp' => new DateTimeImmutable('2026-12-17 11:00 UTC')]);
        static::assertInstanceOf(GridSignal::class, $signal);
        static::assertSame(60.0, $signal->priceEurMwh);
    }
}
