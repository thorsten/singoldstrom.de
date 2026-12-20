<?php

declare(strict_types=1);

namespace App\Grid;

use App\Api\LocalTime;
use App\Market\MarketProvider;
use App\Repository\GridSignalRepository;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Day-ahead prices of the last days and, once published, of tomorrow as 96 local quarter-hour slots per day, for the
 * price heatmap on /netz.
 */
final readonly class PriceHistoryProvider
{
    public const int SLOTS_PER_DAY = 96;
    public const string KIND_TOMORROW = 'tomorrow';
    public const string KIND_TODAY = 'today';
    public const string KIND_PAST = 'past';

    public function __construct(
        private GridSignalRepository $signals,
        private LocalTime $time,
        #[Autowire('%app.grid.price_history_days%')]
        private int $days,
        /** @var list<int|float> lower bounds of the colour steps in ct/kWh, ascending */
        #[Autowire('%app.grid.price_steps%')]
        private array $steps,
    ) {}

    /**
     * The last days up to today, newest first. Tomorrow comes on top as soon as it has a day-ahead price; it does not
     * count for min, max, summary and typical day, which describe the days up to today.
     *
     * @return array{unit: string, from: string, to: string, min: ?float, max: ?float, steps: list<float>, summary: array{average: ?float, cheapestHour: ?array{date: string, hour: int, price: float}, dearestHour: ?array{date: string, hour: int, price: float}, negativeHours: float}, typicalDay: array{slots: list<?float>, today: list<?float>}, days: list<array{date: string, kind: string, weekday: int, average: ?float, min: ?float, max: ?float, slots: list<?float>, hours: list<?float>}>, attribution: string}
     */
    public function history(): array
    {
        $today = $this->time->today();
        $tomorrow = $today->modify('+1 day');
        $first = $today->modify(sprintf('-%d days', $this->days - 1));
        [$from] = $this->time->dayRange($first);
        [, $to] = $this->time->dayRange($tomorrow);

        $byDate = [];
        foreach ($this->signals->findPricedBetween($from, $to) as $signal) {
            $price = $signal->priceEurMwh;
            if (null === $price) {
                continue;
            }
            $byDate[$signal->timestamp->setTimezone($this->time->zone)->format('Y-m-d')][] = [
                $signal->timestamp,
                $price,
            ];
        }

        $todayDate = $today->format('Y-m-d');
        $days = [];
        $window = [];
        for ($day = $tomorrow; $day >= $first; $day = $day->modify('-1 day')) {
            $date = $day->format('Y-m-d');
            $slots = self::slots($byDate[$date] ?? [], $this->time->zone);
            $range = PriceStatistics::range($slots);
            $isTomorrow = $day > $today;
            if ($isTomorrow && null === $range['min']) {
                continue;
            }
            if (!$isTomorrow) {
                $window[$date] = $slots;
            }
            $days[] = [
                'date' => $date,
                'kind' => match (true) {
                    $isTomorrow => self::KIND_TOMORROW,
                    $date === $todayDate => self::KIND_TODAY,
                    default => self::KIND_PAST,
                },
                'weekday' => (int) $day->format('N'),
                'average' => PriceStatistics::mean($slots),
                'min' => $range['min'],
                'max' => $range['max'],
                'slots' => $slots,
                'hours' => PriceStatistics::hours($slots),
            ];
        }
        $all = PriceStatistics::range(array_merge(...array_values($window)));

        return [
            'unit' => 'ct/kWh',
            'from' => $first->format('Y-m-d'),
            'to' => $today->format('Y-m-d'),
            'min' => $all['min'],
            'max' => $all['max'],
            'steps' => array_map(floatval(...), $this->steps),
            'summary' => PriceStatistics::summary($window),
            'typicalDay' => [
                'slots' => PriceStatistics::typicalDay($window),
                'today' => $window[$todayDate],
            ],
            'days' => $days,
            'attribution' => MarketProvider::ATTRIBUTION,
        ];
    }

    /**
     * Prices of one local day as 96 quarter-hour slots in ct/kWh. The hour missing in March stays null, the hour
     * that happens twice in October gets the mean of both.
     *
     * @param list<array{DateTimeImmutable, float}> $prices time and €/MWh
     *
     * @return list<?float>
     */
    public static function slots(array $prices, DateTimeZone $zone): array
    {
        $buckets = array_fill(0, self::SLOTS_PER_DAY, []);
        foreach ($prices as [$time, $price]) {
            $local = $time->setTimezone($zone);
            $buckets[((int) $local->format('G') * 4) + intdiv((int) $local->format('i'), 15)][] = $price;
        }

        return array_map(static fn(array $values): ?float => [] === $values
            ? null
            : self::centsPerKwh(array_sum($values) / count($values)), $buckets);
    }

    /**
     * Energy-Charts delivers €/MWh: 1 €/MWh = 100 ct / 1000 kWh = 0.1 ct/kWh.
     */
    public static function centsPerKwh(float $eurPerMwh): float
    {
        return round($eurPerMwh / 10, 1);
    }
}
