<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Api\LocalTime;
use App\Entity\ImportRun;
use App\Enum\ImportStatus;
use App\Enum\ImportType;
use App\Repository\GridForecastRepository;
use App\Repository\GridMixRepository;
use App\Repository\GridSignalRepository;
use App\Repository\ImportRunRepository;
use App\Review\ReferenceYearFiles;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Public status per data source for /status. Red uses the same limits as DataHealth (banner "Daten veraltet"),
 * yellow warns earlier. Never exposes ImportRun::$message: it may hold exception texts, paths or URLs.
 */
final readonly class SourceStatus
{
    public function __construct(
        private ImportRunRepository $importRuns,
        private GridSignalRepository $gridSignals,
        private LocalTime $time,
        #[Autowire('%app.monitoring.max_cron_age_minutes%')]
        private int $maxCronAgeMinutes,
        #[Autowire('%app.status.cron_warn_minutes%')]
        private int $cronWarnMinutes,
        #[Autowire('%app.status.import_warn_days%')]
        private int $importWarnDays,
        #[Autowire('%app.status.weather_warn_minutes%')]
        private int $weatherWarnMinutes,
        #[Autowire('%app.status.weather_error_minutes%')]
        private int $weatherErrorMinutes,
        private ReferenceYearFiles $referenceYears,
        #[Autowire('%app.review.build_from_day%')]
        private int $buildFromDay,
        #[Autowire('%app.ev_share.max_age_days%')]
        private int $evShareMaxAgeDays,
        #[Autowire('%app.best_times.stale_hour%')]
        private int $priceStaleHour,
        private GridMixRepository $gridMixes,
        #[Autowire('%app.grid.mix_max_age_hours%')]
        private int $mixMaxAgeHours,
        private GridForecastRepository $gridForecasts,
        #[Autowire('%app.grid.forecast_max_age_hours%')]
        private int $forecastMaxAgeHours,
        #[Autowire('%app.status.charging_live_warn_minutes%')]
        private int $chargingLiveWarnMinutes,
        #[Autowire('%app.status.charging_live_error_minutes%')]
        private int $chargingLiveErrorMinutes,
    ) {}

    /**
     * @return list<array{key: string, label: string, level: string, lastSuccessAt: ?string, lastRunAt: ?string, lastRunOk: ?bool, dataUntil: ?string, note?: ?string}>
     */
    public function sources(): array
    {
        $day = 86_400;

        return [
            $this->import(
                'mastr',
                'Anlagen (Marktstammdatenregister)',
                ImportType::Mastr,
                $this->importWarnDays * $day,
                DataHealth::MAX_IMPORT_AGE_DAYS * $day,
                true,
            ),
            $this->import(
                'charging',
                'Ladesäulen (Ladesäulenregister)',
                ImportType::Charging,
                $this->importWarnDays * $day,
                DataHealth::MAX_IMPORT_AGE_DAYS * $day,
                true,
            ),
            $this->import(
                'chargingLive',
                'Ladesäulen-Status (MobiData BW)',
                ImportType::ChargingLive,
                $this->chargingLiveWarnMinutes * 60,
                $this->chargingLiveErrorMinutes * 60,
                false,
            ),
            $this->import(
                'chargingTariff',
                'Ladetarife (MobiData BW)',
                ImportType::ChargingTariff,
                $this->importWarnDays * $day,
                DataHealth::MAX_IMPORT_AGE_DAYS * $day,
                true,
            ),
            $this->import(
                'irradiance',
                'Einstrahlung (Open-Meteo)',
                ImportType::Irradiance,
                $this->cronWarnMinutes * 60,
                $this->maxCronAgeMinutes * 60,
                false,
            ),
            $this->import(
                'weather',
                'Temperatur (Open-Meteo)',
                ImportType::Weather,
                $this->weatherWarnMinutes * 60,
                $this->weatherErrorMinutes * 60,
                false,
            ),
            $this->prices(),
            $this->powerMix(),
            $this->gridForecast(),
            $this->import(
                'evShare',
                'E-Auto-Anteil (Kraftfahrt-Bundesamt)',
                ImportType::EvShare,
                null,
                $this->evShareMaxAgeDays * $day,
                true,
            ),
            $this->referenceYear(),
        ];
    }

    /**
     * @param bool $failureIsRed imports: a failed last run is an outage; the 15-minute cron: only a warning while the
     *                           last success is recent
     *
     * @return array{key: string, label: string, level: string, lastSuccessAt: ?string, lastRunAt: ?string, lastRunOk: ?bool, dataUntil: ?string}
     */
    private function import(
        string $key,
        string $label,
        ImportType $type,
        ?int $warnAfter,
        int $redAfter,
        bool $failureIsRed,
    ): array {
        $latest = $this->importRuns->findLatest($type);
        $success = $this->importRuns->findLatestSuccessful($type);
        $successAt = self::at($success);
        $lastRunOk = null === $latest ? null : ImportStatus::Failed !== $latest->status;
        $age = null === $successAt ? null : $this->time->now()->getTimestamp() - $successAt->getTimestamp();

        $level = match (true) {
            null === $latest => 'unknown',
            false === $lastRunOk && $failureIsRed, null === $age, $age > $redAfter => 'red',
            false === $lastRunOk, null !== $warnAfter && $age > $warnAfter => 'yellow',
            default => 'green',
        };

        return [
            'key' => $key,
            'label' => $label,
            'level' => $level,
            'lastSuccessAt' => null === $successAt ? null : $this->time->format($successAt),
            'lastRunAt' => null === $latest ? null : $this->time->format(self::at($latest) ?? $latest->startedAt),
            'lastRunOk' => $lastRunOk,
            'dataUntil' => null,
        ];
    }

    /**
     * @return array{key: string, label: string, level: string, lastSuccessAt: ?string, lastRunAt: ?string, lastRunOk: ?bool, dataUntil: ?string}
     */
    private function prices(): array
    {
        $fetchedAt = $this->gridSignals->findLatestFetchedAt();
        $until = $this->gridSignals->findLatestPriceTimestamp();
        [$tomorrowFrom, $tomorrowTo] = $this->time->dayRange($this->time->today()->modify('+1 day'));
        $missingTomorrow =
            (int) $this->time->now()->format('G') >= $this->priceStaleHour
            && !$this->gridSignals->hasPriceBetween($tomorrowFrom, $tomorrowTo);

        return [
            'key' => 'prices',
            'label' => 'Strompreise und Erneuerbaren-Anteil (Energy-Charts)',
            'level' => match (true) {
                null === $fetchedAt => 'unknown',
                $missingTomorrow => 'red',
                default => 'green',
            },
            'lastSuccessAt' => null === $fetchedAt ? null : $this->time->format($fetchedAt),
            'lastRunAt' => null === $fetchedAt ? null : $this->time->format($fetchedAt),
            'lastRunOk' => null,
            'dataUntil' => null === $until ? null : $this->time->format($until),
        ];
    }

    /**
     * Judged by the newest stored step: Energy-Charts publishes it with a delay of one to two hours.
     *
     * @return array{key: string, label: string, level: string, lastSuccessAt: ?string, lastRunAt: ?string, lastRunOk: ?bool, dataUntil: ?string}
     */
    private function powerMix(): array
    {
        $fetchedAt = $this->gridMixes->findLatestFetchedAt();
        $until = $this->gridMixes->findLatest()?->timestamp;
        $age = null === $until ? null : $this->time->now()->getTimestamp() - $until->getTimestamp();

        return [
            'key' => 'powerMix',
            'label' => 'Strommix Deutschland (Energy-Charts)',
            'level' => match (true) {
                null === $age => 'unknown',
                $age > ($this->mixMaxAgeHours * 3600) => 'red',
                default => 'green',
            },
            'lastSuccessAt' => null === $fetchedAt ? null : $this->time->format($fetchedAt),
            'lastRunAt' => null === $fetchedAt ? null : $this->time->format($fetchedAt),
            'lastRunOk' => null,
            'dataUntil' => null === $until ? null : $this->time->format($until),
        ];
    }

    /**
     * A forecast reaches into the future, so it is judged by the age of the last fetch, not by its newest step.
     * The two series are fetched one by one: when today has values of only one of them, the other fetch fails
     * while the fetch time stays fresh, so that is a warning of its own.
     *
     * @return array{key: string, label: string, level: string, lastSuccessAt: ?string, lastRunAt: ?string, lastRunOk: ?bool, dataUntil: ?string}
     */
    private function gridForecast(): array
    {
        $fetchedAt = $this->gridForecasts->findLatestFetchedAt();
        $until = $this->gridForecasts->findLatest()?->timestamp;
        $age = null === $fetchedAt ? null : $this->time->now()->getTimestamp() - $fetchedAt->getTimestamp();
        $today = $this->gridForecasts->seriesBetween(...$this->time->dayRange($this->time->today()));

        return [
            'key' => 'gridForecast',
            'label' => 'Prognose Deutschland (Energy-Charts)',
            'level' => match (true) {
                null === $age => 'unknown',
                $age > ($this->forecastMaxAgeHours * 3600) => 'red',
                $today['solar'] !== $today['load'] => 'yellow',
                default => 'green',
            },
            'lastSuccessAt' => null === $fetchedAt ? null : $this->time->format($fetchedAt),
            'lastRunAt' => null === $fetchedAt ? null : $this->time->format($fetchedAt),
            'lastRunOk' => null,
            'dataUntil' => null === $until ? null : $this->time->format($until),
        ];
    }

    /**
     * Judged by the available reference files, not only by the runs: a checked-in file counts as well. Last year's
     * file is due from the build day in January (ReferenceYearUpdater); yellow in January after that, red later.
     *
     * @return array{key: string, label: string, level: string, lastSuccessAt: ?string, lastRunAt: ?string, lastRunOk: ?bool, dataUntil: ?string}
     */
    private function referenceYear(): array
    {
        $today = $this->time->today();
        $year = (int) $today->format('Y');
        $january = 1 === (int) $today->format('n');
        $expected = $january && (int) $today->format('j') < $this->buildFromDay ? $year - 2 : $year - 1;
        $latest = $this->referenceYears->years()[0] ?? null;
        $run = $this->import('referenceYear', '', ImportType::ReferenceYear, null, PHP_INT_MAX, false);

        return [
            ...$run,
            'label' => 'Referenzjahr für den Jahresrückblick (Open-Meteo-Archiv)',
            'level' => match (true) {
                null === $latest => 'unknown',
                $latest >= $expected => 'green',
                $january => 'yellow',
                default => 'red',
            },
            'dataUntil' => null === $latest
                ? null
                : $this->time->format(new DateTimeImmutable(sprintf('%d-12-31 23:59:59', $latest), $this->time->zone)),
        ];
    }

    private static function at(?ImportRun $run): ?DateTimeImmutable
    {
        return $run?->finishedAt ?? $run?->startedAt;
    }
}
