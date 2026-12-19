<?php

declare(strict_types=1);

namespace App\Grid;

use App\Api\LocalTime;
use App\Enum\TrafficLight;
use App\Repository\GenerationEstimateRepository;
use App\Repository\GridSignalRepository;
use DateTimeImmutable;

/**
 * Response of GET /api/best-times: today and tomorrow in local hours with score and recommended window.
 * Tomorrow stays "pending" until its day-ahead prices are published.
 */
final readonly class BestTimesProvider
{
    public const string ATTRIBUTION =
        'Börsenstrompreise: Bundesnetzagentur | SMARD.de (CC BY 4.0) via Energy-Charts. '
            . 'Erneuerbaren-Anteil: Energy-Charts / Fraunhofer ISE (CC BY 4.0)';

    public function __construct(
        private GridSignalRepository $signals,
        private GenerationEstimateRepository $estimates,
        private BestTimeCalculator $calculator,
        private LocalTime $time,
    ) {}

    /**
     * @return array{days: list<array<string, mixed>>, updatedAt: ?string, attribution: string}
     */
    public function bestTimes(): array
    {
        $today = $this->time->today();
        $tomorrow = $today->modify('+1 day');
        [$from, $todayEnd] = $this->time->dayRange($today);
        [, $to] = $this->time->dayRange($tomorrow);

        $prices = [];
        $shares = [];
        $lights = [];
        foreach ($this->signals->findBetween($from, $to) as $signal) {
            $prices[$signal->timestamp->getTimestamp()] = $signal->priceEurMwh;
            $shares[$signal->timestamp->getTimestamp()] = $signal->renewableShare;
            $light = null === $signal->trafficLight ? null : TrafficLight::fromSignal($signal->trafficLight);
            // Energy-Charts has the traffic light only for the current day
            if (null !== $light && $signal->timestamp < $todayEnd) {
                $lights[$signal->timestamp->getTimestamp()] = $light;
            }
        }
        $pv = [];
        foreach ($this->estimates->findBetween($from, $to) as $estimate) {
            $pv[$estimate->timestamp->getTimestamp()] = $estimate->estimatedKw;
        }

        $todayHours = self::hours($today, $prices, $shares, $pv);
        $tomorrowHours = self::hours($tomorrow, $prices, $shares, $pv);
        $pvPeak = max([
            0.0,
            ...array_map(static fn(array $hour): float => $hour['pvKw'], [...$todayHours, ...$tomorrowHours]),
        ]);
        $latest = $this->signals->findLatestFetchedAt();

        return [
            'days' => [
                $this->day($today, $todayHours, $lights, $pvPeak, $this->time->now(), false),
                $this->day($tomorrow, $tomorrowHours, [], $pvPeak, null, true),
            ],
            'updatedAt' => null === $latest ? null : $this->time->format($latest),
            'attribution' => self::ATTRIBUTION,
        ];
    }

    /**
     * @param array<int, float|null> $prices
     * @param array<int, float|null> $shares
     * @param array<int, float|null> $pv
     *
     * @return list<array{start: DateTimeImmutable, price: ?float, renewable: ?float, pvKw: float}>
     */
    private static function hours(DateTimeImmutable $day, array $prices, array $shares, array $pv): array
    {
        return array_map(static fn(DateTimeImmutable $start): array => [
            'start' => $start,
            'price' => BestTimeCalculator::average($prices, $start),
            'renewable' => BestTimeCalculator::average($shares, $start),
            'pvKw' => BestTimeCalculator::average($pv, $start) ?? 0.0,
        ], BestTimeCalculator::hourStarts($day));
    }

    /**
     * @param list<array{start: DateTimeImmutable, price: ?float, renewable: ?float, pvKw: float}> $hours
     * @param array<int, TrafficLight> $lights unix timestamp => light, today only
     *
     * @return array<string, mixed>
     */
    private function day(
        DateTimeImmutable $day,
        array $hours,
        array $lights,
        float $pvPeak,
        ?DateTimeImmutable $notBefore,
        bool $mayBePending,
    ): array {
        $hasPrice = [] !== array_filter($hours, static fn(array $hour): bool => null !== $hour['price']);
        if ($mayBePending && !$hasPrice) {
            return [
                'date' => $day->format('Y-m-d'),
                'pending' => true,
                'withoutGridForecast' => false,
                'window' => null,
                'trafficLight' => [],
                'hours' => [],
            ];
        }

        $result = $this->calculator->day($hours, $pvPeak, $notBefore);
        $window = $result['window'];

        return [
            'date' => $day->format('Y-m-d'),
            'pending' => false,
            // Energy-Charts forecasts the renewable share only for the current day: tomorrow is scored without it
            'withoutGridForecast' => $result['withoutGridForecast'],
            'window' => null === $window
                ? null
                : [
                    'from' => $window['from']->setTimezone($this->time->zone)->format('H:i'),
                    'to' => $this->endLabel($window['to'], $day),
                    // Instants for matching hours: the labels repeat 02:00 on the autumn change
                    'start' => $this->time->format($window['from']),
                    'end' => $this->time->format($window['to']),
                ],
            'trafficLight' => array_map(fn(int $timestamp): array => [
                'start' => $this->time->format(new DateTimeImmutable('@' . $timestamp)),
                'light' => $lights[$timestamp]->value,
            ], array_keys($lights)),
            'hours' => array_map(fn(array $hour): array => [
                'start' => $this->time->format($hour['start']),
                'score' => null === $hour['score'] ? null : round($hour['score'], 3),
                'renewableShare' => null === $hour['renewable'] ? null : round($hour['renewable'], 1),
                'priceEurMwh' => null === $hour['price'] ? null : round($hour['price'], 2),
                'pvKw' => round($hour['pvKw'], 1),
                'trafficLight' => self::hourLight($lights, $hour['start'])?->value,
            ], $result['hours']),
        ];
    }

    /**
     * Worst light of the quarters in this hour, so that no hour looks better than it is.
     *
     * @param array<int, TrafficLight> $lights
     */
    private static function hourLight(array $lights, DateTimeImmutable $start): ?TrafficLight
    {
        $from = $start->getTimestamp();

        return TrafficLight::worst(array_values(array_filter(
            $lights,
            static fn(int $timestamp): bool => $timestamp >= $from && $timestamp < ($from + 3600),
            ARRAY_FILTER_USE_KEY,
        )));
    }

    /** A window ending at the next midnight reads "24:00", not "00:00" */
    private function endLabel(DateTimeImmutable $end, DateTimeImmutable $day): string
    {
        [, $dayEnd] = $this->time->dayRange($day);

        return $end->getTimestamp() >= $dayEnd->getTimestamp()
            ? '24:00'
            : $end->setTimezone($this->time->zone)->format('H:i');
    }
}
