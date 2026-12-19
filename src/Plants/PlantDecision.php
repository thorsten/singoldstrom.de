<?php

declare(strict_types=1);

namespace App\Plants;

/**
 * Outcome of the display rule for one unit.
 */
final readonly class PlantDecision
{
    public function __construct(
        /** Shown as its own point on the map */
        public bool $point,
        /** Operator name may appear (point of an organisation) */
        public bool $showName,
        /** Counted in the city-wide aggregate instead */
        public bool $aggregated,
    ) {}
}
