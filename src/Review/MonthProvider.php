<?php

declare(strict_types=1);

namespace App\Review;

use App\Api\Co2Factor;
use App\Api\LocalTime;
use App\Entity\DailyGeneration;
use App\Repository\DailyGenerationRepository;
use DateTimeImmutable;

/**
 * Monthly report: what the daily figures (daily_generation) add up to in one month, next to the buildout, the market
 * value and the avoided CO2 of that month.
 *
 * Unlike the year review this rests on the days the dashboard itself has estimated, with the satellite correction. So
 * it starts with the first stored day, and the running month is listed with the days it has so far (without today,
 * which is not over). The same month of the year before comes from the reference year of the year review: another way
 * of calculating (weather archive, no satellite correction), given as a rough comparison only.
 *
 * @phpstan-type MonthRow array{month: string, days: int, daysInMonth: int, complete: bool, energyKwh: float}
 */
final readonly class MonthProvider
{
    public function __construct(
        private DailyGenerationRepository $days,
        private MonthBuildout $buildout,
        private MonthMarket $market,
        private ReviewProvider $reviews,
        private Co2Factor $co2,
        private LocalTime $time,
    ) {}

    /**
     * Every month with at least one finished day, newest first.
     *
     * @return list<MonthRow>
     */
    public function months(): array
    {
        return array_reverse(array_map(self::row(...), array_values($this->byMonth())));
    }

    /**
     * @param string $month Y-m
     *
     * @return array<string, mixed>|null null without a finished day in that month
     */
    public function month(string $month): ?array
    {
        $byMonth = $this->byMonth();
        $group = $byMonth[$month] ?? null;
        if (null === $group) {
            return null;
        }
        $row = self::row($group);
        $keys = array_keys($byMonth);
        $position = (int) array_search($month, $keys, true);
        $best = null;
        $peak = null;
        foreach ($group['rows'] as $day) {
            if (null === $best || $day->energyKwh > $best->energyKwh) {
                $best = $day;
            }
            if (null !== $day->peakAt && (null === $peak || $day->peakKw > $peak->peakKw)) {
                $peak = $day;
            }
        }
        $lastYear = sprintf('%d-%s', (int) substr($month, 0, 4) - 1, substr($month, 5, 2));
        $reference = $this->reviews->monthKwh($lastYear);
        $co2Meta = $this->co2->meta();
        $tonnes = $this->co2->tonnes($row['energyKwh']);

        return [
            ...$row,
            'previous' => $keys[$position - 1] ?? null,
            'next' => $keys[$position + 1] ?? null,
            'bestDay' => null === $best
                ? null
                : ['day' => $best->day->format('Y-m-d'), 'energyKwh' => round($best->energyKwh, 1)],
            'peak' =>
                null === $peak || null === $peak->peakAt
                    ? null
                    : ['kw' => round($peak->peakKw, 1), 'at' => $this->time->format($peak->peakAt)],
            'lastYear' => null === $reference
                ? null
                : ['month' => $lastYear, 'energyKwh' => round($reference, 1), 'source' => ReviewProvider::SOURCE],
            'buildout' => $this->buildout->month($month),
            'market' => $this->market->month($month, $this->time->today()->modify('-1 day')),
            'co2' =>
                null === $co2Meta || null === $tonnes
                    ? null
                    : ['tonnes' => round($tonnes, 1), 'factorYear' => $co2Meta['year']],
        ];
    }

    /**
     * Finished days grouped by month, oldest month first.
     *
     * @return array<string, array{month: string, rows: list<DailyGeneration>}>
     */
    private function byMonth(): array
    {
        $months = [];
        foreach ($this->days->findUntil($this->time->today()->modify('-1 day')) as $day) {
            $key = $day->day->format('Y-m');
            $months[$key] ??= ['month' => $key, 'rows' => []];
            $months[$key]['rows'][] = $day;
        }

        return $months;
    }

    /**
     * @param array{month: string, rows: list<DailyGeneration>} $group
     *
     * @return MonthRow
     */
    private static function row(array $group): array
    {
        $daysInMonth = (int) new DateTimeImmutable($group['month'] . '-01')->format('t');
        $energy = 0.0;
        foreach ($group['rows'] as $day) {
            $energy += $day->energyKwh;
        }

        return [
            'month' => $group['month'],
            'days' => count($group['rows']),
            'daysInMonth' => $daysInMonth,
            // Every day of the month is stored: only then sums and comparisons speak for the whole month
            'complete' => count($group['rows']) === $daysInMonth,
            'energyKwh' => round($energy, 1),
        ];
    }
}
