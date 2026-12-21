<?php

declare(strict_types=1);

namespace App\Tests\Functional\Charging;

use App\Charging\Live\LiveChargePoint;
use App\Charging\Usage\ChargingUsageAggregator;
use App\Entity\ChargePointLive;
use App\Entity\ChargePointStatusChange;
use App\Entity\ChargingUsageHour;
use App\Enum\ChargePointStatus;
use App\Repository\ChargePointLiveRepository;
use App\Repository\ChargePointStatusChangeRepository;
use App\Repository\ChargingUsageHourRepository;
use App\Tests\Functional\EstimationTestCase;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;

final class ChargingUsageAggregatorTest extends EstimationTestCase
{
    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private static function service(string $id): object
    {
        $service = static::getContainer()->get($id);
        static::assertInstanceOf($id, $service);

        return $service;
    }

    private static function point(string $evseId, ?string $stationId): void
    {
        $em = self::service(EntityManagerInterface::class);
        $now = new DateTimeImmutable('2026-12-21 08:00:00');
        $row = self::service(ChargePointLiveRepository::class)->findAllIndexedByEvseId()[$evseId] ?? null;
        if (null === $row) {
            $row = new ChargePointLive($evseId, $now);
            $em->persist($row);
        }
        $row->record(
            new LiveChargePoint(
                $evseId,
                'datex2_ewe',
                'L1',
                'EWE Go GmbH',
                'Fuggerstr. 1',
                48.17912,
                10.75803,
                22.0,
                ChargePointStatus::Available,
                null,
            ),
            $stationId,
            $now,
        );
        $em->flush();
    }

    /** @param string $local local time (Europe/Berlin) */
    private static function change(string $evseId, ChargePointStatus $status, string $local): void
    {
        $em = self::service(EntityManagerInterface::class);
        $at = new DateTimeImmutable($local, new DateTimeZone('Europe/Berlin'))->setTimezone(new DateTimeZone('UTC'));
        $em->persist(new ChargePointStatusChange($evseId, $status, new DateTimeImmutable($at->format('Y-m-d H:i:s'))));
        $em->flush();
    }

    /** @param string $local local time (Europe/Berlin) */
    private static function aggregate(string $local): int
    {
        return self::service(ChargingUsageAggregator::class)
            ->aggregatePending(new DateTimeImmutable($local, new DateTimeZone('Europe/Berlin')));
    }

    /** @return array<string, array{int, int, int}> "station day hour" => seconds free, occupied, out of service */
    private static function rows(): array
    {
        $rows = [];
        foreach (self::service(ChargingUsageHourRepository::class)->findAll() as $row) {
            static::assertInstanceOf(ChargingUsageHour::class, $row);
            $rows[sprintf('%s %s %02d', $row->stationExternalId, $row->day->format('Y-m-d'), $row->hour)] = [
                $row->availableSeconds,
                $row->occupiedSeconds,
                $row->outOfServiceSeconds,
            ];
        }
        ksort($rows);

        return $rows;
    }

    public function testCondensesEveryFinishedDayPerStation(): void
    {
        static::bootKernel();
        self::point('A1', '900001');
        self::point('A2', '900001');
        self::point('B1', '900002');
        self::point('X1', null);
        self::change('A1', ChargePointStatus::Available, '2026-12-21 10:00:00');
        self::change('A2', ChargePointStatus::Available, '2026-12-21 10:00:00');
        self::change('A2', ChargePointStatus::Occupied, '2026-12-22 08:00:00');
        self::change('A2', ChargePointStatus::Available, '2026-12-22 09:00:00');
        self::change('B1', ChargePointStatus::OutOfService, '2026-12-21 12:00:00');
        self::change('X1', ChargePointStatus::Available, '2026-12-21 10:00:00');
        self::change('GONE', ChargePointStatus::Available, '2026-12-21 10:00:00');

        $days = self::aggregate('2026-12-24 00:10:00');

        $rows = self::rows();
        static::assertSame(3, $days);
        static::assertArrayNotHasKey('900001 2026-12-21 09', $rows);
        static::assertSame([7200, 0, 0], $rows['900001 2026-12-21 10']);
        static::assertSame([7200, 0, 0], $rows['900001 2026-12-22 07']);
        static::assertSame([3600, 3600, 0], $rows['900001 2026-12-22 08']);
        static::assertSame([7200, 0, 0], $rows['900001 2026-12-23 23']);
        static::assertSame([0, 0, 3600], $rows['900002 2026-12-21 12']);
        static::assertArrayNotHasKey('900001 2026-12-24 00', $rows);
        // 14 + 24 + 24 hours at the first station, 12 + 24 + 24 at the second, nothing for X1 and GONE
        static::assertCount(122, $rows);
    }

    public function testSecondRunOnTheSameDayDoesNothing(): void
    {
        static::bootKernel();
        self::point('A1', '900001');
        self::change('A1', ChargePointStatus::Available, '2026-12-21 10:00:00');
        self::aggregate('2026-12-23 00:10:00');
        $before = self::rows();

        static::assertSame(0, self::aggregate('2026-12-23 00:20:00'));
        static::assertSame($before, self::rows());
    }

    public function testWithoutHistoryNothingHappens(): void
    {
        static::bootKernel();

        static::assertSame(0, self::aggregate('2026-12-23 00:10:00'));
        static::assertSame([], self::rows());
    }

    public function testCatchesUpAtMost14DaysPerRun(): void
    {
        static::bootKernel();
        self::point('A1', '900001');
        self::change('A1', ChargePointStatus::Available, '2026-11-21 00:00:00');

        static::assertSame(14, self::aggregate('2026-12-21 00:10:00'));
        static::assertSame('2026-12-04', self::service(ChargingUsageHourRepository::class)->latestDay());
        static::assertSame(14, self::aggregate('2026-12-21 00:20:00'));
        static::assertSame(2, self::aggregate('2026-12-21 00:30:00'));
        static::assertSame('2026-12-20', self::service(ChargingUsageHourRepository::class)->latestDay());
    }

    public function testDaysWithoutDataDoNotStopTheCatchUp(): void
    {
        static::bootKernel();
        self::point('A1', '900001');
        self::change('A1', ChargePointStatus::Available, '2026-12-01 10:00:00');
        // Unknown for more than 14 days: these days produce no rows
        self::change('A1', ChargePointStatus::Unknown, '2026-12-02 10:00:00');
        self::change('A1', ChargePointStatus::Available, '2026-12-20 10:00:00');

        // 1., 2. and 20.–24.12. carry data
        static::assertSame(7, self::aggregate('2026-12-25 00:10:00'));
        static::assertSame('2026-12-24', self::service(ChargingUsageHourRepository::class)->latestDay());
        static::assertSame(0, self::aggregate('2026-12-25 00:20:00'));
    }

    public function testPointThatMovesToAnotherStationCountsThereFromThenOn(): void
    {
        static::bootKernel();
        self::point('A1', '900001');
        self::change('A1', ChargePointStatus::Occupied, '2026-12-21 00:00:00');
        self::aggregate('2026-12-22 00:10:00');

        self::point('A1', '900002');
        self::aggregate('2026-12-23 00:10:00');

        $rows = self::rows();
        static::assertSame([0, 3600, 0], $rows['900001 2026-12-21 12']);
        static::assertSame([0, 3600, 0], $rows['900002 2026-12-22 12']);
        static::assertCount(48, $rows);
    }

    public function testDayOfTheClockChangeHas23Hours(): void
    {
        static::bootKernel();
        self::point('A1', '900001');
        self::change('A1', ChargePointStatus::Available, '2027-03-27 00:00:00');

        self::aggregate('2027-03-29 00:10:00');

        $rows = self::rows();
        static::assertArrayNotHasKey('900001 2027-03-28 02', $rows);
        static::assertCount(47, $rows);
    }

    public function testCuttingTheHistoryKeepsTheNewestRowOfEveryPoint(): void
    {
        static::bootKernel();
        self::change('A', ChargePointStatus::Available, '2026-09-01 10:00:00');
        self::change('A', ChargePointStatus::Occupied, '2026-09-06 10:00:00');
        self::change('B', ChargePointStatus::Available, '2026-09-01 10:00:00');
        self::change('B', ChargePointStatus::Occupied, '2026-12-20 10:00:00');
        $changes = self::service(ChargePointStatusChangeRepository::class);

        $deleted = $changes->deleteBefore(new DateTimeImmutable('2026-09-22 00:00:00'));

        static::assertSame(2, $deleted);
        static::assertSame(
            [ChargePointStatus::Occupied],
            array_map(
                static fn(ChargePointStatusChange $change): ChargePointStatus => $change->status,
                $changes->findByEvseId('A'),
            ),
        );
        static::assertCount(1, $changes->findByEvseId('B'));
        static::assertSame('2026-09-06 08:00:00', $changes->earliestChange()?->format('Y-m-d H:i:s') ?? '');
    }
}
