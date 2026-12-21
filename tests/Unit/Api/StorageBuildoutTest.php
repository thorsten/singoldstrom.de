<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\StorageBuildout;
use App\Entity\StorageUnit;
use App\Mastr\StorageUnitRecord;
use App\Repository\StorageUnitRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class StorageBuildoutTest extends TestCase
{
    private static function unit(
        ?string $commissioned,
        float $kwh,
        ?string $decommissioned = null,
        string $status = 'operating',
    ): StorageUnit {
        static $number = 0;

        return StorageUnit::fromRecord(StorageUnitRecord::fromArray([
            'mastrNumber' => 'SSE' . ++$number,
            'usableKwh' => $kwh,
            'powerKw' => 5.0,
            'commissionedAt' => $commissioned,
            'decommissionedAt' => $decommissioned,
            'status' => null === $decommissioned ? $status : 'decommissioned',
        ]), new DateTimeImmutable('2026-12-01'));
    }

    /**
     * @param list<StorageUnit> $units
     *
     * @return array<int, array{addedStorageKwh: ?float, cumulativeStorageKwh: ?float}>
     */
    private static function years(array $units, int $first, int $last): array
    {
        $repository = self::createStub(StorageUnitRepository::class);
        $repository->method('findAll')->willReturn($units);

        return new StorageBuildout($repository, 3)->years($first, $last);
    }

    /**
     * @return array{addedStorageKwh: ?float, cumulativeStorageKwh: ?float}
     */
    private static function row(?float $added, ?float $cumulative): array
    {
        return ['addedStorageKwh' => $added, 'cumulativeStorageKwh' => $cumulative];
    }

    public function testASingleUnitStaysHiddenUntilAGroupHasComeTogether(): void
    {
        $years = self::years(
            [
                self::unit('2019-04-01', 9.6),
                self::unit('2021-04-01', 7.0),
                self::unit('2022-01-01', 5.0),
                self::unit('2022-02-01', 6.0),
                self::unit('2022-03-01', 7.0),
                self::unit('2023-03-01', 8.0),
                self::unit('2023-04-01', 8.0),
                self::unit('2023-05-01', 8.0),
                self::unit('2027-01-01', 99.0, status: 'planned'),
                self::unit(null, 99.0),
            ],
            2018,
            2024,
        );

        static::assertSame(
            [
                2018 => self::row(0.0, 0.0),
                // One unit: neither its capacity nor the step of the total
                2019 => self::row(null, null),
                // Nothing new, but the total would still be that one unit
                2020 => self::row(0.0, null),
                2021 => self::row(null, null),
                // Five units since the total last appeared: the total is back. The added value stays hidden, or
                // total minus added would give the two units from 2019 and 2021
                2022 => self::row(null, 34.6),
                2023 => self::row(24.0, 58.6),
                2024 => self::row(0.0, 58.6),
            ],
            $years,
        );
    }

    public function testAUnitThatLeavesIsNotGivenAwayEither(): void
    {
        $years = self::years(
            [
                self::unit('2020-01-01', 5.0),
                self::unit('2020-02-01', 6.0),
                self::unit('2020-03-01', 7.0),
                // Leaves in 2021, the year three others arrive
                self::unit('2020-04-01', 40.0, '2021-06-01'),
                self::unit('2021-01-01', 8.0),
                self::unit('2021-02-01', 8.0),
                self::unit('2021-03-01', 8.0),
                // Leaves in 2022 on its own
                self::unit('2020-05-01', 30.0, '2022-06-01'),
            ],
            2020,
            2023,
        );

        static::assertSame(
            [
                2020 => self::row(88.0, 88.0),
                // Total 2020 + added − total 2021 would be the unit that left: the added value is hidden
                2021 => self::row(null, 72.0),
                // One unit gone, nothing new: the total would show its capacity
                2022 => self::row(0.0, null),
                2023 => self::row(0.0, null),
            ],
            $years,
        );
    }

    public function testUnitsFromBeforeTheFirstYearCountAsPending(): void
    {
        $years = self::years([self::unit('2015-01-01', 9.0), self::unit('2020-01-01', 5.0)], 2019, 2020);

        static::assertSame([2019 => self::row(0.0, null), 2020 => self::row(null, null)], $years);
    }
}
