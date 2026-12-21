<?php

declare(strict_types=1);

namespace App\Tests\Functional\Charging;

use App\Charging\Live\ChargingLiveClient;
use App\Charging\Live\ChargingLiveUpdater;
use App\Entity\ChargePointLive;
use App\Enum\ChargePointStatus;
use App\Enum\ImportStatus;
use App\Import\ChargingImporter;
use App\Repository\ChargePointLiveRepository;
use App\Repository\ChargePointStatusChangeRepository;
use App\Tests\Functional\EstimationTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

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
        // A new point gets its first history row at its last status change
        $history = self::changes()->findByEvseId('DE*EWE*E012853S01*01');
        static::assertCount(1, $history);
        static::assertSame('2026-12-17 10:30:00', $history[0]->changedAt->format('Y-m-d H:i:s'));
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

        // The first rows (17.12.2026) are older than 90 days; the points themselves are fresh again
        static::assertCount(0, self::changes()->findByEvseId('DE*EWE*E012853S01*01'));
        static::assertCount(5, self::points()->findAll());
    }
}
