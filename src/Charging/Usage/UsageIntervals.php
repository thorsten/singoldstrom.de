<?php

declare(strict_types=1);

namespace App\Charging\Usage;

use App\Enum\ChargePointStatus;
use DateTimeImmutable;
use DateTimeZone;

/** Turns the status changes of one charge point into seconds per status and local hour of one day */
final class UsageIntervals
{
    private const int HOUR = 3600;

    /**
     * Each status lasts until the next change, the last one until the end of the day. Time before the first change
     * and time in status "unknown" is left out.
     *
     * @param list<array{status: ChargePointStatus, at: DateTimeImmutable}> $changes ascending; may start before the day
     * @param DateTimeImmutable $dayStart local midnight
     * @param DateTimeImmutable $dayEnd the next local midnight
     *
     * @return array<int, array{available: int, occupied: int, outOfService: int}> by local hour 0–23; hours without a
     *     second are missing. The doubled hour of the clock change in autumn lands twice in hour 2
     */
    public static function perHour(
        array $changes,
        DateTimeImmutable $dayStart,
        DateTimeImmutable $dayEnd,
        DateTimeZone $zone,
    ): array {
        $hours = [];
        $first = $dayStart->getTimestamp();
        $last = $dayEnd->getTimestamp();
        foreach ($changes as $index => $change) {
            $next = $changes[$index + 1] ?? null;
            $from = max($change['at']->getTimestamp(), $first);
            $to = min(null === $next ? $last : $next['at']->getTimestamp(), $last);
            $key = match ($change['status']) {
                ChargePointStatus::Available => 'available',
                ChargePointStatus::Occupied => 'occupied',
                ChargePointStatus::OutOfService => 'outOfService',
                ChargePointStatus::Unknown => null,
            };
            if (null === $key) {
                continue;
            }
            while ($from < $to) {
                // Full hours of the instant, not of the wall clock: right on days with 23 or 25 hours
                $end = min($to, $from - ($from % self::HOUR) + self::HOUR);
                $hour = (int) new DateTimeImmutable('@' . $from)
                    ->setTimezone($zone)
                    ->format('G');
                $hours[$hour] ??= ['available' => 0, 'occupied' => 0, 'outOfService' => 0];
                $hours[$hour][$key] += $end - $from;
                $from = $end;
            }
        }
        ksort($hours);

        return $hours;
    }
}
