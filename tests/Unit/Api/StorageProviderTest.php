<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\LocalTime;
use App\Api\StorageProvider;
use App\Entity\PvUnit;
use App\Entity\StorageUnit;
use App\Enum\UnitStatus;
use App\Mastr\PvUnitRecord;
use App\Mastr\StorageUnitRecord;
use App\Repository\PvUnitRepository;
use App\Repository\StorageUnitRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class StorageProviderTest extends TestCase
{
    private static function storage(
        ?string $commissioned,
        float $kwh,
        float $kw = 5.0,
        string $status = 'operating',
        ?string $linked = null,
    ): StorageUnit {
        static $number = 0;

        return StorageUnit::fromRecord(StorageUnitRecord::fromArray([
            'mastrNumber' => 'SSE' . ++$number,
            'usableKwh' => $kwh,
            'powerKw' => $kw,
            'commissionedAt' => $commissioned,
            'decommissionedAt' => 'decommissioned' === $status ? '2025-01-01' : null,
            'status' => $status,
            'linkedPvUnitNumber' => $linked,
        ]), new DateTimeImmutable('2026-12-01'));
    }

    private static function pv(
        ?string $commissioned,
        float $kwp,
        string $location = 'building',
        string $status = 'operating',
    ): PvUnit {
        static $number = 0;

        return PvUnit::fromRecord(PvUnitRecord::fromArray([
            'mastrNumber' => 'SEE' . ++$number,
            'grossKwp' => $kwp,
            'commissionedAt' => $commissioned,
            'decommissionedAt' => null,
            'status' => $status,
            'location' => $location,
        ]), new DateTimeImmutable('2026-12-01'));
    }

    /**
     * @param list<StorageUnit> $storage
     * @param list<PvUnit> $pv
     */
    private static function provider(array $storage, array $pv): StorageProvider
    {
        $operating = static fn(PvUnit|StorageUnit $unit): bool => UnitStatus::Operating === $unit->status;
        $storageRepository = self::createStub(StorageUnitRepository::class);
        $storageRepository->method('findAll')->willReturn($storage);
        $storageRepository->method('findOperating')->willReturn(array_values(array_filter($storage, $operating)));
        $pvRepository = self::createStub(PvUnitRepository::class);
        $pvRepository->method('findAll')->willReturn($pv);
        $pvRepository->method('findOperating')->willReturn(array_values(array_filter($pv, $operating)));

        return new StorageProvider(
            $storageRepository,
            $pvRepository,
            new LocalTime(new MockClock('2026-12-17 11:00:00 UTC'), 'Europe/Berlin'),
            3,
        );
    }

    public function testTotalsOfTheOperatingUnits(): void
    {
        $data = self::provider(
            [
                self::storage('2023-05-01', 10.0, 5.0, linked: 'SEE1'),
                self::storage('2023-06-01', 8.0, 4.0),
                self::storage('2024-06-01', 6.0, 3.0, linked: 'SEE2'),
                // No capacity in the register: a unit, but not part of the median
                self::storage('2024-07-01', 0.0, 2.5),
                // Not operating any more: only in its commissioning year
                self::storage('2022-01-01', 50.0, 20.0, 'decommissioned'),
            ],
            [
                self::pv('2023-05-01', 30.0),
                self::pv('2024-05-01', 18.0),
                self::pv('2027-01-01', 99.0, status: 'planned'),
            ],
        )
            ->storage();

        static::assertSame(4, $data['units']);
        static::assertSame(24.0, $data['capacityKwh']);
        static::assertSame(14.5, $data['powerKw']);
        static::assertSame(8.0, $data['medianKwh']);
        static::assertSame(0.5, $data['kwhPerKwp']);
        static::assertSame(0.5, $data['linkedShare']);
        static::assertSame(3, $data['minGroup']);
        static::assertSame(2026, $data['currentYear']);
    }

    public function testYearsCompareNewStorageWithNewSolarUnits(): void
    {
        $data = self::provider(
            [
                self::storage('2022-01-01', 50.0, 20.0, 'decommissioned'),
                self::storage('2024-03-01', 10.0),
                self::storage('2024-06-01', 8.0),
                self::storage('2024-09-01', 6.0),
                // One large unit does not move the typical size
                self::storage('2024-09-15', 900.0),
                self::storage('2024-10-01', 0.0),
                self::storage('2025-02-01', 12.0),
                self::storage('2027-02-01', 12.0, status: 'planned'),
                self::storage(null, 12.0),
            ],
            [
                self::pv('2022-02-01', 9.0),
                self::pv('2022-03-01', 9.0),
                self::pv('2024-02-01', 9.0),
                self::pv('2024-03-01', 9.0),
                self::pv('2024-04-01', 9.0),
                self::pv('2024-05-01', 9.0),
                self::pv('2024-06-01', 9.0),
                // Balcony units and planned units do not count as new solar units
                self::pv('2024-07-01', 0.8, 'balcony'),
                self::pv('2025-07-01', 0.8, 'balcony'),
                self::pv('2027-01-01', 9.0, status: 'planned'),
            ],
        )
            ->storage();

        static::assertSame(
            [
                // A single unit: no median, its size stays hidden
                ['year' => 2022, 'added' => 1, 'medianKwh' => null, 'addedPvUnits' => 2, 'perHundredPvUnits' => 50.0],
                ['year' => 2023, 'added' => 0, 'medianKwh' => null, 'addedPvUnits' => 0, 'perHundredPvUnits' => null],
                ['year' => 2024, 'added' => 5, 'medianKwh' => 9.0, 'addedPvUnits' => 5, 'perHundredPvUnits' => 100.0],
                // Storage without a new solar unit in the same year: no ratio
                ['year' => 2025, 'added' => 1, 'medianKwh' => null, 'addedPvUnits' => 0, 'perHundredPvUnits' => null],
                ['year' => 2026, 'added' => 0, 'medianKwh' => null, 'addedPvUnits' => 0, 'perHundredPvUnits' => null],
            ],
            $data['years'],
        );
    }

    public function testWithoutStorageEverythingIsEmpty(): void
    {
        $data = self::provider([], [])->storage();

        static::assertSame(0, $data['units']);
        static::assertSame(0.0, $data['capacityKwh']);
        static::assertNull($data['medianKwh']);
        static::assertNull($data['kwhPerKwp']);
        static::assertSame(0.0, $data['linkedShare']);
        static::assertSame([], $data['years']);
    }
}
