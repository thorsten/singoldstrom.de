<?php

declare(strict_types=1);

namespace App\Grid;

use App\Api\LocalTime;
use App\Entity\GridForecast;
use App\Repository\GridForecastRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;

/**
 * Runs inside the 15-minute cron and fetches Germany's solar and load forecast from Energy-Charts when the last
 * fetch is older than forecast_refresh_minutes. The two series are fetched on their own: one may fail while the
 * other is stored.
 */
final readonly class ForecastUpdater
{
    private const int RETENTION_DAYS = 2;

    /**
     * @param array<string, array{production_type: string, forecast_type: string}> $series keys "solar" and "load"
     */
    public function __construct(
        private GridForecastRepository $forecasts,
        private EnergyChartsGridClient $client,
        private EntityManagerInterface $entityManager,
        private LocalTime $time,
        #[Autowire('%app.grid.forecast_series%')]
        private array $series,
        #[Autowire('%app.grid.forecast_refresh_minutes%')]
        private int $refreshMinutes,
    ) {}

    /**
     * @return string message for the log, empty if nothing was due; contains "failed" when a series could not be read
     */
    public function updateIfDue(): string
    {
        $latest = $this->forecasts->findLatestFetchedAt();
        $now = $this->time->now();
        if (null !== $latest && ($now->getTimestamp() - $latest->getTimestamp()) < ($this->refreshMinutes * 60)) {
            return '';
        }

        $values = [];
        $failures = [];
        foreach (['solar', 'load'] as $key) {
            try {
                $values[$key] = $this->fetch($key);
            } catch (HttpClientException|RuntimeException $exception) {
                $failures[] = $key . ': ' . $exception->getMessage();
            }
        }
        if ([] === $values || 0 === $this->store($values['solar'] ?? [], $values['load'] ?? [])) {
            return 'forecast failed: ' . ([] === $failures ? 'no values' : implode('; ', $failures));
        }

        return [] === $failures ? 'forecast updated' : 'forecast partly failed: ' . implode('; ', $failures);
    }

    /**
     * @return array<int, float> unix timestamp => MW, steps without forecast left out
     */
    private function fetch(string $key): array
    {
        $series = $this->series[$key] ?? null;
        if (null === $series) {
            throw new RuntimeException('not configured in app.grid.forecast_series');
        }
        $forecast = $this->client->publicPowerForecast($series['production_type'], $series['forecast_type']);
        $values = [];
        foreach ($forecast['times'] as $index => $timestamp) {
            $value = $forecast['values'][$index] ?? null;
            if (null !== $value) {
                $values[$timestamp] = $value;
            }
        }

        return $values;
    }

    /**
     * @param array<int, float> $solar
     * @param array<int, float> $load
     *
     * @return int number of steps written
     */
    private function store(array $solar, array $load): int
    {
        $timestamps = array_keys($solar + $load);
        if ([] === $timestamps) {
            return 0;
        }
        // Stored like every other timestamp: UTC wall time in a zone-less DATETIME column
        $now = $this->time->now()->setTimezone(new DateTimeZone('UTC'));
        $existing = $this->forecasts->findIndexedBetween(
            new DateTimeImmutable('@' . min($timestamps)),
            new DateTimeImmutable('@' . (max($timestamps) + 1)),
        );
        foreach ($timestamps as $timestamp) {
            $row = $existing[$timestamp] ?? null;
            if (null === $row) {
                $row = new GridForecast(new DateTimeImmutable('@' . $timestamp), $now);
                $this->entityManager->persist($row);
            }
            $row->record($solar[$timestamp] ?? null, $load[$timestamp] ?? null, $now);
        }
        $this->entityManager->flush();
        $this->forecasts->deleteBefore($now->modify(sprintf('-%d days', self::RETENTION_DAYS)));

        return count($timestamps);
    }
}
