<?php

declare(strict_types=1);

namespace App\Tests\Functional\Grid;

use App\Entity\GridSignal;
use App\Grid\GridSignalUpdater;
use App\Repository\GridSignalRepository;
use App\Tests\Functional\EstimationTestCase;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpClient\MockHttpClient;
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
        static::assertSame(192, self::repository()->count());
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
                new DateTimeImmutable('2026-12-10 10:00 UTC'),
                new DateTimeImmutable('2026-12-10 09:00 UTC'),
            ),
        );
        $em->flush();
        self::mockEnergyCharts();

        self::updater()->updateIfDue();

        static::assertNull(
            self::repository()->findOneBy(['timestamp' => new DateTimeImmutable('2026-12-10 10:00 UTC')]),
        );
    }
}
