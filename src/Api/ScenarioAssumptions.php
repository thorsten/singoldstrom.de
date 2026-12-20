<?php

declare(strict_types=1);

namespace App\Api;

use App\Scenario\ReferenceYear;
use App\Scenario\WindPowerCurve;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Assumptions of the scenario sliders and of the municipal yield estimate, shown on /methodik.
 */
final readonly class ScenarioAssumptions
{
    public function __construct(
        #[Autowire('%app.scenario.round_trip_efficiency%')]
        private float $roundTripEfficiency,
        #[Autowire('%app.municipal.fallback_specific_yield%')]
        private float $fallbackSpecificYield,
        private WindPowerCurve $wind,
        private ReferenceYear $reference,
        #[Autowire('%app.scenario.wind.note%')]
        private ?string $windNote,
    ) {}

    /**
     * @return array{roundTripEfficiency: float, fallbackSpecificYield: float, wind: array{turbineKw: float, hubHeightM: float, maxTurbines: int, shearExponent: float, cutInMs: float, ratedMs: float, cutOutMs: float, lossFactor: float, fullLoadHours: ?float, referenceYear: ?int, note: ?string}}
     */
    public function assumptions(): array
    {
        // What the curve yields for the reference year, so the page can say how cautious the model is
        $reference = $this->reference->load();
        $series = $reference['windPerKw'] ?? null;

        return [
            'roundTripEfficiency' => $this->roundTripEfficiency,
            'fallbackSpecificYield' => $this->fallbackSpecificYield,
            'wind' => [
                ...$this->wind->parameters(),
                'fullLoadHours' => null === $series ? null : round(array_sum($series), 1),
                'referenceYear' => null === $series ? null : $reference['year'] ?? null,
                'note' => null === $series ? null : $this->windNote,
            ],
        ];
    }
}
