<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\BalconyProvider;
use App\Api\LocalTime;
use App\Entity\PvUnit;
use App\Mastr\PvUnitRecord;
use App\Repository\PvUnitRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class BalconyProviderTest extends TestCase
{
    private static function unit(
        string $number,
        string $location,
        ?string $commissioned,
        float $kwp = 0.8,
        string $status = 'operating',
        ?string $decommissioned = null,
    ): PvUnit {
        return PvUnit::fromRecord(PvUnitRecord::fromArray([
            'mastrNumber' => $number,
            'grossKwp' => $kwp,
            'commissionedAt' => $commissioned,
            'decommissionedAt' => $decommissioned,
            'status' => $status,
            'location' => $location,
        ]), new DateTimeImmutable('2026-12-01'));
    }

    /**
     * @param list<PvUnit> $units
     */
    private static function provider(array $units): BalconyProvider
    {
        $repository = self::createStub(PvUnitRepository::class);
        $repository->method('findAll')->willReturn($units);

        return new BalconyProvider(
            $repository,
            new LocalTime(new MockClock('2026-12-17 11:00:00 UTC'), 'Europe/Berlin'),
            3,
        );
    }

    public function testCountsOperatingBalconyUnitsAndYearlyAdditions(): void
    {
        $provider = self::provider([
            self::unit('SEE1', 'building', '2020-05-01', 9.8),
            self::unit('SEE2', 'building', '2021-05-01', 7.0),
            self::unit('SEE3', 'balcony', '2024-04-01', 0.8),
            self::unit('SEE4', 'balcony', '2026-02-01', 0.6),
            self::unit('SEE5', 'balcony', '2026-03-01', 0.8),
            self::unit('SEE6', 'balcony', '2026-07-01', 0.4),
            // Decommissioned: counts in its commissioning year, not in units
            self::unit('SEE7', 'balcony', '2024-06-01', 0.8, 'decommissioned', '2025-01-10'),
            // Planned: counts nowhere
            self::unit('SEE8', 'balcony', null, 0.8, 'planned'),
        ]);

        $data = $provider->balcony();

        static::assertSame(4, $data['units']);
        // 2024 is hidden (2 devices) and one of them still runs: total minus the visible years would reveal it
        static::assertNull($data['kwp']);
        static::assertSame(round(4 / 6, 4), $data['shareOfUnits']);
        static::assertSame(3, $data['addedThisYear']);
        static::assertSame(3, $data['minGroup']);
        static::assertSame(
            [
                ['year' => 2024, 'added' => 2, 'addedKwp' => null],
                ['year' => 2025, 'added' => 0, 'addedKwp' => null],
                ['year' => 2026, 'added' => 3, 'addedKwp' => 1.8],
            ],
            $data['byYear'],
        );
        static::assertSame(['added' => 3, 'addedKwp' => 1.8], $provider->addedInYear(2026));
        static::assertSame(['added' => 0, 'addedKwp' => null], $provider->addedInYear(2019));
    }

    public function testShowsTheTotalOnlyWhenNoSingleDeviceCanBeDerived(): void
    {
        $visible = [
            self::unit('SEE1', 'balcony', '2026-02-01', 0.6),
            self::unit('SEE2', 'balcony', '2026-03-01', 0.8),
            self::unit('SEE3', 'balcony', '2026-07-01', 0.4),
        ];

        static::assertSame(1.8, self::provider($visible)->balcony()['kwp']);
        // Three hidden devices in 2020 and 2021 are not enough to single one out
        static::assertSame(
            4.2,
            self::provider([
                ...$visible,
                self::unit('SEE4', 'balcony', '2020-05-01', 0.8),
                self::unit('SEE5', 'balcony', '2021-05-01', 0.8),
                self::unit('SEE6', 'balcony', '2021-06-01', 0.8),
            ])->balcony()['kwp'],
        );
        // Fewer devices than the group size: no total either
        static::assertNull(self::provider([self::unit('SEE1', 'balcony', '2026-02-01')])->balcony()['kwp']);
    }

    public function testWithoutBalconyUnits(): void
    {
        $data = self::provider([self::unit('SEE1', 'building', '2020-05-01')])->balcony();

        static::assertSame(0, $data['units']);
        static::assertNull($data['kwp']);
        static::assertSame(0.0, $data['shareOfUnits']);
        static::assertSame([], $data['byYear']);
    }
}
