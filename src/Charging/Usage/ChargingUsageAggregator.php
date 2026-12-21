<?php

declare(strict_types=1);

namespace App\Charging\Usage;

use App\Api\LocalTime;
use App\Entity\ChargingUsageHour;
use App\Enum\ChargePointStatus;
use App\Repository\ChargePointLiveRepository;
use App\Repository\ChargePointStatusChangeRepository;
use App\Repository\ChargingUsageHourRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Condenses the status history into seconds per register station, local day and hour. Runs inside the charging cron;
 * the work only falls due in the first run after midnight. Charge points without a register station are left out:
 * behind them can be a private wallbox.
 */
final readonly class ChargingUsageAggregator
{
    /** A longer gap is caught up over several runs, so one cron call stays short. Days without data do not count. */
    private const int MAX_DAYS = 14;

    public function __construct(
        private ChargePointLiveRepository $points,
        private ChargePointStatusChangeRepository $changes,
        private ChargingUsageHourRepository $usage,
        private EntityManagerInterface $entityManager,
        private LocalTime $time,
    ) {}

    /**
     * @return int finished local days with data condensed in this run, from the day after the last condensed one
     */
    public function aggregatePending(DateTimeImmutable $now): int
    {
        $zone = $this->time->zone;
        $utc = new DateTimeZone('UTC');
        $today = $now->setTimezone($zone)->setTime(0, 0);
        $latest = $this->usage->latestDay();
        $first = null === $latest ? $this->firstDay($zone) : new DateTimeImmutable($latest, $zone)->modify('+1 day');
        if (null === $first || $first >= $today) {
            return 0;
        }

        $stations = [];
        foreach ($this->points->findAll() as $point) {
            if (null === $point->stationExternalId) {
                continue;
            }
            $stations[$point->evseId] = $point->stationExternalId;
        }
        // Stored times are UTC wall time
        $history = $this->changes->historyByEvse(
            new DateTimeImmutable($today->setTimezone($utc)->format('Y-m-d H:i:s')),
        );

        $days = 0;
        // Progress is the newest stored day. A day without data stores nothing, so it must not use up the limit:
        // 14 empty days in a row would otherwise be condensed again in every run and never be passed.
        for ($day = $first; $day < $today && $days < self::MAX_DAYS; $day = $day->modify('+1 day')) {
            $days += $this->aggregateDay($day, $history, $stations, $zone) ? 1 : 0;
        }

        return $days;
    }

    private function firstDay(DateTimeZone $zone): ?DateTimeImmutable
    {
        $earliest = $this->changes->earliestChange();
        if (null === $earliest) {
            return null;
        }

        return new DateTimeImmutable($earliest->format('Y-m-d H:i:s'), new DateTimeZone('UTC'))
            ->setTimezone($zone)
            ->setTime(0, 0);
    }

    /**
     * @param array<string, list<array{status: ChargePointStatus, at: DateTimeImmutable}>> $history
     * @param array<string, string> $stations register station by EVSE id
     *
     * @return bool whether the day has data
     */
    private function aggregateDay(DateTimeImmutable $day, array $history, array $stations, DateTimeZone $zone): bool
    {
        $utc = new DateTimeZone('UTC');
        $sums = [];
        foreach ($history as $evseId => $changes) {
            $station = $stations[$evseId] ?? null;
            if (null === $station) {
                continue;
            }
            $instants = array_map(static fn(array $change): array => [
                'status' => $change['status'],
                'at' => new DateTimeImmutable($change['at']->format('Y-m-d H:i:s'), $utc),
            ], $changes);
            foreach (UsageIntervals::perHour($instants, $day, $day->modify('+1 day'), $zone) as $hour => $seconds) {
                // Station in the value: a numeric external id would become an int as array key
                $key = $station . '|' . $hour;
                $sums[$key] ??= ['station' => $station, 'hour' => $hour, 'available' => 0, 'occupied' => 0, 'out' => 0];
                $sums[$key]['available'] += $seconds['available'];
                $sums[$key]['occupied'] += $seconds['occupied'];
                $sums[$key]['out'] += $seconds['outOfService'];
            }
        }

        if ([] === $sums) {
            return false;
        }
        $date = new DateTimeImmutable($day->format('Y-m-d'));
        $this->usage->deleteDay($date);
        foreach ($sums as $sum) {
            $this->entityManager->persist(
                new ChargingUsageHour(
                    $sum['station'],
                    $date,
                    $sum['hour'],
                    $sum['available'],
                    $sum['occupied'],
                    $sum['out'],
                ),
            );
        }
        $this->entityManager->flush();

        return true;
    }
}
