<?php

declare(strict_types=1);

namespace App\Api;

use App\Charging\Usage\UsageProfile;
use App\Charging\Usage\UsageSeconds;
use App\Repository\ChargingStationRepository;
use App\Repository\ChargingUsageHourRepository;
use DateTimeImmutable;
use stdClass;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Utilisation and availability of the charging stations, averaged over the last app.charging.usage_window_days.
 * Nothing is published below app.charging.usage_min_days days of data: single days would show single charging
 * sessions. Stations known only from the live data never appear, the rows exist only per register station.
 */
final readonly class ChargingUsageProvider
{
    public function __construct(
        private ChargingUsageHourRepository $usage,
        private ChargingStationRepository $stations,
        private LocalTime $time,
        #[Autowire('%app.charging.usage_window_days%')]
        private int $windowDays,
        #[Autowire('%app.charging.usage_min_days%')]
        private int $minDays,
    ) {}

    /**
     * @return array{ready: bool, readyFrom: ?string, from: ?string, to: ?string, days: int, minDays: int, groups: array<string, array{occupancy: ?float, availability: ?float, hours: list<?float>}>|stdClass, stations: array<array-key, array{occupancy: ?float, availability: ?float, busiestHour: ?int}>|stdClass}
     */
    public function usage(): array
    {
        $to = new DateTimeImmutable($this->time->today()->modify('-1 day')->format('Y-m-d'));
        $from = $to->modify(sprintf('-%d days', $this->windowDays - 1));
        $first = null;
        $last = null;
        $types = [];
        foreach ($this->stations->findAll() as $station) {
            $types[$station->externalId] = $station->type->value;
        }

        $all = new UsageProfile();
        $groups = [];
        $stations = [];
        foreach ($this->usage->findBetween($from, $to) as $row) {
            $type = $types[$row->stationExternalId] ?? null;
            if (null === $type) {
                continue;
            }
            $day = $row->day->format('Y-m-d');
            $seconds = new UsageSeconds($row->availableSeconds, $row->occupiedSeconds, $row->outOfServiceSeconds);
            $all->add($day, $row->hour, $seconds);
            $groups[$type] ??= new UsageProfile();
            $groups[$type]->add($day, $row->hour, $seconds);
            // Numeric external ids become int keys; json_encode writes them as object keys all the same
            $stations[$row->stationExternalId] ??= new UsageProfile();
            $stations[$row->stationExternalId]->add($day, $row->hour, $seconds);
            $first = min($first ?? $day, $day);
            $last = max($last ?? $day, $day);
        }

        $count = $all->dayCount();
        if (null === $first || null === $last || $count < $this->minDays) {
            return [
                'ready' => false,
                'readyFrom' => null === $first
                    ? null
                    : new DateTimeImmutable($first)
                        ->modify(sprintf('+%d days', $this->minDays))
                        ->format('Y-m-d'),
                'from' => null,
                'to' => null,
                'days' => $count,
                'minDays' => $this->minDays,
                'groups' => new stdClass(),
                'stations' => new stdClass(),
            ];
        }

        $groupFigures = [];
        foreach (['fast', 'normal'] as $type) {
            $profile = $groups[$type] ?? null;
            // One station with a few days would otherwise show up as the figures of its group
            if (null === $profile || $profile->dayCount() < $this->minDays) {
                continue;
            }
            $groupFigures[$type] = [
                'occupancy' => $profile->total()->occupancy(),
                'availability' => $profile->total()->availability(),
                'hours' => $profile->occupancyByHour(),
            ];
        }
        $stationFigures = [];
        foreach ($stations as $id => $profile) {
            if ($profile->dayCount() < $this->minDays) {
                continue;
            }
            $stationFigures[$id] = [
                'occupancy' => $profile->total()->occupancy(),
                'availability' => $profile->total()->availability(),
                'busiestHour' => $profile->busiestHour(),
            ];
        }

        return [
            'ready' => true,
            'readyFrom' => null,
            'from' => $first,
            'to' => $last,
            'days' => $count,
            'minDays' => $this->minDays,
            'groups' => $groupFigures,
            'stations' => [] === $stationFigures ? new stdClass() : $stationFigures,
        ];
    }
}
