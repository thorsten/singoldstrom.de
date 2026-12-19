<?php

declare(strict_types=1);

namespace App\Tests\Functional\Market;

use App\Api\LocalTime;
use App\Entity\GenerationEstimate;
use App\Entity\GridSignal;
use App\Entity\ImportRun;
use App\Entity\MarketDay;
use App\Enum\ImportStatus;
use App\Enum\ImportType;
use App\Market\MarketDayFigures;
use App\Market\MarketDayUpdater;
use App\Repository\GenerationEstimateRepository;
use App\Repository\GridSignalRepository;
use App\Repository\MarketDayRepository;
use App\Tests\Functional\EstimationTestCase;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\PDO\Exception as PdoDriverException;
use Doctrine\DBAL\Exception\ConnectionLost;
use Doctrine\ORM\EntityManagerInterface;
use PDOException;

final class MarketDayUpdaterTest extends EstimationTestCase
{
    private static function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    private static function repository(): MarketDayRepository
    {
        $repository = static::getContainer()->get(MarketDayRepository::class);
        static::assertInstanceOf(MarketDayRepository::class, $repository);

        return $repository;
    }

    private static function updater(): MarketDayUpdater
    {
        $updater = static::getContainer()->get(MarketDayUpdater::class);
        static::assertInstanceOf(MarketDayUpdater::class, $updater);

        return $updater;
    }

    private static function local(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('Europe/Berlin'));
    }

    public function testCronStoresTodayUntilNow(): void
    {
        static::mockTime(self::NOW); // 17.12. 12:00 local
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo();

        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseIsSuccessful();

        $today = self::repository()->findOneByDate(self::local('2026-12-17'));
        static::assertInstanceOf(MarketDay::class, $today);
        static::assertGreaterThan(0.0, $today->energyKwh);
        static::assertGreaterThan(0.0, $today->valueEur);
        static::assertSame(0, $today->negativeQuarterHours);
        static::assertSame(1.0, $today->pricedShare);
        // Only quarter hours that have begun: the forecast for the afternoon is not counted
        $expected = 0.0;
        foreach (self::em()->getRepository(GenerationEstimate::class)->findAll() as $estimate) {
            $timestamp = $estimate->timestamp;
            if (
                $timestamp >= new DateTimeImmutable('2026-12-16 23:00 UTC')
                && $timestamp < new DateTimeImmutable(self::NOW)
            ) {
                $expected += $estimate->estimatedKw * 0.25;
            }
        }
        static::assertEqualsWithDelta($expected, $today->energyKwh, 1e-6);
        // 16. and 15.12. have no prices in the fixture and are skipped
        static::assertNull(self::repository()->findOneByDate(self::local('2026-12-16')));
    }

    public function testNegativePricesAreCounted(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo();
        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        self::em()
            ->createQuery(
                'UPDATE '
                . GridSignal::class
                . ' s SET s.priceEurMwh = -10 WHERE s.timestamp >= :from AND s.timestamp < :to',
            )
            ->setParameter('from', new DateTimeImmutable('2026-12-17 10:00:00'))
            ->setParameter('to', new DateTimeImmutable('2026-12-17 11:00:00'))
            ->execute();
        // DQL updates bypass the identity map: drop the managed signals so the updater reads the new prices
        self::em()->clear();

        static::assertSame('market days updated', self::updater()->update());

        self::em()->clear();
        $today = self::repository()->findOneByDate(self::local('2026-12-17'));
        static::assertInstanceOf(MarketDay::class, $today);
        static::assertSame(4, $today->negativeQuarterHours);
        static::assertGreaterThan(0.0, $today->negativeEnergyKwh);
    }

    public function testRecomputesTheDaysBeforeAndUpdatesInPlace(): void
    {
        static::mockTime('2026-12-18 11:00:00 UTC');
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo();
        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');

        static::assertInstanceOf(MarketDay::class, self::repository()->findOneByDate(self::local('2026-12-17')));
        static::assertInstanceOf(MarketDay::class, self::repository()->findOneByDate(self::local('2026-12-18')));

        self::updater()->update();
        static::assertSame(2, self::repository()->count());
    }

    public function testDayWithoutPricesIsNotOverwritten(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $stored = new MarketDay(self::local('2026-12-16'), new DateTimeImmutable('2026-12-17 00:15 UTC'));
        $stored->record(
            new MarketDayFigures(5000.0, 450.0, 0, 0.0, 1.0, 96),
            new DateTimeImmutable('2026-12-17 00:15 UTC'),
        );
        self::em()->persist($stored);
        self::em()->flush();
        self::em()->clear();

        static::assertSame('market days updated', self::updater()->update());

        static::assertSame(450.0, self::repository()->findOneByDate(self::local('2026-12-16'))?->valueEur);
    }

    /**
     * A database error while writing the market days must not fail the run or close the entity manager, which the
     * run itself still needs afterwards.
     */
    public function testDatabaseErrorDoesNotFailTheCronRun(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo();
        $connection = static::createStub(Connection::class);
        $connection
            ->method('transactional')
            ->willThrowException(
                new ConnectionLost(PdoDriverException::new(new PDOException('server has gone away')), null),
            );
        $container = static::getContainer();
        $estimates = $container->get(GenerationEstimateRepository::class);
        $signals = $container->get(GridSignalRepository::class);
        $time = $container->get(LocalTime::class);
        static::assertInstanceOf(GenerationEstimateRepository::class, $estimates);
        static::assertInstanceOf(GridSignalRepository::class, $signals);
        static::assertInstanceOf(LocalTime::class, $time);
        $container->set(MarketDayUpdater::class, new MarketDayUpdater($estimates, $signals, $connection, $time, 2));

        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseIsSuccessful();

        $run = self::em()
            ->getRepository(ImportRun::class)
            ->findOneBy(['type' => ImportType::Irradiance], ['id' => 'DESC']);
        static::assertInstanceOf(ImportRun::class, $run);
        static::assertSame(ImportStatus::Success, $run->status);
        static::assertStringContainsString(', market days failed: ', (string) $run->message);
        static::assertTrue(self::em()->isOpen());
    }
}
