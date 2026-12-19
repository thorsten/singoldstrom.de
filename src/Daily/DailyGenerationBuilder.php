<?php

declare(strict_types=1);

namespace App\Daily;

use App\Api\LocalTime;
use App\Consumption\ConsumptionEstimator;
use App\Entity\DailyGeneration;
use App\Entity\GenerationEstimate;
use App\Estimation\IrradianceUpdater;
use App\Repository\DailyGenerationRepository;
use App\Repository\GenerationEstimateRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Rebuilds daily_generation from the quarter-hour estimates. Today only counts quarter hours that have begun,
 * future days get no row.
 */
final readonly class DailyGenerationBuilder
{
    public function __construct(
        private GenerationEstimateRepository $estimates,
        private DailyGenerationRepository $days,
        private ConsumptionEstimator $consumption,
        private EntityManagerInterface $entityManager,
        private LocalTime $time,
        #[Autowire('%app.daily.recompute_days%')]
        private int $recomputeDays,
    ) {}

    public function rebuild(DateTimeImmutable $localDay): ?DailyGeneration
    {
        $day = $localDay->setTimezone($this->time->zone)->setTime(0, 0);
        $existing = $this->days->findOneByDay($day);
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

        if ([] === $quarters) {
            if (null !== $existing) {
                $this->entityManager->remove($existing);
                $this->entityManager->flush();
            }

            return null;
        }

        $row = $existing ?? new DailyGeneration(new DateTimeImmutable($day->format('Y-m-d')), $this->time->now());
        $row->apply(DailyCalculator::calculate($quarters), $this->time->now());
        $this->entityManager->persist($row);
        $this->entityManager->flush();

        return $row;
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
     * @return array{timestamp: int, kw: float, consumptionKw: float, satellite: bool}
     */
    private function quarter(GenerationEstimate $estimate): array
    {
        return [
            'timestamp' => $estimate->timestamp->getTimestamp(),
            'kw' => $estimate->estimatedKw,
            'consumptionKw' => $this->consumption->kw($estimate->timestamp),
            'satellite' => IrradianceUpdater::SOURCE_SATELLITE === $estimate->source,
        ];
    }
}
