<?php

declare(strict_types=1);

namespace App\Tests\Functional\Daily;

use App\Daily\DailyFigures;
use App\Daily\DailyGenerationBuilder;
use App\Entity\DailyGeneration;
use App\Entity\GenerationEstimate;
use App\Enum\ImportStatus;
use App\Estimation\IrradianceUpdater;
use App\Repository\DailyGenerationRepository;
use App\Tests\Functional\EstimationTestCase;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class DailyGenerationTest extends EstimationTestCase
{
    private static function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    private static function builder(): DailyGenerationBuilder
    {
        $builder = static::getContainer()->get(DailyGenerationBuilder::class);
        static::assertInstanceOf(DailyGenerationBuilder::class, $builder);

        return $builder;
    }

    private static function repository(): DailyGenerationRepository
    {
        $repository = static::getContainer()->get(DailyGenerationRepository::class);
        static::assertInstanceOf(DailyGenerationRepository::class, $repository);

        return $repository;
    }

    private static function local(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('Europe/Berlin'));
    }

    /** Constant output for every quarter hour between from (inclusive end times after it) and to */
    private static function estimates(string $fromUtc, string $toUtc, float $kw, string $source = 'open-meteo'): void
    {
        $now = new DateTimeImmutable(self::NOW);
        $from = new DateTimeImmutable($fromUtc)->getTimestamp();
        $to = new DateTimeImmutable($toUtc)->getTimestamp();
        for ($timestamp = $from + 900; $timestamp <= $to; $timestamp += 900) {
            self::em()->persist(
                new GenerationEstimate(new DateTimeImmutable('@' . $timestamp), $kw, 100.0, $source, $now),
            );
        }
        self::em()->flush();
    }

    public function testRebuildWritesAndOverwritesTheDay(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        // 16.12. local = 15.12. 23:00 UTC to 16.12. 23:00 UTC; 4 quarter hours of 1,000 kW
        self::estimates('2026-12-16 10:00 UTC', '2026-12-16 11:00 UTC', 1000.0);

        $figures = self::builder()->rebuild(self::local('2026-12-16'));
        static::assertInstanceOf(DailyFigures::class, $figures);
        $day = self::repository()->findOneByDay(self::local('2026-12-16'));
        static::assertInstanceOf(DailyGeneration::class, $day);
        static::assertEqualsWithDelta(1000.0, $day->energyKwh, 0.001);
        static::assertSame(1000.0, $day->peakKw);
        static::assertSame(
            '2026-12-16 10:15', // equal values: the first quarter hour keeps the peak
            $day->peakAt?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i'),
        );

        self::estimates('2026-12-16 11:00 UTC', '2026-12-16 12:00 UTC', 2000.0, 'satellite');
        self::builder()->rebuild(self::local('2026-12-16'));
        self::em()->clear();

        $reloaded = self::repository()->findOneByDay(self::local('2026-12-16'));
        static::assertInstanceOf(DailyGeneration::class, $reloaded);
        static::assertEqualsWithDelta(3000.0, $reloaded->energyKwh, 0.001);
        static::assertTrue($reloaded->corrected);
        static::assertCount(1, self::repository()->findAll());
    }

    public function testDayWithoutEstimatesHasNoRow(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();

        static::assertNull(self::builder()->rebuild(self::local('2026-12-10')));
        static::assertCount(0, self::repository()->findAll());
    }

    public function testTodayCountsOnlyQuarterHoursThatHaveBegun(): void
    {
        static::mockTime(self::NOW); // 17.12. 11:00 UTC
        static::bootKernel();
        // Forecast for the whole of 17.12. and 18.12.
        self::estimates('2026-12-16 23:00 UTC', '2026-12-18 23:00 UTC', 100.0);

        self::builder()->updateRecent();

        $today = self::repository()->findOneByDay(self::local('2026-12-17'));
        static::assertInstanceOf(DailyGeneration::class, $today);
        // Quarter hours ending 23:15 … 11:15 UTC have begun: 49 × 25 kWh
        static::assertEqualsWithDelta(49 * 25.0, $today->energyKwh, 0.001);
        static::assertNull(self::repository()->findOneByDay(self::local('2026-12-18')));
    }

    public function testDaylightSavingDayHasAllQuarterHours(): void
    {
        static::mockTime('2026-03-30 12:00 UTC');
        static::bootKernel();
        // 29.03.2026 local: 28.03. 23:00 UTC to 29.03. 22:00 UTC = 23 hours = 92 quarter hours
        self::estimates('2026-03-28 22:00 UTC', '2026-03-29 23:00 UTC', 4.0);

        $day = self::builder()->rebuild(self::local('2026-03-29'));

        static::assertInstanceOf(DailyFigures::class, $day);
        static::assertEqualsWithDelta(92 * 1.0, $day->energyKwh, 0.001);
    }

    public function testCronRebuildsRecentDays(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::importMastrFixture();
        self::mockOpenMeteo();
        $updater = static::getContainer()->get(IrradianceUpdater::class);
        static::assertInstanceOf(IrradianceUpdater::class, $updater);

        $run = $updater->update();

        static::assertStringContainsString('daily figures updated', (string) $run->message);
        // Fixture covers 15.–18.12.; recompute_days = 2 → 15., 16., 17. (today); never the future
        $days = array_map(static fn(DailyGeneration $day): string => $day->day->format(
            'Y-m-d',
        ), self::repository()->findUntil(self::local('2026-12-31')));
        static::assertSame(['2026-12-15', '2026-12-16', '2026-12-17'], $days);
    }

    public function testCommandRebuildsTheHistory(): void
    {
        static::mockTime(self::NOW);
        $kernel = static::bootKernel();
        self::estimates('2026-12-14 10:00 UTC', '2026-12-14 11:00 UTC', 1000.0);
        self::estimates('2026-12-16 10:00 UTC', '2026-12-16 11:00 UTC', 1000.0);

        $tester = new CommandTester(new Application($kernel)->find('app:daily:rebuild'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        static::assertStringContainsString('2 Tage', $tester->getDisplay());
        static::assertCount(2, self::repository()->findAll());
    }

    public function testCommandRejectsInvalidDates(): void
    {
        static::mockTime(self::NOW);
        $kernel = static::bootKernel();

        $tester = new CommandTester(new Application($kernel)->find('app:daily:rebuild'));

        static::assertSame(2, $tester->execute(['--from' => '17.12.2026']));
    }

    public function testInternalEndpointNeedsTheImportTokenAndLimitsTheRange(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::estimates('2026-12-16 10:00 UTC', '2026-12-16 11:00 UTC', 1000.0);

        $client->request('POST', '/api/internal/daily/rebuild?from=2026-12-16&to=2026-12-16');
        static::assertResponseStatusCodeSame(401);

        $auth = ['HTTP_AUTHORIZATION' => 'Bearer test-import-token'];
        $client->request('POST', '/api/internal/daily/rebuild?from=2026-01-01&to=2026-12-16', server: $auth);
        static::assertResponseStatusCodeSame(400);

        $client->request('POST', '/api/internal/daily/rebuild?from=2026-12-xx', server: $auth);
        static::assertResponseStatusCodeSame(400);

        $client->request('POST', '/api/internal/daily/rebuild?from=2026-12-15&to=2026-12-16', server: $auth);
        static::assertResponseIsSuccessful();
        static::assertSame(
            ['status' => 'success', 'days' => 1],
            json_decode((string) $client->getResponse()->getContent(), true),
        );
    }

    /**
     * A backfill request and the cron can insert the same day at once. The loser must not close the entity manager:
     * the cron still has to save its run afterwards.
     */
    public function testConcurrentInsertOfTheSameDayDoesNotBreakTheCron(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::importMastrFixture();
        self::mockOpenMeteo();
        // The other request inserted today's row after this one looked for it
        self::em()
            ->getConnection()
            ->insert('daily_generation', [
                'day' => '2026-12-17',
                'energy_kwh' => 1.0,
                'peak_kw' => 1.0,
                'green_minutes' => 0,
                'corrected' => 0,
                'updated_at' => '2026-12-17 10:00:00',
            ]);
        $doctrine = static::getContainer()->get('doctrine');
        static::assertInstanceOf(ManagerRegistry::class, $doctrine);
        static::getContainer()->set(DailyGenerationRepository::class, new class($doctrine) extends
            DailyGenerationRepository {
            #[\Override]
            public function findOneByDay(DateTimeImmutable $localDay): ?DailyGeneration
            {
                return null;
            }
        });
        $updater = static::getContainer()->get(IrradianceUpdater::class);
        static::assertInstanceOf(IrradianceUpdater::class, $updater);

        $run = $updater->update();

        static::assertTrue(self::em()->isOpen());
        static::assertSame(ImportStatus::Success, $run->status);
        static::assertNotNull($run->finishedAt);
        // The repository is replaced above, so read the table directly: one row, rebuilt by the cron
        $rows = self::em()
            ->getConnection()
            ->fetchAllAssociative("SELECT energy_kwh FROM daily_generation WHERE day = '2026-12-17'");
        static::assertCount(1, $rows);
        static::assertIsNumeric($rows[0]['energy_kwh']);
        static::assertGreaterThan(1.0, (float) $rows[0]['energy_kwh']);
    }
}
