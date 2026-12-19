<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Api\LocalTime;
use App\Enum\ImportStatus;
use App\Enum\ImportType;
use App\Repository\GridSignalRepository;
use App\Repository\ImportRunRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Decides whether the dashboard shows "Daten veraltet": a failed last import, a cron that has not
 * run for too long, MaStR/charging data older than two weeks, or missing day-ahead prices for tomorrow in the
 * afternoon.
 */
final readonly class DataHealth
{
    private const int MAX_IMPORT_AGE_DAYS = 14;

    public function __construct(
        private ImportRunRepository $importRuns,
        private ClockInterface $clock,
        #[Autowire('%app.monitoring.max_cron_age_minutes%')]
        private int $maxCronAgeMinutes,
        private GridSignalRepository $gridSignals,
        private LocalTime $time,
        #[Autowire('%app.ev_share.max_age_days%')]
        private int $evShareMaxAgeDays,
        #[Autowire('%app.best_times.stale_hour%')]
        private int $priceStaleHour,
    ) {}

    /**
     * @return list<string> human-readable German reasons, empty if everything is fine
     */
    public function problems(): array
    {
        $problems = [];
        $now = $this->clock->now()->getTimestamp();

        $irradiance = $this->importRuns->findLatestSuccessful(ImportType::Irradiance);
        $irradianceAt = $irradiance?->finishedAt ?? $irradiance?->startedAt;
        if (null === $irradianceAt || ($now - $irradianceAt->getTimestamp()) > ($this->maxCronAgeMinutes * 60)) {
            $problems[] =
                'Die Einstrahlung wurde seit über ' . $this->maxCronAgeMinutes . ' Minuten nicht aktualisiert.';
        }

        [$tomorrowFrom, $tomorrowTo] = $this->time->dayRange($this->time->today()->modify('+1 day'));
        if (
            (int) $this->time->now()->format('G') >= $this->priceStaleHour
            && !$this->gridSignals->hasPriceBetween($tomorrowFrom, $tomorrowTo)
        ) {
            $problems[] = 'Die Strompreise für morgen fehlen.';
        }

        return [
            ...$problems,
            ...$this->importProblems(ImportType::Mastr, 'Anlagendaten', $now),
            ...$this->importProblems(ImportType::Charging, 'Ladesäulendaten', $now),
            // The KBA publishes quarterly
            ...$this->importProblems(ImportType::EvShare, 'E-Auto-Daten', $now, $this->evShareMaxAgeDays),
        ];
    }

    /**
     * @return list<string>
     */
    private function importProblems(
        ImportType $type,
        string $label,
        int $now,
        int $maxAgeDays = self::MAX_IMPORT_AGE_DAYS,
    ): array {
        $latest = $this->importRuns->findLatest($type);
        if (null === $latest) {
            return [];
        }
        if (ImportStatus::Failed === $latest->status) {
            return ['Der letzte Import der ' . $label . ' ist fehlgeschlagen.'];
        }

        $success = $this->importRuns->findLatestSuccessful($type);
        $at = $success?->finishedAt ?? $success?->startedAt;
        if (null !== $at && ($now - $at->getTimestamp()) > ($maxAgeDays * 86_400)) {
            return ['Die ' . $label . ' sind älter als ' . $maxAgeDays . ' Tage.'];
        }

        return [];
    }
}
