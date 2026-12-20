<?php

declare(strict_types=1);

namespace App\Grid;

use App\Api\LocalTime;
use App\Consumption\ConsumptionEstimator;
use App\Repository\GenerationEstimateRepository;
use App\Repository\GridMixRepository;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Share of consumption that the sun covers, for the city and for Germany in the same quarter hour. Germany: solar
 * generation ÷ load of the newest stored step of the power mix. City: estimated PV output ÷ estimated consumption.
 * The power mix lags about an hour behind, so the city's value is taken from that step and not from "now".
 */
final readonly class SolarShareProvider
{
    public const string SOURCE = PowerMixProvider::ATTRIBUTION . ', eigene Schätzung';

    private const int STEP_SECONDS = 900;

    public function __construct(
        private GridMixRepository $mixes,
        private GenerationEstimateRepository $estimates,
        private ConsumptionEstimator $consumption,
        private LocalTime $time,
        #[Autowire('%app.grid.mix_max_age_hours%')]
        private int $maxAgeHours,
    ) {}

    /**
     * Shares are not capped: more sun than consumption gives a value above 1.
     *
     * @return array{timestamp: ?string, city: ?array{share: float}, germany: ?array{share: float}, source: string}
     */
    public function share(): array
    {
        $none = ['timestamp' => null, 'city' => null, 'germany' => null, 'source' => self::SOURCE];
        $mix = $this->mixes->findLatest();
        if (
            null === $mix
            || ($this->time->now()->getTimestamp() - $mix->timestamp->getTimestamp()) > ($this->maxAgeHours * 3600)
        ) {
            return $none;
        }
        $loadMw = $mix->loadMw;
        if (null === $loadMw || $loadMw <= 0.0) {
            return $none;
        }

        // Energy-Charts stamps the start of a step, estimate and consumption its end
        $end = $mix->timestamp->modify(sprintf('+%d seconds', self::STEP_SECONDS));
        $estimate = $this->estimates->findBetween($end, $end->modify('+1 second'))[0] ?? null;
        if (null === $estimate) {
            return $none;
        }
        try {
            $consumptionKw = $this->consumption->kw($end);
        } catch (RuntimeException) {
            return $none;
        }
        if ($consumptionKw <= 0.0) {
            return $none;
        }

        return [
            'timestamp' => $this->time->format($mix->timestamp),
            'city' => ['share' => round($estimate->estimatedKw / $consumptionKw, 3)],
            'germany' => ['share' => round(($mix->mix['solar'] ?? 0.0) / $loadMw, 3)],
            'source' => self::SOURCE,
        ];
    }
}
