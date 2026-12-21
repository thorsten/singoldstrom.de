<?php

declare(strict_types=1);

namespace App\Tests\Functional\Charging;

use App\Api\LocalTime;
use App\Charging\Live\ChargingLiveClient;
use App\Charging\Live\ChargingLiveUpdater;
use App\Charging\Usage\ChargingUsageAggregator;
use App\Entity\ChargePointLive;
use App\Entity\ChargePointStatusChange;
use App\Enum\ChargePointStatus;
use App\Enum\ImportStatus;
use App\Enum\ImportType;
use App\Import\ChargingImporter;
use App\Repository\ChargePointLiveRepository;
use App\Repository\ChargePointStatusChangeRepository;
use App\Repository\ChargingStationRepository;
use App\Repository\ChargingUsageHourRepository;
use App\Repository\ImportRunRepository;
use App\Tests\Functional\EstimationTestCase;
use Doctrine\DBAL\ConnectionException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Throwable;
use ValueError;

final class ChargingLiveUpdaterTest extends EstimationTestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/mobidata/';

    /** @var list<MockResponse|string> answers in order; a string is a fixture file */
    private static array $answers = [];

    /** @param list<MockResponse|string> $answers */
    private static function boot(array $answers, string $now = self::NOW): void
    {
        static::mockTime($now);
        static::bootKernel();
        self::$answers = $answers;
        $http = new MockHttpClient(static function (): MockResponse {
            $answer = array_shift(self::$answers) ?? new MockResponse('', ['http_code' => 500]);

            return is_string($answer)
                ? new MockResponse((string) file_get_contents(self::FIXTURES . $answer))
                : $answer;
        });
        static::getContainer()->set(
            ChargingLiveClient::class,
            new ChargingLiveClient(
                $http,
                'https://api.mobidata-bw.de/ocpdb',
                48.1789,
                10.7578,
                5.0,
                ['datex2_ecomovement', 'datex2_ewe'],
            ),
        );
        $importer = static::getContainer()->get(ChargingImporter::class);
        static::assertInstanceOf(ChargingImporter::class, $importer);
        $importer->import(json_decode(
            (string) file_get_contents(__DIR__ . '/../../Fixtures/charging/charging-schwabmuenchen.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        ));
    }

    private static function updater(): ChargingLiveUpdater
    {
        $updater = static::getContainer()->get(ChargingLiveUpdater::class);
        static::assertInstanceOf(ChargingLiveUpdater::class, $updater);

        return $updater;
    }

    private static function points(): ChargePointLiveRepository
    {
        $repository = static::getContainer()->get(ChargePointLiveRepository::class);
        static::assertInstanceOf(ChargePointLiveRepository::class, $repository);

        return $repository;
    }

    private static function changes(): ChargePointStatusChangeRepository
    {
        $repository = static::getContainer()->get(ChargePointStatusChangeRepository::class);
        static::assertInstanceOf(ChargePointStatusChangeRepository::class, $repository);

        return $repository;
    }

    private static function point(string $evseId): ChargePointLive
    {
        $point = self::points()->findAllIndexedByEvseId()[$evseId] ?? null;
        static::assertInstanceOf(ChargePointLive::class, $point);

        return $point;
    }

    public function testStoresAndMatchesPoints(): void
    {
        self::boot(['locations-page1.json', 'locations-page2.json']);

        $run = self::updater()->update();

        static::assertSame(ImportStatus::Success, $run->status);
        static::assertSame(5, $run->rowCount);
        static::assertSame('5 live charge points, 2 without a register station, 2 skipped', $run->message);
        static::assertSame('900001', self::point('DE*EWE*E012853S01*01')->stationExternalId);
        static::assertSame('900002', self::point('DE*ONE*EB36E')->stationExternalId);
        static::assertNull(self::point('CH*ECUEAAA')->stationExternalId);
        static::assertSame(ChargePointStatus::Occupied, self::point('DE*EWE*E012853S01*02')->status);
        static::assertSame('2026-12-17 11:00:00', self::point('CH*ECUEAAA')->fetchedAt->format('Y-m-d H:i:s'));
        // A new point gets its first history row at the fetch: what happened before is not ours to know
        $history = self::changes()->findByEvseId('DE*EWE*E012853S01*01');
        static::assertCount(1, $history);
        static::assertSame('2026-12-17 11:00:00', $history[0]->changedAt->format('Y-m-d H:i:s'));
    }

    public function testAddsHistoryOnlyOnChange(): void
    {
        $changed = str_replace(
            '"status": "CHARGING", "last_updated": "2026-12-17T10:50:00Z"',
            '"status": "AVAILABLE", "last_updated": "2026-12-17T11:05:00Z"',
            (string) file_get_contents(self::FIXTURES . 'locations-page1.json'),
        );
        self::boot([
            'locations-page1.json',
            'locations-page2.json',
            new MockResponse($changed),
            'locations-page2.json',
        ]);
        self::updater()->update();

        self::updater()->update();

        static::assertCount(1, self::changes()->findByEvseId('DE*EWE*E012853S01*01'));
        $history = self::changes()->findByEvseId('DE*EWE*E012853S01*02');
        static::assertSame(
            [ChargePointStatus::Occupied, ChargePointStatus::Available],
            array_map(static fn($c) => $c->status, $history),
        );
    }

    public function testFailureKeepsStoredState(): void
    {
        self::boot(['locations-page1.json', 'locations-page2.json', new MockResponse('', ['http_code' => 503])]);
        self::updater()->update();

        $run = self::updater()->update();

        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertStringContainsString('HTTP 503', (string) $run->message);
        static::assertCount(5, self::points()->findAll());
    }

    public function testEmptyAnswerKeepsFreshState(): void
    {
        self::boot([
            'locations-page1.json',
            'locations-page2.json',
            new MockResponse('{"items": [], "next_path": null}'),
        ]);
        self::updater()->update();

        $run = self::updater()->update();

        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertSame('0 live charge points, keeping the stored state', $run->message);
        static::assertSame(ChargePointStatus::Available, self::point('DE*EWE*E012853S01*01')->status);
    }

    public function testStalePointsTurnUnknownAndOldOnesAreDropped(): void
    {
        $empty = new MockResponse('{"items": [], "next_path": null}');
        self::boot(['locations-page1.json', 'locations-page2.json', $empty, clone $empty]);
        self::updater()->update();

        // 25 hours later: nothing fresh is stored any more, so an empty answer is accepted
        static::mockTime('2026-12-18 12:00:00 UTC');
        $run = self::updater()->update();
        static::assertSame(ImportStatus::Success, $run->status);
        static::assertSame(ChargePointStatus::Unknown, self::point('DE*EWE*E012853S01*01')->status);
        $history = self::changes()->findByEvseId('DE*EWE*E012853S01*01');
        static::assertSame(ChargePointStatus::Unknown, array_last($history)?->status);

        // 31 days after the last fetch: gone
        static::mockTime('2027-01-17 12:00:00 UTC');
        self::updater()->update();
        static::assertCount(0, self::points()->findAll());
    }

    public function testHistoryOlderThan90DaysIsDeleted(): void
    {
        self::boot([
            'locations-page1.json',
            'locations-page2.json',
            'locations-page1.json',
            'locations-page2.json',
        ]);
        self::updater()->update();

        static::mockTime('2027-03-20 12:00:00 UTC');
        self::updater()->update();

        // The rows of 17.12.2026 are older than 90 days, but the newest row of a point stays: it is its status
        static::assertCount(1, self::changes()->findByEvseId('DE*EWE*E012853S01*01'));
        static::assertCount(5, self::points()->findAll());
    }

    /** @return iterable<string, array{string, string}> */
    public static function reportedTimes(): iterable
    {
        yield 'before our last fetch' => ['2026-12-17T09:00:00Z', '2026-12-17 11:10:00'];
        yield 'after our last fetch' => ['2026-12-17T11:05:00Z', '2026-12-17 11:05:00'];
        yield 'in the future' => ['2026-12-17T12:00:00Z', '2026-12-17 11:10:00'];
    }

    #[DataProvider('reportedTimes')]
    public function testHistoryRowNeverLiesBeforeTheLastFetch(string $reported, string $expected): void
    {
        $changed = str_replace(
            '"status": "CHARGING", "last_updated": "2026-12-17T10:50:00Z"',
            '"status": "AVAILABLE", "last_updated": "' . $reported . '"',
            (string) file_get_contents(self::FIXTURES . 'locations-page1.json'),
        );
        self::boot([
            'locations-page1.json',
            'locations-page2.json',
            new MockResponse($changed),
            'locations-page2.json',
        ]);
        self::updater()->update();

        static::mockTime('2026-12-17 11:10:00 UTC');
        self::updater()->update();

        $history = self::changes()->findByEvseId('DE*EWE*E012853S01*02');
        static::assertCount(2, $history);
        static::assertSame($expected, $history[1]->changedAt->format('Y-m-d H:i:s'));
    }

    public function testPointComingBackAfterTheStaleMarkIsStoredAfterTheUnknownRow(): void
    {
        $back = str_replace(
            '"status": "CHARGING", "last_updated": "2026-12-17T10:50:00Z"',
            '"status": "AVAILABLE", "last_updated": "2026-12-17T15:00:00Z"',
            (string) file_get_contents(self::FIXTURES . 'locations-page1.json'),
        );
        self::boot([
            'locations-page1.json',
            'locations-page2.json',
            new MockResponse('{"items": [], "next_path": null}'),
            new MockResponse($back),
            'locations-page2.json',
        ]);
        self::updater()->update();
        // 25 hours later the point is missing and turns unknown
        static::mockTime('2026-12-18 12:00:00 UTC');
        self::updater()->update();

        // It comes back with a status time from before the unknown row
        static::mockTime('2026-12-18 13:00:00 UTC');
        self::updater()->update();

        $history = self::changes()->findByEvseId('DE*EWE*E012853S01*02');
        static::assertSame(
            ['occupied 2026-12-17 11:00:00', 'unknown 2026-12-18 12:00:00', 'available 2026-12-18 13:00:00'],
            array_map(
                static fn(ChargePointStatusChange $change): string => (
                    $change->status->value . ' ' . $change->changedAt->format('Y-m-d H:i:s')
                ),
                $history,
            ),
        );
    }

    public function testSameEvseTwiceIsStoredOnceWithTheLatestStatus(): void
    {
        $page = json_encode([
            'items' => [[
                'id' => '80009',
                'source' => 'datex2_ewe',
                'address' => 'Fuggerstr. 1',
                'coordinates' => ['latitude' => 48.17912, 'longitude' => 10.75803],
                'operator' => ['name' => 'EWE Go GmbH'],
                'evses' => [
                    ['evse_id' => 'DE*DUP*E1', 'status' => 'AVAILABLE', 'last_updated' => '2026-12-17T10:00:00Z'],
                    ['evse_id' => 'DE*DUP*E1', 'status' => 'CHARGING', 'last_updated' => '2026-12-17T10:30:00Z'],
                ],
            ]],
            'next_path' => null,
        ], JSON_THROW_ON_ERROR);
        self::boot([new MockResponse($page)]);

        $run = self::updater()->update();

        static::assertSame(1, $run->rowCount);
        static::assertCount(1, self::points()->findAll());
        static::assertSame(ChargePointStatus::Occupied, self::point('DE*DUP*E1')->status);
        static::assertCount(1, self::changes()->findByEvseId('DE*DUP*E1'));
    }

    public function testDatabaseErrorEndsAsFailedRun(): void
    {
        self::boot(['locations-page1.json', 'locations-page2.json']);
        $container = static::getContainer();
        $broken = static::createStub(EntityManagerInterface::class);
        $broken->method('flush')->willThrowException(new ConnectionException('server has gone away'));
        $updater = new ChargingLiveUpdater(
            self::service(ChargingLiveClient::class),
            self::points(),
            self::changes(),
            self::service(ChargingStationRepository::class),
            self::service(ImportRunRepository::class),
            $broken,
            self::service(ManagerRegistry::class),
            self::service(LocalTime::class),
            new NullLogger(),
            self::service(ChargingUsageAggregator::class),
            50.0,
            150.0,
            22.0,
            24,
            30,
            90,
        );

        $run = $updater->update();

        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertSame('Database: server has gone away', $run->message);
        $stored = self::service(ImportRunRepository::class)->findOneBy(['type' => ImportType::ChargingLive]);
        static::assertSame(ImportStatus::Failed, $stored?->status);
        static::assertCount(0, self::points()->findAll());
    }

    public function testFirstRunAfterMidnightCondensesTheDayBefore(): void
    {
        self::boot([
            'locations-page1.json',
            'locations-page2.json',
            'locations-page1.json',
            'locations-page2.json',
        ]);
        self::updater()->update();

        // 01:10 local time on the 18th
        static::mockTime('2026-12-18 00:10:00 UTC');
        $run = self::updater()->update();

        static::assertSame(ImportStatus::Success, $run->status);
        static::assertStringEndsWith(', 1 days aggregated', (string) $run->message);
        $rows = self::service(ChargingUsageHourRepository::class)->findBy(['stationExternalId' => '900001']);
        // Both EWE points known from 12:00 local time on the 17th: 12 hours, one free and one occupied
        static::assertCount(12, $rows);
        static::assertSame([3600, 3600, 0], [
            $rows[0]->availableSeconds,
            $rows[0]->occupiedSeconds,
            $rows[0]->outOfServiceSeconds,
        ]);
    }

    /** @return iterable<string, array{Throwable}> */
    public static function aggregationErrors(): iterable
    {
        yield 'database' => [new ConnectionException('server has gone away')];
        yield 'anything else' => [new ValueError('"gone" is not a valid backing value')];
    }

    #[DataProvider('aggregationErrors')]
    public function testFailingAggregationLeavesTheLiveRunSuccessful(Throwable $error): void
    {
        self::boot([
            'locations-page1.json',
            'locations-page2.json',
            'locations-page1.json',
            'locations-page2.json',
        ]);
        self::updater()->update();
        $broken = static::createStub(EntityManagerInterface::class);
        $broken->method('flush')->willThrowException($error);
        $updater = new ChargingLiveUpdater(
            self::service(ChargingLiveClient::class),
            self::points(),
            self::changes(),
            self::service(ChargingStationRepository::class),
            self::service(ImportRunRepository::class),
            self::service(EntityManagerInterface::class),
            self::service(ManagerRegistry::class),
            self::service(LocalTime::class),
            new NullLogger(),
            new ChargingUsageAggregator(
                self::points(),
                self::changes(),
                self::service(ChargingUsageHourRepository::class),
                $broken,
                self::service(LocalTime::class),
            ),
            50.0,
            150.0,
            22.0,
            24,
            30,
            90,
        );

        static::mockTime('2026-12-18 00:10:00 UTC');
        $run = $updater->update();

        static::assertSame(ImportStatus::Success, $run->status);
        static::assertStringEndsWith(', usage aggregation failed', (string) $run->message);
        static::assertNotNull($run->id);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private static function service(string $id): object
    {
        $service = static::getContainer()->get($id);
        static::assertInstanceOf($id, $service);

        return $service;
    }
}
