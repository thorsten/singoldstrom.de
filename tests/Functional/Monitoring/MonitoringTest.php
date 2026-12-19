<?php

declare(strict_types=1);

namespace App\Tests\Functional\Monitoring;

use App\Entity\ImportRun;
use App\Enum\ImportType;
use App\Import\ImportFinishedEvent;
use App\Monitoring\AdminNotifier;
use App\Monitoring\DataHealth;
use App\Repository\ImportRunRepository;
use App\Tests\Functional\EstimationTestCase;
use DateTimeImmutable;
use Override;
use Psr\Cache\CacheItemPoolInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

final class MonitoringTest extends EstimationTestCase
{
    #[Override]
    protected function setUp(): void
    {
        static::bootKernel();
        $pool = static::getContainer()->get('cache.monitoring');
        static::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();
        static::ensureKernelShutdown();
    }

    private static function save(ImportType $type, string $startedAt, bool $success): ImportRun
    {
        $run = new ImportRun($type, new DateTimeImmutable($startedAt));
        if ($success) {
            $run->succeed(1, new DateTimeImmutable($startedAt));
        } else {
            $run->fail('kaputt', new DateTimeImmutable($startedAt));
        }
        $repository = static::getContainer()->get(ImportRunRepository::class);
        static::assertInstanceOf(ImportRunRepository::class, $repository);
        $repository->save($run);

        return $run;
    }

    /**
     * @return list<string>
     */
    private static function problems(): array
    {
        $health = static::getContainer()->get(DataHealth::class);
        static::assertInstanceOf(DataHealth::class, $health);

        return $health->problems();
    }

    public function testHealthyData(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::save(ImportType::Irradiance, '2026-12-17 10:45 UTC', true);
        self::save(ImportType::Mastr, '2026-12-13 03:00 UTC', true);

        static::assertSame([], self::problems());
    }

    public function testMissingPricesForTomorrowAfterTheStaleHour(): void
    {
        static::mockTime('2026-12-17 14:30:00 UTC'); // 15:30 local
        static::bootKernel();
        self::save(ImportType::Irradiance, '2026-12-17 14:15 UTC', true);

        static::assertSame(['Die Strompreise für morgen fehlen.'], self::problems());
    }

    public function testNoPriceWarningBeforeTheStaleHour(): void
    {
        static::mockTime('2026-12-17 13:30:00 UTC'); // 14:30 local
        static::bootKernel();
        self::save(ImportType::Irradiance, '2026-12-17 13:15 UTC', true);

        static::assertSame([], self::problems());
    }

    public function testStaleCronAndFailedImports(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::save(ImportType::Irradiance, '2026-12-17 09:30 UTC', true);
        self::save(ImportType::Mastr, '2026-12-13 03:00 UTC', true);
        self::save(ImportType::Mastr, '2026-12-14 03:00 UTC', false);
        self::save(ImportType::Charging, '2026-11-01 03:00 UTC', true);

        static::assertSame(
            [
                'Die Einstrahlung wurde seit über 60 Minuten nicht aktualisiert.',
                'Der letzte Import der Anlagendaten ist fehlgeschlagen.',
                'Die Ladesäulendaten sind älter als 14 Tage.',
            ],
            self::problems(),
        );
    }

    public function testElectricCarShareMayBeAQuarterOld(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::save(ImportType::Irradiance, '2026-12-17 10:45 UTC', true);
        self::save(ImportType::EvShare, '2026-09-01 03:00 UTC', true);

        static::assertSame([], self::problems());
    }

    public function testStaleElectricCarShare(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::save(ImportType::Irradiance, '2026-12-17 10:45 UTC', true);
        self::save(ImportType::EvShare, '2026-08-01 03:00 UTC', true);

        static::assertSame(['Die E-Auto-Daten sind älter als 120 Tage.'], self::problems());
    }

    public function testSummaryShowsStaleDataAndMailsAdminOnce(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();

        $client->request('GET', '/api/summary');
        $status = json_decode((string) $client->getResponse()->getContent(), true)['dataStatus'];
        static::assertTrue($status['stale']);
        static::assertCount(1, $status['problems']);
        static::assertEmailCount(1);
        $email = static::getMailerMessage();
        static::assertNotNull($email);
        static::assertEmailSubjectContains($email, 'Daten veraltet');
        static::assertEmailAddressContains($email, 'To', 'admin@example.org');

        // Throttled: same problem, still only one mail in total
        $client->request('GET', '/api/summary');
        static::assertEmailCount(1);
    }

    public function testFailedImportSendsMail(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $run = new ImportRun(ImportType::Charging, new DateTimeImmutable(self::NOW));
        $run->fail('CSV kaputt', new DateTimeImmutable(self::NOW));

        $dispatcher = static::getContainer()->get(EventDispatcherInterface::class);
        static::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->dispatch(new ImportFinishedEvent($run));

        static::assertEmailCount(1);
        $email = static::getMailerMessage();
        static::assertNotNull($email);
        static::assertEmailSubjectContains($email, 'Import charging fehlgeschlagen');
        static::assertEmailTextBodyContains($email, 'CSV kaputt');

        // Successful runs and empty problem lists do not mail
        $ok = new ImportRun(ImportType::Charging, new DateTimeImmutable(self::NOW));
        $ok->succeed(1, new DateTimeImmutable(self::NOW));
        $dispatcher->dispatch(new ImportFinishedEvent($ok));
        $notifier = static::getContainer()->get(AdminNotifier::class);
        static::assertInstanceOf(AdminNotifier::class, $notifier);
        $notifier->notifyStale([]);
        static::assertEmailCount(1);
    }
}
