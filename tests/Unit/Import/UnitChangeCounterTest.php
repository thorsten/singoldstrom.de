<?php

declare(strict_types=1);

namespace App\Tests\Unit\Import;

use App\Entity\PvUnit;
use App\Entity\StorageUnit;
use App\Import\UnitChangeCounter;
use App\Import\UnitChanges;
use App\Mastr\PvUnitRecord;
use App\Mastr\StorageUnitRecord;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class UnitChangeCounterTest extends TestCase
{
    private const string COMPARED_TO = '2026-12-10T03:00:00+00:00';

    private static function pvRecord(
        string $number,
        float $kwp,
        string $status = 'operating',
        string $location = 'building',
    ): PvUnitRecord {
        return PvUnitRecord::fromArray([
            'mastrNumber' => $number,
            'grossKwp' => $kwp,
            'status' => $status,
            'location' => $location,
        ]);
    }

    private static function pvUnit(
        string $number,
        float $kwp,
        string $status = 'operating',
        string $location = 'building',
    ): PvUnit {
        return PvUnit::fromRecord(
            self::pvRecord($number, $kwp, $status, $location),
            new DateTimeImmutable(self::COMPARED_TO),
        );
    }

    private static function storageRecord(string $number, float $kwh, string $status = 'operating'): StorageUnitRecord
    {
        return StorageUnitRecord::fromArray(['mastrNumber' => $number, 'usableKwh' => $kwh, 'status' => $status]);
    }

    private static function storageUnit(string $number, float $kwh, string $status = 'operating'): StorageUnit
    {
        return StorageUnit::fromRecord(
            self::storageRecord($number, $kwh, $status),
            new DateTimeImmutable(self::COMPARED_TO),
        );
    }

    /**
     * @param array<string, PvUnit> $pvBefore
     * @param array<string, PvUnitRecord> $pvAfter
     * @param array<string, StorageUnit> $storageBefore
     * @param array<string, StorageUnitRecord> $storageAfter
     */
    private static function diff(
        array $pvBefore,
        array $pvAfter,
        array $storageBefore = [],
        array $storageAfter = [],
    ): UnitChanges {
        return new UnitChangeCounter()->count(
            new DateTimeImmutable(self::COMPARED_TO),
            $pvBefore,
            $pvAfter,
            $storageBefore,
            $storageAfter,
        );
    }

    public function testNewOperatingNumberIsAdded(): void
    {
        $changes = self::diff([], ['A' => self::pvRecord('A', 9.8)]);

        static::assertSame(1, $changes->pvAdded);
        static::assertSame(9.8, $changes->pvAddedKwp);
        static::assertSame(0, $changes->pvRemoved);
        static::assertSame(self::COMPARED_TO, $changes->comparedTo->format(DATE_ATOM));
    }

    public function testNewPlannedNumberIsNotAdded(): void
    {
        $changes = self::diff([], ['A' => self::pvRecord('A', 20.0, 'planned')]);

        static::assertSame(0, $changes->pvAdded);
        static::assertSame(0.0, $changes->pvAddedKwp);
    }

    public function testPlannedToOperatingIsAdded(): void
    {
        $changes = self::diff(['A' => self::pvUnit('A', 20.0, 'planned')], ['A' => self::pvRecord('A', 20.0)]);

        static::assertSame(1, $changes->pvAdded);
        static::assertSame(20.0, $changes->pvAddedKwp);
    }

    public function testOperatingToDecommissionedIsRemovedWithOldCapacity(): void
    {
        $changes = self::diff(['A' => self::pvUnit('A', 6.2)], ['A' => self::pvRecord('A', 0.0, 'decommissioned')]);

        static::assertSame(1, $changes->pvRemoved);
        static::assertSame(6.2, $changes->pvRemovedKwp);
        static::assertSame(0, $changes->pvAdded);
    }

    public function testTemporarilyDecommissionedCountsAsRemovedAndBackAsAdded(): void
    {
        $out = self::diff(['A' => self::pvUnit('A', 5.0)], ['A' => self::pvRecord(
            'A',
            5.0,
            'temporarily_decommissioned',
        )]);
        static::assertSame(1, $out->pvRemoved);

        $back = self::diff(['A' => self::pvUnit('A', 5.0, 'temporarily_decommissioned')], ['A' => self::pvRecord(
            'A',
            5.0,
        )]);
        static::assertSame(1, $back->pvAdded);
    }

    public function testMissingNumberIsRemovedOnlyIfItWasOperating(): void
    {
        $changes = self::diff(['A' => self::pvUnit('A', 6.2), 'B' => self::pvUnit('B', 4.5, 'decommissioned')], []);

        static::assertSame(1, $changes->pvRemoved);
        static::assertSame(6.2, $changes->pvRemovedKwp);
    }

    public function testNumberThatReappearsAsOperatingIsAdded(): void
    {
        // Missing in the previous import (removed then), back now
        $changes = self::diff(['B' => self::pvUnit('B', 1.0)], [
            'A' => self::pvRecord('A', 3.0),
            'B' => self::pvRecord('B', 1.0),
        ]);

        static::assertSame(1, $changes->pvAdded);
        static::assertSame(3.0, $changes->pvAddedKwp);
    }

    public function testCapacityChangeOfOperatingUnitIsIgnored(): void
    {
        $changes = self::diff(['A' => self::pvUnit('A', 10.0)], ['A' => self::pvRecord('A', 12.0)]);

        static::assertSame(0, $changes->pvAdded);
        static::assertSame(0, $changes->pvRemoved);
    }

    public function testBalconyIsSubsetOfAdded(): void
    {
        $changes = self::diff([], [
            'A' => self::pvRecord('A', 0.8, location: 'balcony'),
            'B' => self::pvRecord('B', 0.6, location: 'balcony'),
            'C' => self::pvRecord('C', 9.0),
        ]);

        static::assertSame(3, $changes->pvAdded);
        static::assertEqualsWithDelta(10.4, $changes->pvAddedKwp, 0.0001);
        static::assertSame(2, $changes->balconyAdded);
        static::assertEqualsWithDelta(1.4, $changes->balconyAddedKwp, 0.0001);
    }

    public function testStorageAddedAndRemoved(): void
    {
        $changes = self::diff(
            [],
            [],
            ['S1' => self::storageUnit('S1', 9.6), 'S2' => self::storageUnit('S2', 15.0)],
            [
                'S1' => self::storageRecord('S1', 9.6, 'decommissioned'),
                'S2' => self::storageRecord('S2', 15.0),
                'S3' => self::storageRecord('S3', 5.0),
            ],
        );

        static::assertSame(1, $changes->storageAdded);
        static::assertSame(5.0, $changes->storageAddedKwh);
        static::assertSame(1, $changes->storageRemoved);
        static::assertSame(9.6, $changes->storageRemovedKwh);
    }
}
