<?php

declare(strict_types=1);

namespace App\HeatPump;

use App\Api\LocalTime;
use App\Repository\WeatherHourRepository;
use DateTimeImmutable;

/**
 * Heat pump weather for today and tomorrow plus degree days of the month so far, compared with last year.
 * A local day counts only with at least MIN_HOURS hourly values (DST days have 23 or 25).
 *
 * @phpstan-type Day array{date: string, meanC: float, minC: float, maxC: float, copFloor: ?float, copRadiator: ?float, degreeDays: float}
 * @phpstan-type MonthToDate array{from: string, to: string, degreeDays: float, previousYear: ?float, changePercent: ?float}
 */
final readonly class HeatPumpProvider
{
    private const int MIN_HOURS = 20;

    public function __construct(
        private WeatherHourRepository $rows,
        private HeatPumpModel $model,
        private LocalTime $time,
    ) {}

    /**
     * @return array{today: Day|null, tomorrow: Day|null, monthToDate: MonthToDate|null, assumptions: array{carnotEfficiency: float, flowTempFloor: float, flowTempRadiator: float, maxCop: float, indoorTemp: float, heatingLimit: float}}
     */
    public function heatPump(): array
    {
        $today = $this->time->today();
        $monthStart = $today->modify('first day of this month');
        $days = $this->byLocalDay($monthStart, $today->modify('+2 days'));
        $lastYear = $this->byLocalDay($monthStart->modify('-1 year'), $today->modify('-1 year'));

        return [
            'today' => $this->day($today, $days),
            'tomorrow' => $this->day($today->modify('+1 day'), $days),
            'monthToDate' => $this->monthToDate($monthStart, $today, $days, $lastYear),
            'assumptions' => $this->model->assumptions(),
        ];
    }

    /**
     * @param array<string, list<float>> $days
     *
     * @return Day|null
     */
    private function day(DateTimeImmutable $localDay, array $days): ?array
    {
        $temperatures = self::complete($days[$localDay->format('Y-m-d')] ?? []);
        if (null === $temperatures) {
            return null;
        }
        $mean = array_sum($temperatures) / count($temperatures);
        $floor = $this->model->dailyCop($temperatures, $this->model->floorFlow());
        $radiator = $this->model->dailyCop($temperatures, $this->model->radiatorFlow());

        return [
            'date' => $localDay->format('Y-m-d'),
            'meanC' => round($mean, 1),
            'minC' => round(min($temperatures), 1),
            'maxC' => round(max($temperatures), 1),
            'copFloor' => null === $floor ? null : round($floor, 1),
            'copRadiator' => null === $radiator ? null : round($radiator, 1),
            'degreeDays' => round($this->model->degreeDays($mean), 1),
        ];
    }

    /**
     * From the 1st until yesterday. The comparison with last year uses only the days complete in both years.
     *
     * @param array<string, list<float>> $days
     * @param array<string, list<float>> $lastYear
     *
     * @return MonthToDate|null
     */
    private function monthToDate(
        DateTimeImmutable $monthStart,
        DateTimeImmutable $today,
        array $days,
        array $lastYear,
    ): ?array {
        $current = 0.0;
        $currentCommon = 0.0;
        $previous = 0.0;
        $common = 0;
        $last = null;
        for ($day = $monthStart; $day < $today; $day = $day->modify('+1 day')) {
            $temperatures = self::complete($days[$day->format('Y-m-d')] ?? []);
            if (null === $temperatures) {
                continue;
            }
            $degreeDays = $this->model->degreeDays(array_sum($temperatures) / count($temperatures));
            $current += $degreeDays;
            $last = $day;
            $before = self::complete($lastYear[$day->modify('-1 year')->format('Y-m-d')] ?? []);
            if (null === $before) {
                continue;
            }
            $currentCommon += $degreeDays;
            $previous += $this->model->degreeDays(array_sum($before) / count($before));
            ++$common;
        }
        if (null === $last) {
            return null;
        }
        $previous = round($previous, 1);

        return [
            'from' => $monthStart->format('Y-m-d'),
            'to' => $last->format('Y-m-d'),
            'degreeDays' => round($current, 1),
            'previousYear' => $common > 0 ? $previous : null,
            'changePercent' =>
                $common > 0 && $previous > 0.0
                    ? round(((round($currentCommon, 1) - $previous) / $previous) * 100, 1)
                    : null,
        ];
    }

    /**
     * @param list<float> $temperatures
     *
     * @return non-empty-list<float>|null
     */
    private static function complete(array $temperatures): ?array
    {
        return count($temperatures) >= self::MIN_HOURS && [] !== $temperatures ? $temperatures : null;
    }

    /**
     * @return array<string, list<float>> local Y-m-d => hourly temperatures, for local days [from, to)
     */
    private function byLocalDay(DateTimeImmutable $fromLocalDay, DateTimeImmutable $toLocalDay): array
    {
        [$start] = $this->time->dayRange($fromLocalDay);
        [$end] = $this->time->dayRange($toLocalDay);
        $days = [];
        foreach ($this->rows->temperatures($start, $end) as $timestamp => $celsius) {
            $days[new DateTimeImmutable('@' . $timestamp)
                ->setTimezone($this->time->zone)
                ->format('Y-m-d')][] = $celsius;
        }

        return $days;
    }
}
