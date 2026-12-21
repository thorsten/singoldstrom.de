<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\EegExpiryProvider;
use App\Api\LocalTime;
use App\Entity\PvUnit;
use App\Mastr\PvUnitRecord;
use App\Repository\PvUnitRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class EegExpiryProviderTest extends TestCase
{
    private static function unit(
        string $number,
        ?string $commissioned,
        float $kwp,
        string $location = 'building',
    ): PvUnit {
        return PvUnit::fromRecord(PvUnitRecord::fromArray([
            'mastrNumber' => $number,
            'grossKwp' => $kwp,
            'commissionedAt' => $commissioned,
            'decommissionedAt' => null,
            'status' => 'operating',
            'location' => $location,
        ]), new DateTimeImmutable('2026-12-01'));
    }

    /**
     * @param list<PvUnit> $units operating units
     */
    private static function provider(array $units): EegExpiryProvider
    {
        $repository = self::createStub(PvUnitRepository::class);
        $repository->method('findOperating')->willReturn($units);

        return new EegExpiryProvider(
            $repository,
            new LocalTime(new MockClock('2026-12-17 11:00:00 UTC'), 'Europe/Berlin'),
            20,
            2000,
            5,
        );
    }

    public function testFundingEndsTwentyCalendarYearsAfterTheCommissioningYear(): void
    {
        $data = self::provider([
            // Older than the EEG: counts from 2000, ended in 2020
            self::unit('SEE1', '1996-08-01', 2.0),
            self::unit('SEE2', '2000-12-31', 3.0),
            // Ended last year
            self::unit('SEE3', '2005-01-01', 5.0),
            // Still funded until 31.12.2026: outlook, not expired
            self::unit('SEE4', '2006-06-30', 10.0),
            self::unit('SEE5', '2006-07-01', 4.5),
            // Last year of the outlook (2026 to 2030)
            self::unit('SEE6', '2010-03-01', 30.0),
            // Beyond the outlook
            self::unit('SEE7', '2011-03-01', 100.0),
            // Balcony units and units without a date are left out
            self::unit('SEE8', '2006-03-01', 0.8, 'balcony'),
            self::unit('SEE9', null, 7.0),
        ])->expiry();

        static::assertSame(20, $data['fundingYears']);
        static::assertSame(2000, $data['startYear']);
        static::assertSame(2026, $data['currentYear']);
        static::assertSame(154.5, $data['totalKwp']);
        static::assertSame(7, $data['totalUnits']);
        static::assertSame(['kwp' => 10.0, 'units' => 3], $data['expired']);
        static::assertSame(['untilYear' => 2030, 'kwp' => 44.5, 'units' => 3], $data['outlook']);
        static::assertSame(
            [
                ['year' => 2020, 'kwp' => 5.0, 'units' => 2],
                ['year' => 2021, 'kwp' => 0.0, 'units' => 0],
                ['year' => 2022, 'kwp' => 0.0, 'units' => 0],
                ['year' => 2023, 'kwp' => 0.0, 'units' => 0],
                ['year' => 2024, 'kwp' => 0.0, 'units' => 0],
                ['year' => 2025, 'kwp' => 5.0, 'units' => 1],
                ['year' => 2026, 'kwp' => 14.5, 'units' => 2],
                ['year' => 2027, 'kwp' => 0.0, 'units' => 0],
                ['year' => 2028, 'kwp' => 0.0, 'units' => 0],
                ['year' => 2029, 'kwp' => 0.0, 'units' => 0],
                ['year' => 2030, 'kwp' => 30.0, 'units' => 1],
                ['year' => 2031, 'kwp' => 100.0, 'units' => 1],
            ],
            $data['years'],
        );
    }

    public function testEmptyWithoutUnits(): void
    {
        $data = self::provider([])->expiry();

        static::assertSame([], $data['years']);
        static::assertSame(0.0, $data['totalKwp']);
        static::assertSame(['kwp' => 0.0, 'units' => 0], $data['expired']);
        static::assertSame(['untilYear' => 2030, 'kwp' => 0.0, 'units' => 0], $data['outlook']);
    }
}
