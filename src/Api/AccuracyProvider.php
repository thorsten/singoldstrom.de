<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\DailyGeneration;
use App\Repository\DailyGenerationRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Response of GET /api/accuracy: how far the weather model was off, measured against the satellite correction.
 *
 * Per day the energy the model alone would have given next to the corrected energy. "Model" is the last value the
 * dashboard showed before the correction replaced it, i.e. the forecast of the same day, not a day-ahead forecast.
 * The satellite value is the yardstick here, not a measurement of the units: both sides share the same register data
 * and the same performance ratio, so the comparison only judges the irradiance.
 *
 * Days younger than settleDays are left out (their correction is still running), and so are days whose model values
 * were not kept (before the column existed).
 */
final readonly class AccuracyProvider
{
    public function __construct(
        private DailyGenerationRepository $days,
        private LocalTime $time,
        #[Autowire('%app.accuracy.window_days%')]
        private int $windowDays,
        #[Autowire('%app.accuracy.settle_days%')]
        private int $settleDays,
    ) {}

    /**
     * @return array{windowDays: int, days: list<array{date: string, modelKwh: float, satelliteKwh: float, deviation: ?float}>, summary: array{from: string, to: string, days: int, modelKwh: float, satelliteKwh: float, bias: float, meanAbsoluteDeviation: float, overestimatedDays: int}|null}
     */
    public function accuracy(): array
    {
        $to = $this->time->today()->modify(sprintf('-%d days', $this->settleDays));
        $from = $to->modify(sprintf('-%d days', $this->windowDays - 1));
        $days = $this->days->findComparableBetween($from, $to);

        return [
            'windowDays' => $this->windowDays,
            'days' => array_map(self::day(...), $days),
            'summary' => self::summary($days),
        ];
    }

    /**
     * @return array{date: string, modelKwh: float, satelliteKwh: float, deviation: ?float}
     */
    private static function day(DailyGeneration $day): array
    {
        $model = (float) $day->modelEnergyKwh;

        return [
            'date' => $day->day->format('Y-m-d'),
            'modelKwh' => round($model, 1),
            'satelliteKwh' => round($day->energyKwh, 1),
            // Model above satellite = positive = overestimated
            'deviation' => $day->energyKwh > 0.0 ? round(($model / $day->energyKwh) - 1, 4) : null,
        ];
    }

    /**
     * Weighted by energy, so a dull day with a few kWh cannot dominate: bias = Σ(model − satellite) ÷ Σ satellite,
     * mean absolute deviation = Σ|model − satellite| ÷ Σ satellite.
     *
     * @param list<DailyGeneration> $days
     *
     * @return array{from: string, to: string, days: int, modelKwh: float, satelliteKwh: float, bias: float, meanAbsoluteDeviation: float, overestimatedDays: int}|null
     */
    private static function summary(array $days): ?array
    {
        $model = 0.0;
        $satellite = 0.0;
        $absolute = 0.0;
        $over = 0;
        foreach ($days as $day) {
            $modelKwh = (float) $day->modelEnergyKwh;
            $model += $modelKwh;
            $satellite += $day->energyKwh;
            $absolute += abs($modelKwh - $day->energyKwh);
            $over += $modelKwh > $day->energyKwh ? 1 : 0;
        }
        if ([] === $days || $satellite <= 0.0) {
            return null;
        }

        return [
            'from' => $days[0]->day->format('Y-m-d'),
            'to' => $days[count($days) - 1]->day->format('Y-m-d'),
            'days' => count($days),
            'modelKwh' => round($model, 1),
            'satelliteKwh' => round($satellite, 1),
            'bias' => round(($model - $satellite) / $satellite, 4),
            'meanAbsoluteDeviation' => round($absolute / $satellite, 4),
            'overestimatedDays' => $over,
        ];
    }
}
