<?php

declare(strict_types=1);

namespace App\Tests\Functional\Hydro;

use App\Enum\ImportStatus;
use App\Hydro\RiverFlowUpdater;
use App\Repository\RiverFlowRepository;
use App\Tests\Functional\EstimationTestCase;
use ArrayObject;
use DateTimeImmutable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class RiverFlowUpdaterTest extends EstimationTestCase
{
    private static function updater(): RiverFlowUpdater
    {
        $updater = static::getContainer()->get(RiverFlowUpdater::class);
        static::assertInstanceOf(RiverFlowUpdater::class, $updater);

        return $updater;
    }

    private static function rows(): RiverFlowRepository
    {
        $rows = static::getContainer()->get(RiverFlowRepository::class);
        static::assertInstanceOf(RiverFlowRepository::class, $rows);

        return $rows;
    }

    public function testStoresEveryGaugeAndSkipsWithinTheInterval(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $calls = new ArrayObject();
        self::mockHnd(new MockHttpClient(static function (string $_method, string $url) use ($calls): MockResponse {
            $calls->append($url);

            return new MockResponse(self::hndDay(str_contains($url, 'langerringen') ? 0.9 : 5.0));
        }));

        $run = self::updater()->updateIfDue();

        static::assertNotNull($run);
        static::assertSame(ImportStatus::Success, $run->status);
        static::assertSame(96, $run->rowCount);
        static::assertSame(['https://hnd.test/tuerkheim', 'https://hnd.test/langerringen'], $calls->getArrayCopy());
        // 11:45 local is 10:45 UTC
        static::assertSame(5.0, self::rows()->latest('tuerkheim')['flowM3s'] ?? null);
        static::assertEquals(
            new DateTimeImmutable('2026-12-17 10:45 UTC'),
            self::rows()->latest('langerringen')['at'] ?? null,
        );
        static::assertSame(0.9, self::rows()->latest('langerringen')['flowM3s'] ?? null);

        static::assertNull(self::updater()->updateIfDue());
        static::assertCount(2, $calls);

        static::mockTime('2026-12-17 12:01:00 UTC');
        static::assertNotNull(self::updater()->updateIfDue());
        static::assertCount(4, $calls);
    }

    public function testOneFailingGaugeFailsTheRunButKeepsTheOther(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::mockHnd(new MockHttpClient(static fn(string $_method, string $url): MockResponse => str_contains(
            $url,
            'langerringen',
        )
                ? new MockResponse('<p>Wartung</p>')
                : new MockResponse(self::hndDay())));

        $run = self::updater()->updateIfDue();

        static::assertNotNull($run);
        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertStringContainsString('langerringen', (string) $run->message);
        static::assertNotNull(self::rows()->latest('tuerkheim'));
        static::assertNull(self::rows()->latest('langerringen'));
        // A failed run does not start the interval: the next cron tries again
        static::assertNotNull(self::updater()->updateIfDue());
    }

    public function testPurgesOldRows(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::mockHnd();
        $old = new DateTimeImmutable('2025-06-01 00:00 UTC');
        self::rows()->upsert('tuerkheim', [$old->getTimestamp() => 1.0]);

        self::updater()->updateIfDue();

        static::assertSame([], self::rows()->between('tuerkheim', $old, $old->modify('+1 day')));
    }
}
