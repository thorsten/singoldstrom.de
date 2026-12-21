<?php

declare(strict_types=1);

namespace App\Estimation;

use App\Api\LocalTime;
use App\Entity\OrientationBucket;
use App\Repository\OrientationBucketRepository;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * What the mix of module planes does to the day curve: two fleets of the same size on a cloudless reference day, the
 * real mix (orientation buckets of the estimation) and everything facing south at the fallback tilt.
 *
 * Values come from a simple clear-sky model and are scaled to the peak of the south fleet (= 1), so only the shape
 * counts: the width (time at or above half of the own peak) and the height of the peak.
 */
final readonly class OrientationProfile
{
    private const int QUARTER = 900;

    public function __construct(
        private OrientationBucketRepository $buckets,
        private LocalTime $time,
        #[Autowire('%app.city.latitude%')]
        private float $latitude,
        #[Autowire('%app.city.longitude%')]
        private float $longitude,
        #[Autowire('%app.estimation.fallback_azimuth%')]
        private int $southAzimuth,
        #[Autowire('%app.estimation.fallback_tilt%')]
        private int $southTilt,
        #[Autowire('%app.orientation.reference_day%')]
        private string $referenceDay,
    ) {}

    /**
     * @return array{date: string, southTilt: int, points: list<array{time: string, fleet: float, south: float}>, fleet: array{peak: float, peakTime: ?string, halfPeakHours: float}, south: array{peak: float, peakTime: ?string, halfPeakHours: float}, energyRatio: float}|null
     */
    public function profile(): ?array
    {
        $buckets = array_values($this->buckets->findAll());
        $totalKwp = array_sum(array_map(static fn(OrientationBucket $bucket): float => $bucket->totalKwp, $buckets));
        if ($totalKwp <= 0.0) {
            return null;
        }

        $day = new DateTimeImmutable(
            sprintf('%s-%s 00:00', $this->time->now()->format('Y'), $this->referenceDay),
            $this->time->zone,
        );
        [$from, $to] = $this->time->dayRange($day);
        $points = [];
        for ($timestamp = $from->getTimestamp(); $timestamp < $to->getTimestamp(); $timestamp += self::QUARTER) {
            $fleet = 0.0;
            foreach ($buckets as $bucket) {
                $fleet +=
                    $bucket->totalKwp * $bucket->factor * $this->gti($timestamp, $bucket->azimuthDeg, $bucket->tiltDeg);
            }
            $south = $this->gti($timestamp, $this->southAzimuth, $this->southTilt);
            if ($fleet <= 0.0 && $south <= 0.0) {
                continue;
            }
            $points[] = [
                'time' => new DateTimeImmutable('@' . $timestamp)
                    ->setTimezone($this->time->zone)
                    ->format('H:i'),
                'fleet' => $fleet / $totalKwp,
                'south' => $south,
            ];
        }
        $southPeak = [] === $points ? 0.0 : max(array_column($points, 'south'));
        if ($southPeak <= 0.0) {
            return null;
        }
        $points = array_map(static fn(array $point): array => [
            'time' => $point['time'],
            'fleet' => round($point['fleet'] / $southPeak, 4),
            'south' => round($point['south'] / $southPeak, 4),
        ], $points);

        $fleet = self::shape(array_column($points, 'fleet', 'time'));
        $south = self::shape(array_column($points, 'south', 'time'));
        $southEnergy = array_sum(array_column($points, 'south'));

        return [
            'date' => $day->format('Y-m-d'),
            'southTilt' => $this->southTilt,
            'points' => $points,
            'fleet' => $fleet,
            'south' => $south,
            'energyRatio' => round(array_sum(array_column($points, 'fleet')) / $southEnergy, 4),
        ];
    }

    private function gti(int $timestamp, int $azimuth, int $tilt): float
    {
        return ClearSkyIrradiance::gti($timestamp, $this->latitude, $this->longitude, $azimuth, $tilt);
    }

    /**
     * @param array<string, float> $curve local time => value
     *
     * @return array{peak: float, peakTime: ?string, halfPeakHours: float}
     */
    private static function shape(array $curve): array
    {
        $peak = 0.0;
        $peakTime = null;
        foreach ($curve as $time => $value) {
            if ($value > $peak) {
                $peak = $value;
                $peakTime = $time;
            }
        }
        $quarters = count(array_filter($curve, static fn(float $value): bool => $peak > 0.0 && $value >= ($peak / 2)));

        return ['peak' => $peak, 'peakTime' => $peakTime, 'halfPeakHours' => $quarters / 4];
    }
}
