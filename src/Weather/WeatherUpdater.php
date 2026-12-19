<?php

declare(strict_types=1);

namespace App\Weather;

use App\Entity\ImportRun;
use App\Enum\ImportType;
use App\Import\ImportFinishedEvent;
use App\Repository\ImportRunRepository;
use App\Repository\WeatherHourRepository;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

/**
 * Runs inside the 15-minute irradiance cron, at most every interval: hourly temperatures (forecast) and, if hours
 * from 1 January of last year on are missing, one archive request. Archive rows are never overwritten.
 */
final readonly class WeatherUpdater
{
    /** The archive lags behind by about five days */
    private const int ARCHIVE_LAG_DAYS = 6;

    public function __construct(
        private WeatherClient $client,
        private WeatherHourRepository $rows,
        private ImportRunRepository $importRuns,
        private EventDispatcherInterface $dispatcher,
        private ClockInterface $clock,
        #[Autowire('%app.weather.interval_minutes%')]
        private int $intervalMinutes,
    ) {}

    /**
     * @return ImportRun|null null if the last successful run is more recent than the interval
     */
    public function updateIfDue(): ?ImportRun
    {
        $now = $this->clock->now();
        $lastAt = $this->importRuns->findLatestSuccessful(ImportType::Weather)?->finishedAt;
        if (null !== $lastAt && ($now->getTimestamp() - $lastAt->getTimestamp()) < ($this->intervalMinutes * 60)) {
            return null;
        }

        $run = new ImportRun(ImportType::Weather, $now);
        $this->importRuns->save($run);
        try {
            $forecast = $this->rows->upsert($this->client->forecast(), WeatherHourRepository::FORECAST, $now);
            $archive = $this->backfill($now);
            $run->succeed(
                $forecast + $archive,
                $this->clock->now(),
                sprintf('%d forecast hours, %d archive hours', $forecast, $archive),
            );
        } catch (Throwable $exception) {
            // Database errors too: the run must never stay "running"
            $run->fail($exception->getMessage(), $this->clock->now());
        }
        $this->importRuns->save($run);
        $this->dispatcher->dispatch(new ImportFinishedEvent($run));

        return $run;
    }

    private function backfill(DateTimeImmutable $now): int
    {
        $utc = new DateTimeZone('UTC');
        $start = new DateTimeImmutable(sprintf('%d-01-01 00:00', (int) $now->setTimezone($utc)->format('Y') - 1), $utc);
        $earliest = $this->rows->earliestHour();
        // One day of slack: the archive may start with a few empty hours
        if (null !== $earliest && $earliest <= $start->modify('+1 day')) {
            return 0;
        }

        $hours = $this->client->archive($start, $now->modify(sprintf('-%d days', self::ARCHIVE_LAG_DAYS)));
        // Otherwise an empty answer would trigger the whole download again every hour, unnoticed
        if ([] === $hours) {
            throw new RuntimeException('Open-Meteo archive returned no hours');
        }

        return $this->rows->upsert($hours, WeatherHourRepository::ARCHIVE, $now);
    }
}
