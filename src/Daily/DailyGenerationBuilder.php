<?php

declare(strict_types=1);

namespace App\Daily;

use App\Api\LocalTime;
use App\Consumption\ConsumptionEstimator;
use App\Entity\GenerationEstimate;
use App\Estimation\IrradianceUpdater;
use App\Repository\GenerationEstimateRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Rebuilds daily_generation from the quarter-hour estimates. Today only counts quarter hours that have begun,
 * future days get no row.
 *
 * Writes go through DBAL (delete and insert in one transaction), not the entity manager: a failed flush, e.g. when a
 * backfill request and the cron insert the same day at once, would close the entity manager, and the cron run still
 * needs it to save itself afterwards.
 */
final readonly class DailyGenerationBuilder
{
    public function __construct(
        private GenerationEstimateRepository $estimates,
        private ConsumptionEstimator $consumption,
        private Connection $connection,
        private LocalTime $time,
        #[Autowire('%app.daily.recompute_days%')]
        private int $recomputeDays,
    ) {}

    /**
     * @return DailyFigures|null the stored figures, null if the day has no estimates (any old row is removed)
     */
    public function rebuild(DateTimeImmutable $localDay): ?DailyFigures
    {
        $day = $localDay->setTimezone($this->time->zone)->setTime(0, 0);
        [$from, $to] = $this->time->dayRange($day);
        // A quarter hour has begun once its end is at most 15 minutes after now
        $until = $this->time->now()->modify('+15 minutes');
        $quarters = [];
        if ($day <= $this->time->today()) {
            foreach ($this->estimates->findBetween($from, $to) as $estimate) {
                if ($estimate->timestamp > $until) {
                    break;
                }
                $quarters[] = $this->quarter($estimate);
            }
        }

        $figures = [] === $quarters ? null : DailyCalculator::calculate($quarters);
        $date = $day->format('Y-m-d');
        $updatedAt = self::utc($this->time->now()->getTimestamp());
        $this->connection->transactional(static function (Connection $connection) use (
            $figures,
            $date,
            $updatedAt,
        ): void {
            $connection->delete('daily_generation', ['day' => $date]);
            if (null === $figures) {
                return;
            }
            $connection->insert('daily_generation', [
                'day' => $date,
                'energy_kwh' => $figures->energyKwh,
                'peak_kw' => $figures->peakKw,
                'peak_at' => self::utc($figures->peakAt),
                'green_minutes' => $figures->greenMinutes,
                'green_from' => self::utc($figures->greenFrom),
                'green_to' => self::utc($figures->greenTo),
                'corrected' => $figures->corrected ? 1 : 0,
                'model_energy_kwh' => $figures->modelEnergyKwh,
                'updated_at' => $updatedAt,
            ]);
        });

        return $figures;
    }

    /** DATETIME columns hold UTC without zone, like the entity mapping */
    private static function utc(?int $timestamp): ?string
    {
        return null === $timestamp
            ? null
            : new DateTimeImmutable('@' . $timestamp)
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d H:i:s');
    }

    /**
     * @return int number of days that have a row afterwards
     */
    public function rebuildRange(DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        $count = 0;
        for ($day = $from; $day <= $to; $day = $day->modify('+1 day')) {
            if (null === $this->rebuild($day)) {
                continue;
            }
            ++$count;
        }

        return $count;
    }

    /**
     * Called by the irradiance cron: today and the last days (satellite correction). Never fails the run.
     *
     * @return string suffix for the run message
     */
    public function updateRecent(): string
    {
        $today = $this->time->today();
        try {
            $this->rebuildRange($today->modify(sprintf('-%d days', $this->recomputeDays)), $today);
        } catch (DbalException|RuntimeException $exception) {
            return 'daily figures failed: ' . $exception->getMessage();
        }

        return 'daily figures updated';
    }

    /**
     * @return array{timestamp: int, kw: float, consumptionKw: float, satellite: bool, modelKw: ?float}
     */
    private function quarter(GenerationEstimate $estimate): array
    {
        return [
            'timestamp' => $estimate->timestamp->getTimestamp(),
            'kw' => $estimate->estimatedKw,
            'consumptionKw' => $this->consumption->kw($estimate->timestamp),
            'satellite' => IrradianceUpdater::SOURCE_SATELLITE === $estimate->source,
            'modelKw' => $estimate->modelKw,
        ];
    }
}
