<?php

declare(strict_types=1);

namespace App\Tests\Functional\Grid;

use App\Entity\GridMix;
use App\Grid\PowerMixUpdater;
use App\Repository\GridMixRepository;
use App\Tests\Functional\EstimationTestCase;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class PowerMixUpdaterTest extends EstimationTestCase
{
    /** The real answer of 20.12.2026, fetched at 08:09 UTC, ends at 06:30 UTC */
    private const string FETCHED = '2026-12-20 08:09:00 UTC';
    private const string FIXTURES = __DIR__ . '/../../Fixtures/energy-charts/';

    private static function updater(): PowerMixUpdater
    {
        $updater = static::getContainer()->get(PowerMixUpdater::class);
        static::assertInstanceOf(PowerMixUpdater::class, $updater);

        return $updater;
    }

    private static function repository(): GridMixRepository
    {
        $repository = static::getContainer()->get(GridMixRepository::class);
        static::assertInstanceOf(GridMixRepository::class, $repository);

        return $repository;
    }

    /**
     * @param list<string> $urls
     */
    private static function mock(string $fixture, array &$urls): void
    {
        self::mockEnergyCharts(new MockHttpClient(static function (string $_method, string $url) use (
            &$urls,
            $fixture,
        ): MockResponse {
            $urls[] = $url;

            return new MockResponse((string) file_get_contents(self::FIXTURES . $fixture));
        }));
    }

    public function testStoresEveryCompleteStep(): void
    {
        static::mockTime(self::FETCHED);
        static::bootKernel();
        $urls = [];
        self::mock('public_power.json', $urls);

        static::assertSame('power mix updated', self::updater()->updateIfDue());

        static::assertSame(31, self::repository()->count());
        $latest = self::repository()->findLatest();
        static::assertInstanceOf(GridMix::class, $latest);
        static::assertEquals(new DateTimeImmutable('2026-12-20 06:30 UTC'), $latest->timestamp);
        static::assertEqualsWithDelta(12505.5, $latest->mix['wind'], 0.01);
        static::assertSame(46278.7, $latest->loadMw);
        static::assertEquals(new DateTimeImmutable(self::FETCHED), self::repository()->findLatestFetchedAt());
    }

    public function testAsksForTheLastHoursAcrossMidnight(): void
    {
        // 00:20 in Germany: the current day has no complete step yet, the newest ones belong to yesterday
        static::mockTime('2026-12-20 23:20:00 UTC');
        static::bootKernel();
        $urls = [];
        self::mock('public_power.json', $urls);

        self::updater()->updateIfDue();

        static::assertStringContainsString('start=2026-12-20T17:20Z&end=2026-12-20T23:20Z', $urls[0]);
    }

    public function testSkipsStepsWithMissingSeries(): void
    {
        static::mockTime(self::FETCHED);
        static::bootKernel();
        $urls = [];
        self::mock('public_power_trailing_nulls.json', $urls);

        self::updater()->updateIfDue();

        static::assertSame(29, self::repository()->count());
        $latest = self::repository()->findLatest();
        static::assertInstanceOf(GridMix::class, $latest);
        static::assertEquals(new DateTimeImmutable('2026-12-20 06:00 UTC'), $latest->timestamp);
    }

    public function testNotDueWithin30Minutes(): void
    {
        static::mockTime(self::FETCHED);
        static::bootKernel();
        $urls = [];
        self::mock('public_power.json', $urls);
        self::updater()->updateIfDue();

        static::mockTime('2026-12-20 08:30:00 UTC');
        static::assertSame('', self::updater()->updateIfDue());
        static::assertCount(1, $urls);

        static::mockTime('2026-12-20 08:40:00 UTC');
        static::assertSame('power mix updated', self::updater()->updateIfDue());
        static::assertCount(2, $urls);
        static::assertSame(31, self::repository()->count());
    }

    public function testFailureIsReportedNotThrown(): void
    {
        static::mockTime(self::FETCHED);
        static::bootKernel();
        self::mockEnergyCharts(new MockHttpClient(new MockResponse('', ['http_code' => 500])));

        static::assertSame('power mix failed: Energy-Charts HTTP 500 on /public_power', self::updater()->updateIfDue());
        static::assertSame(0, self::repository()->count());
    }

    public function testOldStepsAreRemoved(): void
    {
        static::mockTime(self::FETCHED);
        static::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);
        $old = new GridMix(
            new DateTimeImmutable('2026-12-17 12:00 UTC'),
            new DateTimeImmutable('2026-12-17 12:40 UTC'),
        );
        $old->record(['solar' => 1.0], null, new DateTimeImmutable('2026-12-17 12:40 UTC'));
        $em->persist($old);
        $em->flush();
        $urls = [];
        self::mock('public_power.json', $urls);

        self::updater()->updateIfDue();

        static::assertNull(
            self::repository()->findOneBy(['timestamp' => new DateTimeImmutable('2026-12-17 12:00 UTC')]),
        );
    }
}
