<?php

declare(strict_types=1);

namespace App\Tests\Functional\Weather;

use App\Repository\WeatherHourRepository;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class WeatherHourRepositoryTest extends KernelTestCase
{
    private static function repository(): WeatherHourRepository
    {
        static::bootKernel();
        $repository = static::getContainer()->get(WeatherHourRepository::class);
        static::assertInstanceOf(WeatherHourRepository::class, $repository);

        return $repository;
    }

    public function testUpsertKeepsArchiveRowsAndReadsRanges(): void
    {
        $repository = self::repository();
        $now = new DateTimeImmutable('2026-12-17 11:00 UTC');
        $h0 = new DateTimeImmutable('2026-12-10 00:00 UTC')->getTimestamp();

        static::assertNull($repository->earliestHour());
        static::assertSame(0, $repository->upsert([], WeatherHourRepository::FORECAST, $now));
        static::assertSame(2, $repository->upsert(
            [$h0 => -1.0, $h0 + 3600 => -2.0],
            WeatherHourRepository::ARCHIVE,
            $now,
        ));
        // Forecast: overwrites nothing from the archive, adds the new hour
        static::assertSame(1, $repository->upsert(
            [$h0 => 5.0, $h0 + 7200 => 3.0],
            WeatherHourRepository::FORECAST,
            $now,
        ));
        // Forecast over forecast: updates
        static::assertSame(1, $repository->upsert([$h0 + 7200 => 4.0], WeatherHourRepository::FORECAST, $now));

        static::assertSame(
            [$h0 => -1.0, $h0 + 3600 => -2.0, $h0 + 7200 => 4.0],
            $repository->temperatures(new DateTimeImmutable('@' . $h0), new DateTimeImmutable('@' . ($h0 + 10_800))),
        );
        static::assertSame(
            [],
            $repository->temperatures(
                new DateTimeImmutable('@' . ($h0 + 10_800)),
                new DateTimeImmutable('@' . ($h0 + 20_000)),
            ),
        );
        static::assertEquals(new DateTimeImmutable('2026-12-10 00:00 UTC'), $repository->earliestHour());
    }
}
