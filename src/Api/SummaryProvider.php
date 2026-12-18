<?php

declare(strict_types=1);

namespace App\Api;

use App\Monitoring\AdminNotifier;
use App\Monitoring\DataHealth;
use App\Repository\GenerationEstimateRepository;
use App\Repository\PvUnitRepository;
use App\Repository\StorageUnitRepository;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Key figures for the dashboard header and KPI row.
 */
final readonly class SummaryProvider
{
    public function __construct(
        private PvUnitRepository $pvUnits,
        private StorageUnitRepository $storageUnits,
        private GenerationEstimateRepository $estimates,
        private GenerationProvider $generation,
        private ConsumptionProvider $consumption,
        private ChargingProvider $charging,
        private DataHealth $health,
        private AdminNotifier $notifier,
        private LocalTime $time,
        #[Autowire('%app.estimation.green_threshold%')]
        private float $greenThreshold,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $year = (int) $this->time->now()->format('Y');
        $pv = $this->pvUnits->findOperating();
        $storage = $this->storageUnits->findOperating();

        $addedThisYear = array_filter(
            $pv,
            static fn($unit): bool => (int) $unit->commissionedAt?->format('Y') === $year,
        );
        $storageThisYear = array_filter(
            $storage,
            static fn($unit): bool => (int) $unit->commissionedAt?->format('Y') === $year,
        );

        return [
            'pv' => [
                'installedKwp' => round(array_sum(array_map(static fn($unit): float => $unit->grossKwp, $pv)), 1),
                'unitCount' => count($pv),
                'addedKwpThisYear' => round(
                    array_sum(array_map(static fn($unit): float => $unit->grossKwp, $addedThisYear)),
                    1,
                ),
                'addedUnitsThisYear' => count($addedThisYear),
            ],
            'storage' => [
                'capacityKwh' => round(array_sum(array_map(static fn($unit): float => $unit->usableKwh, $storage)), 1),
                'unitCount' => count($storage),
                'addedKwhThisYear' => round(
                    array_sum(array_map(static fn($unit): float => $unit->usableKwh, $storageThisYear)),
                    1,
                ),
                'addedUnitsThisYear' => count($storageThisYear),
            ],
            'charging' => $this->charging->summary($year),
            'live' => $this->live(),
            'consumption' => $this->consumption(),
            'dataStatus' => $this->dataStatus(),
            'year' => $year,
        ];
    }

    /**
     * A broken or missing load profile file must not take the summary (and with it the cron watchdog) down.
     *
     * @return array{nowKw: ?float, shareNow: ?float, shareToday: ?float}
     */
    private function consumption(): array
    {
        try {
            return $this->consumption->block();
        } catch (RuntimeException) {
            return ['nowKw' => null, 'shareNow' => null, 'shareToday' => null];
        }
    }

    /**
     * @return array{currentKw: float, timestamp: ?string, todayKwhSoFar: float, todayKwhForecast: float, yesterdayKwh: float, peakKwToday: float, greenCharging: bool}
     */
    private function live(): array
    {
        $now = $this->time->now();
        $latest = $this->estimates->findLatestUntil($now);
        $today = $this->generation->day($this->time->today());
        $currentKw = $latest?->estimatedKw ?? 0.0;
        $peak = $today['totals']['peakKw'];

        return [
            'currentKw' => $currentKw,
            'timestamp' => null === $latest ? null : $this->time->format($latest->timestamp),
            'todayKwhSoFar' => $today['totals']['kwhSoFar'],
            'todayKwhForecast' => $today['totals']['kwh'],
            'yesterdayKwh' => $today['totals']['previousKwh'],
            'peakKwToday' => $peak,
            'greenCharging' => $peak > 0 && $currentKw > 0 && ($currentKw / $peak) >= $this->greenThreshold,
        ];
    }

    /**
     * @return array{stale: bool, problems: list<string>}
     */
    private function dataStatus(): array
    {
        $problems = $this->health->problems();
        // The summary is requested regularly, so it doubles as the watchdog for a dead cron
        $this->notifier->notifyStale($problems);

        return ['stale' => [] !== $problems, 'problems' => $problems];
    }
}
