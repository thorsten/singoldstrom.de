<?php

declare(strict_types=1);

namespace App\Market;

use App\Api\LocalTime;
use App\Repository\GenerationEstimateRepository;
use App\Repository\GridSignalRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Runs inside the 15-minute irradiance cron: recomputes today (until now) and the recompute_days days before, because
 * the satellite correction rewrites the last 24–48 hours. Days without any price are skipped, so a finished day is not
 * overwritten once its prices have left grid_signal.
 *
 * Writes go through DBAL, not the entity manager: a failed flush would close the entity manager, and the cron run still
 * needs it to save itself afterwards.
 */
final readonly class MarketDayUpdater
{
    public function __construct(
        private GenerationEstimateRepository $estimates,
        private GridSignalRepository $signals,
        private Connection $connection,
        private LocalTime $time,
        #[Autowire('%app.market.recompute_days%')]
        private int $recomputeDays,
    ) {}

    /**
     * @return string suffix for the run message
     */
    public function update(): string
    {
        try {
            $this->recompute();
        } catch (DbalException|RuntimeException $exception) {
            return 'market days failed: ' . $exception->getMessage();
        }

        return 'market days updated';
    }

    private function recompute(): void
    {
        $now = $this->time->now()->setTimezone(new DateTimeZone('UTC'));
        $today = $this->time->today();
        /** @var array<string, MarketDayFigures> $figures keyed by local date */
        $figures = [];
        for ($offset = $this->recomputeDays; $offset >= 0; --$offset) {
            $day = $today->modify(sprintf('-%d days', $offset));
            [$from, $to] = $this->time->dayRange($day);
            // Today: only quarter hours that have begun (estimated actual output, no forecast)
            $until = $to > $now ? $now : $to;
            $dayFigures = MarketDayCalculator::calculate($this->output($from, $until), $this->prices($from, $until));
            if (0 === $dayFigures->pricedQuarterHours) {
                continue;
            }

            $figures[$day->format('Y-m-d')] = $dayFigures;
        }

        $computedAt = $now->format('Y-m-d H:i:s');
        $this->connection->transactional(static function (Connection $connection) use ($figures, $computedAt): void {
            foreach ($figures as $date => $dayFigures) {
                $connection->delete('market_day', ['date' => $date]);
                $connection->insert('market_day', [
                    'date' => $date,
                    'energy_kwh' => $dayFigures->energyKwh,
                    'value_eur' => $dayFigures->valueEur,
                    'negative_quarter_hours' => $dayFigures->negativeQuarterHours,
                    'negative_energy_kwh' => $dayFigures->negativeEnergyKwh,
                    'priced_share' => $dayFigures->pricedShare,
                    'computed_at' => $computedAt,
                ]);
            }
        });
    }

    /**
     * @return array<int, float>
     */
    private function output(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $output = [];
        foreach ($this->estimates->findBetween($from, $to) as $estimate) {
            $output[$estimate->timestamp->getTimestamp()] = $estimate->estimatedKw;
        }

        return $output;
    }

    /**
     * @return array<int, float|null>
     */
    private function prices(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $prices = [];
        foreach ($this->signals->findBetween($from, $to) as $signal) {
            $prices[$signal->timestamp->getTimestamp()] = $signal->priceEurMwh;
        }

        return $prices;
    }
}
