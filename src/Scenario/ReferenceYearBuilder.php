<?php

declare(strict_types=1);

namespace App\Scenario;

use App\Consumption\ConsumptionEstimator;
use App\Entity\OrientationBucket;
use App\Estimation\GenerationEstimator;
use App\Estimation\PlaneOfArray;
use App\Repository\OrientationBucketRepository;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;

/**
 * Builds the reference year for the scenario sliders: hourly fleet yield per kWp from the Open-Meteo archive and the
 * hourly consumption estimate of the same year. Hour i covers [1 Jan 00:00 + i h, + 1 h) in UTC. The yield of an
 * imagined wind turbine is added when the wind request works; without it the year is still usable (the yearly
 * review does not need wind) and `windError` names the reason.
 *
 * @phpstan-import-type Wind from WindYearBuilder
 */
final readonly class ReferenceYearBuilder
{
    private const string SOURCE = 'Open-Meteo Historical Weather API (CC BY 4.0); BDEW-Standardlastprofile 2025';
    private const string SOURCE_WITH_WIND =
        'Open-Meteo Historical Weather API (CC BY 4.0), global_tilted_irradiance und wind_speed_100m; '
            . 'BDEW-Standardlastprofile 2025';

    public function __construct(
        private OrientationBucketRepository $buckets,
        private ArchiveIrradianceClient $client,
        private WindYearBuilder $wind,
        private ConsumptionEstimator $consumption,
        private ClockInterface $clock,
        #[Autowire('%app.estimation.performance_ratio%')]
        private float $performanceRatio,
    ) {}

    /**
     * @return array{year: int, generatedAt: string, source: string, fleetKwpAtBuild: float, pvPerKwp: list<float>, consumptionKw: list<float>, windPerKw?: list<float>, wind?: Wind, windError?: string}
     */
    public function build(int $year): array
    {
        $buckets = array_values($this->buckets->findAll());
        $totalKwp = array_sum(array_map(static fn(OrientationBucket $bucket): float => $bucket->totalKwp, $buckets));
        if ($totalKwp <= 0) {
            throw new RuntimeException('No orientation buckets. Import the MaStR data first.');
        }

        $planes = [];
        foreach ($buckets as $bucket) {
            $planes[self::key($bucket)] = new PlaneOfArray($bucket->azimuthDeg, $bucket->tiltDeg);
        }
        $series = $this->client->fetch($planes, $year);
        $estimate = GenerationEstimator::estimate(array_map(static fn(OrientationBucket $bucket): array => [
            'kwp' => $bucket->totalKwp,
            'factor' => $bucket->factor,
            'series' => $series[self::key($bucket)] ?? [],
        ], $buckets), $this->performanceRatio);

        $start = new DateTimeImmutable(sprintf('%d-01-01T00:00:00Z', $year))->getTimestamp();
        $hours = intdiv(new DateTimeImmutable(sprintf('%d-01-01T00:00:00Z', $year + 1))->getTimestamp() - $start, 3600);
        $pv = [];
        $load = [];
        for ($hour = 0; $hour < $hours; ++$hour) {
            $end = $start + (($hour + 1) * 3600);
            // Hourly radiation is stamped with the end of the hour it averages
            $pv[] = round(($estimate[$end]['kw'] ?? 0.0) / $totalKwp, 5);
            $load[] = round($this->hourlyConsumption($end), 1);
        }

        try {
            $wind = $this->wind->build($year, $start, $hours);
        } catch (HttpClientException|RuntimeException $exception) {
            $wind = ['windError' => $exception->getMessage()];
        }

        return [
            'year' => $year,
            'generatedAt' => $this->clock->now()->format(DATE_ATOM),
            'source' => isset($wind['windPerKw']) ? self::SOURCE_WITH_WIND : self::SOURCE,
            'fleetKwpAtBuild' => round($totalKwp, 1),
            'pvPerKwp' => $pv,
            'consumptionKw' => $load,
            ...$wind,
        ];
    }

    /** Mean of the four quarter hours of the hour ending at $end (each value is stamped with its end) */
    private function hourlyConsumption(int $end): float
    {
        $sum = 0.0;
        for ($quarter = 0; $quarter < 4; ++$quarter) {
            $sum += $this->consumption->kw(new DateTimeImmutable('@' . ($end - ($quarter * 900))));
        }

        return $sum / 4;
    }

    private static function key(OrientationBucket $bucket): string
    {
        return $bucket->azimuthDeg . '/' . $bucket->tiltDeg;
    }
}
