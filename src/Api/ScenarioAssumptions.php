<?php

declare(strict_types=1);

namespace App\Api;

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
    ) {}

    /**
     * @return array{roundTripEfficiency: float, fallbackSpecificYield: float}
     */
    public function assumptions(): array
    {
        return [
            'roundTripEfficiency' => $this->roundTripEfficiency,
            'fallbackSpecificYield' => $this->fallbackSpecificYield,
        ];
    }
}
