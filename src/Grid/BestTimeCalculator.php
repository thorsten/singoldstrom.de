<?php

declare(strict_types=1);

namespace App\Grid;

use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Scores local hours for „Beste Zeit für Strom“ and picks the best window. Pure logic, no I/O.
 * Score = weighted renewable share (absolute), price (relative within the day) and local PV (relative to the
 * two-day peak); hours without price or renewable share have no score.
 */
final readonly class BestTimeCalculator
{
    public function __construct(
        #[Autowire('%app.best_times.weight_renewable%')]
        private float $weightRenewable,
        #[Autowire('%app.best_times.weight_price%')]
        private float $weightPrice,
        #[Autowire('%app.best_times.weight_pv%')]
        private float $weightPv,
        #[Autowire('%app.best_times.window_hours%')]
        private int $windowHours,
    ) {}

    /**
     * Starts of the local hours of a day: 24, or 23/25 on daylight-saving days.
     *
     * @return list<DateTimeImmutable>
     */
    public static function hourStarts(DateTimeImmutable $localDay): array
    {
        $start = $localDay->setTime(0, 0);
        $end = $start->modify('+1 day')->getTimestamp();
        $hours = [];
        for ($timestamp = $start->getTimestamp(); $timestamp < $end; $timestamp += 3600) {
            $hours[] = $start->setTimestamp($timestamp);
        }

        return $hours;
    }

    /**
     * Mean of the values in [hourStart, hourStart + 1 h), null if there is none.
     *
     * @param array<int, float|null> $values unix timestamp => value
     */
    public static function average(array $values, DateTimeImmutable $hourStart): ?float
    {
        $from = $hourStart->getTimestamp();
        $sum = 0.0;
        $count = 0;
        foreach ($values as $timestamp => $value) {
            if (null !== $value && $timestamp >= $from && $timestamp < ($from + 3600)) {
                $sum += $value;
                $count++;
            }
        }

        return 0 === $count ? null : $sum / $count;
    }

    /**
     * @param list<array{start: DateTimeImmutable, price: ?float, renewable: ?float, pvKw: float}> $hours one local day
     * @param ?DateTimeImmutable $notBefore windows must not start before this time (today: now)
     *
     * @return array{
     *     hours: list<array{start: DateTimeImmutable, price: ?float, renewable: ?float, pvKw: float, score: ?float}>,
     *     window: ?array{from: DateTimeImmutable, to: DateTimeImmutable},
     * }
     */
    public function day(array $hours, float $pvPeak, ?DateTimeImmutable $notBefore = null): array
    {
        $prices = array_values(array_filter(
            array_map(static fn(array $hour): ?float => $hour['price'], $hours),
            static fn(?float $price): bool => null !== $price,
        ));
        $min = [] === $prices ? 0.0 : min($prices);
        $max = [] === $prices ? 0.0 : max($prices);

        $scored = [];
        foreach ($hours as $hour) {
            $scored[] = [...$hour, 'score' => $this->score($hour, $min, $max, $pvPeak)];
        }

        return ['hours' => $scored, 'window' => $this->window($scored, $notBefore)];
    }

    /**
     * @param array{start: DateTimeImmutable, price: ?float, renewable: ?float, pvKw: float} $hour
     */
    private function score(array $hour, float $min, float $max, float $pvPeak): ?float
    {
        if (null === $hour['price'] || null === $hour['renewable']) {
            return null;
        }
        $price = $max > $min ? ($max - $hour['price']) / ($max - $min) : 0.5;
        $renewable = max(0.0, min(1.0, $hour['renewable'] / 100));
        $pv = $pvPeak > 0 ? max(0.0, min(1.0, $hour['pvKw'] / $pvPeak)) : 0.0;

        return ($this->weightRenewable * $renewable) + ($this->weightPrice * $price) + ($this->weightPv * $pv);
    }

    /**
     * Best consecutive run of windowHours scored hours; the earlier one wins on ties.
     *
     * @param list<array{start: DateTimeImmutable, price: ?float, renewable: ?float, pvKw: float, score: ?float}> $hours
     *
     * @return ?array{from: DateTimeImmutable, to: DateTimeImmutable}
     */
    private function window(array $hours, ?DateTimeImmutable $notBefore): ?array
    {
        $best = null;
        $bestMean = -INF;
        $last = count($hours) - $this->windowHours;
        for ($index = 0; $index <= $last; $index++) {
            $slice = array_slice($hours, $index, $this->windowHours);
            if (null !== $notBefore && $slice[0]['start'] < $notBefore) {
                continue;
            }
            $scores = array_map(static fn(array $hour): ?float => $hour['score'], $slice);
            if (in_array(null, $scores, true)) {
                continue;
            }
            $mean = array_sum($scores) / $this->windowHours;
            if ($mean > ($bestMean + 1e-9)) {
                $bestMean = $mean;
                $best = $index;
            }
        }

        if (null === $best) {
            return null;
        }

        return [
            'from' => $hours[$best]['start'],
            // One real hour, not wall-clock: modify('+1 hour') skips an hour on the autumn change
            'to' => $hours[$best]['start']->setTimestamp(
                $hours[$best + $this->windowHours - 1]['start']->getTimestamp() + 3600,
            ),
        ];
    }
}
