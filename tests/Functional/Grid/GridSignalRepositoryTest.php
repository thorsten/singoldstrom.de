<?php

declare(strict_types=1);

namespace App\Tests\Functional\Grid;

use App\Entity\GridSignal;
use App\Repository\GridSignalRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class GridSignalRepositoryTest extends KernelTestCase
{
    private static function repository(): GridSignalRepository
    {
        $repository = static::getContainer()->get(GridSignalRepository::class);
        static::assertInstanceOf(GridSignalRepository::class, $repository);

        return $repository;
    }

    private static function store(string $timestamp, ?float $price, ?float $share, string $fetchedAt): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);
        $signal = new GridSignal(new DateTimeImmutable($timestamp), new DateTimeImmutable($fetchedAt));
        if (null !== $price) {
            $signal->recordPrice($price, new DateTimeImmutable($fetchedAt));
        }
        if (null !== $share) {
            $signal->recordRenewableShare($share, new DateTimeImmutable($fetchedAt));
        }
        $em->persist($signal);
        $em->flush();
    }

    public function testRangeQueriesAndLatestFetch(): void
    {
        static::bootKernel();
        self::store('2026-12-17 10:00 UTC', 80.0, 55.0, '2026-12-17 09:00 UTC');
        self::store('2026-12-17 10:15 UTC', null, 56.0, '2026-12-17 09:30 UTC');
        self::store('2026-12-18 10:00 UTC', null, 60.0, '2026-12-17 09:30 UTC');

        $from = new DateTimeImmutable('2026-12-17 00:00 UTC');
        $to = new DateTimeImmutable('2026-12-18 00:00 UTC');
        static::assertCount(2, self::repository()->findBetween($from, $to));
        static::assertSame(
            [
                new DateTimeImmutable('2026-12-17 10:00 UTC')->getTimestamp(),
                new DateTimeImmutable('2026-12-17 10:15 UTC')->getTimestamp(),
            ],
            array_keys(self::repository()->findIndexedBetween($from, $to)),
        );
        static::assertEquals(new DateTimeImmutable('2026-12-17 09:30 UTC'), self::repository()->findLatestFetchedAt());

        static::assertTrue(self::repository()->hasPriceBetween($from, $to));
        static::assertFalse(self::repository()->hasPriceBetween($to, $to->modify('+1 day')));
    }

    public function testEmptyTableAndCleanup(): void
    {
        static::bootKernel();
        static::assertNull(self::repository()->findLatestFetchedAt());

        self::store('2026-12-01 10:00 UTC', 80.0, 55.0, '2026-12-01 09:00 UTC');
        self::store('2026-12-17 10:00 UTC', 80.0, 55.0, '2026-12-17 09:00 UTC');

        static::assertSame(1, self::repository()->deleteBefore(new DateTimeImmutable('2026-12-10 00:00 UTC')));
        static::assertCount(1, self::repository()
            ->findBetween(
                new DateTimeImmutable('2026-11-01 00:00 UTC'),
                new DateTimeImmutable('2027-01-01 00:00 UTC'),
            ));
    }
}
