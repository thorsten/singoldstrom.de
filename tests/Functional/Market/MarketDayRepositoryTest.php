<?php

declare(strict_types=1);

namespace App\Tests\Functional\Market;

use App\Entity\MarketDay;
use App\Market\MarketDayFigures;
use App\Repository\MarketDayRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class MarketDayRepositoryTest extends KernelTestCase
{
    private static function local(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('Europe/Berlin'));
    }

    private static function store(string $date, float $valueEur, string $computedAt): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);
        $day = new MarketDay(self::local($date), new DateTimeImmutable($computedAt));
        $day->record(new MarketDayFigures(1000.0, $valueEur, 4, 200.0, 1.0, 96), new DateTimeImmutable($computedAt));
        $em->persist($day);
        $em->flush();
        $em->clear();
    }

    private static function repository(): MarketDayRepository
    {
        $repository = static::getContainer()->get(MarketDayRepository::class);
        static::assertInstanceOf(MarketDayRepository::class, $repository);

        return $repository;
    }

    public function testFindsDaysFromADateInOrder(): void
    {
        static::bootKernel();
        self::store('2026-12-19', 30.0, '2026-12-19 10:00 UTC');
        self::store('2026-11-30', 10.0, '2026-12-01 00:15 UTC');
        self::store('2026-12-01', 20.0, '2026-12-02 00:15 UTC');

        $days = self::repository()->findFrom(self::local('2026-12-01'));

        static::assertSame(
            ['2026-12-01', '2026-12-19'],
            array_map(static fn(MarketDay $day): string => $day->date->format('Y-m-d'), $days),
        );
        static::assertSame(4, $days[0]->negativeQuarterHours);
    }

    public function testFindsOneDayAndTheLatestComputation(): void
    {
        static::bootKernel();
        self::store('2026-12-18', 20.0, '2026-12-19 00:15 UTC');
        self::store('2026-12-19', 30.0, '2026-12-19 10:00 UTC');

        static::assertSame(20.0, self::repository()->findOneByDate(self::local('2026-12-18'))?->valueEur);
        static::assertNull(self::repository()->findOneByDate(self::local('2026-12-17')));
        static::assertSame('2026-12-19 10:00', self::repository()->findLatestComputedAt()?->format('Y-m-d H:i'));
    }

    public function testEmptyTable(): void
    {
        static::bootKernel();

        static::assertNull(self::repository()->findLatestComputedAt());
        static::assertSame([], self::repository()->findFrom(self::local('2026-01-01')));
    }
}
