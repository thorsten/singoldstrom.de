<?php

declare(strict_types=1);

namespace App\Hydro;

final readonly class CalibrationResult
{
    /**
     * @param array<int, float> $hoursByYear year => full-load hours with this design flow
     * @param list<int> $skippedYears years with too many missing days
     */
    public function __construct(
        public float $designFlow,
        public array $hoursByYear,
        public array $skippedYears,
    ) {}
}
