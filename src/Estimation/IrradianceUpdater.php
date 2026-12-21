<?php

declare(strict_types=1);

namespace App\Estimation;

use App\Daily\DailyGenerationBuilder;
use App\Entity\GenerationEstimate;
use App\Entity\ImportRun;
use App\Entity\OrientationBucket;
use App\Enum\ImportType;
use App\Grid\GridSignalUpdater;
use App\Import\ImportFinishedEvent;
use App\Market\MarketDayUpdater;
use App\Repository\GenerationEstimateRepository;
use App\Repository\ImportRunRepository;
use App\Repository\OrientationBucketRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;

/**
 * Runs every 15 minutes: irradiance per orientation bucket → estimate → upsert per timestamp.
 * Once per hour the past days are corrected with satellite irradiance (weather models miss fog); corrected rows
 * are never overwritten by the forecast again. Idempotent; only HTTP calls and a few hundred row updates.
 * Afterwards the grid signals for „Beste Zeit für Strom“ are refreshed when due.
 */
final readonly class IrradianceUpdater
{
    public const string SOURCE = 'open-meteo';
    public const string SOURCE_SATELLITE = 'satellite';

    public function __construct(
        private OrientationBucketRepository $buckets,
        private GenerationEstimateRepository $estimates,
        private ImportRunRepository $importRuns,
        private OpenMeteoClient $client,
        private SatelliteIrradianceClient $satellite,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $dispatcher,
        private GridSignalUpdater $grid,
        private MarketDayUpdater $market,
        private DailyGenerationBuilder $daily,
        private ClockInterface $clock,
        #[Autowire('%app.estimation.performance_ratio%')]
        private float $performanceRatio,
        #[Autowire('%app.estimation.retry_seconds%')]
        private int $retrySeconds,
    ) {}

    public function update(): ImportRun
    {
        $run = new ImportRun(ImportType::Irradiance, $this->clock->now());
        $this->importRuns->save($run);

        $count = 0;
        $message = '';
        $error = null;
        try {
            $buckets = $this->buckets();
            [$series, $retried] = $this->fetchForecast($this->planes($buckets));
            $count = $this->store($this->estimate($buckets, $series), self::SOURCE);
            $message = sprintf(
                '%d estimates%s%s',
                $count,
                null === $retried ? '' : ', retried after HTTP ' . $retried,
                $this->correct($buckets),
            );
        } catch (HttpClientException|RuntimeException $exception) {
            $error = $exception->getMessage();
        }

        // Grid signals do not depend on the irradiance: fetched even if Open-Meteo failed, and never fail the run
        $grid = $this->grid->updateIfDue();
        $suffix = '' === $grid ? '' : ', ' . $grid;
        // Market value after the grid signals, so new prices count at once; it never fails the run either
        $suffix .= ', ' . $this->market->update();
        // Daily figures last: they read the estimates just stored; never fail the run either
        $suffix .= ', ' . $this->daily->updateRecent();
        if (null === $error) {
            $run->succeed($count, $this->clock->now(), $message . $suffix);
        } else {
            $run->fail($error . $suffix, $this->clock->now());
        }

        $this->importRuns->save($run);
        $this->dispatcher->dispatch(new ImportFinishedEvent($run));

        return $run;
    }

    /**
     * One retry after a rate limit (429) or an overloaded service (503): the cron starts on the full quarter hour
     * together with many others, so the minute limit of the shared IP or the service itself is often exhausted.
     * The wait reaches into the next minute.
     *
     * @param array<string, PlaneOfArray> $planes
     *
     * @return array{array<string, array<int, float|null>>, ?int} series and the HTTP status that caused a retry
     */
    private function fetchForecast(array $planes): array
    {
        try {
            return [$this->client->fetch($planes), null];
        } catch (RetryableException $exception) {
            if ($this->retrySeconds <= 0) {
                throw $exception;
            }
            $this->clock->sleep($this->retrySeconds);

            return [$this->client->fetch($planes), $exception->getCode()];
        }
    }

    /**
     * @return list<OrientationBucket>
     */
    private function buckets(): array
    {
        $buckets = array_values($this->buckets->findAll());
        if ([] === $buckets) {
            throw new RuntimeException('No orientation buckets. Import the MaStR data first.');
        }

        return $buckets;
    }

    /**
     * @param list<OrientationBucket> $buckets
     *
     * @return array<string, PlaneOfArray>
     */
    private function planes(array $buckets): array
    {
        $planes = [];
        foreach ($buckets as $bucket) {
            $planes[$this->planeKey($bucket)] = new PlaneOfArray($bucket->azimuthDeg, $bucket->tiltDeg);
        }

        return $planes;
    }

    /**
     * @param list<OrientationBucket> $buckets
     * @param array<string, array<int, float|null>> $series plane key => timestamp => GTI
     *
     * @return array<int, array{kw: float, irradiance: float}>
     */
    private function estimate(array $buckets, array $series): array
    {
        $inputs = array_map(fn(OrientationBucket $bucket): array => [
            'kwp' => $bucket->totalKwp,
            'factor' => $bucket->factor,
            'series' => $series[$this->planeKey($bucket)] ?? [],
        ], $buckets);

        return GenerationEstimator::estimate($inputs, $this->performanceRatio);
    }

    /**
     * Satellite correction, only in the first run of each hour (the data arrives with 1–2 hours delay).
     * A failure here must not fail the run: the forecast values are already stored.
     *
     * @param list<OrientationBucket> $buckets
     *
     * @return string suffix for the run message
     */
    private function correct(array $buckets): string
    {
        $now = $this->clock->now();
        if (!$this->satellite->isEnabled() || (int) $now->format('i') >= 15) {
            return '';
        }

        try {
            $series = IrradianceSeries::complete(
                $this->satellite->fetch($this->planes($buckets)),
                $now->getTimestamp(),
            );
            $count = $this->store($this->estimate($buckets, $series), self::SOURCE_SATELLITE);
        } catch (HttpClientException|RuntimeException $exception) {
            return ', satellite correction failed: ' . $exception->getMessage();
        }

        return sprintf(', %d corrected by satellite', $count);
    }

    /**
     * @param array<int, array{kw: float, irradiance: float}> $values
     */
    private function store(array $values, string $source): int
    {
        if ([] === $values) {
            return 0;
        }

        $timestamps = array_keys($values);
        $from = new DateTimeImmutable('@' . min($timestamps));
        $to = new DateTimeImmutable('@' . (max($timestamps) + 1));
        $existing = $this->estimates->findIndexedBetween($from, $to);
        $now = $this->clock->now();

        foreach ($values as $timestamp => $value) {
            $estimate = $existing[$timestamp] ?? null;
            if (null !== $estimate) {
                // Measured beats modelled: the forecast never overwrites a satellite correction
                if (self::SOURCE === $source && self::SOURCE_SATELLITE === $estimate->source) {
                    continue;
                }
                if (self::SOURCE_SATELLITE === $source && self::SOURCE === $estimate->source) {
                    $estimate->keepModel();
                }
                $estimate->update($value['kw'], $value['irradiance'], $source, $now);
                continue;
            }
            $this->entityManager->persist(
                new GenerationEstimate(
                    new DateTimeImmutable('@' . $timestamp),
                    $value['kw'],
                    $value['irradiance'],
                    $source,
                    $now,
                ),
            );
        }
        $this->entityManager->flush();

        return count($values);
    }

    /** Irradiance only depends on the angles, not on the yield factor */
    private function planeKey(OrientationBucket $bucket): string
    {
        return $bucket->azimuthDeg . '/' . $bucket->tiltDeg;
    }
}
