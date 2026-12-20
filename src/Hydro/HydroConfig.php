<?php

declare(strict_types=1);

namespace App\Hydro;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The one assumption behind the annual hydropower yield (config).
 */
final readonly class HydroConfig
{
    public function __construct(
        #[Autowire('%app.hydro.full_load_hours%')]
        public int $fullLoadHours,
        #[Autowire('%app.hydro.full_load_hours_source%')]
        public string $fullLoadHoursSource,
    ) {}

    /**
     * @return array{fullLoadHours: int, source: string}
     */
    public function assumptions(): array
    {
        return [
            'fullLoadHours' => $this->fullLoadHours,
            'source' => $this->fullLoadHoursSource,
        ];
    }
}
