<?php

declare(strict_types=1);

namespace App\Hydro;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Gauges, the assignment of MaStR units to gauges and the assumptions of the hydropower estimate (config).
 *
 * @phpstan-type Gauge array{key: string, name: string, river: string, designFlowM3s: ?float}
 */
final readonly class HydroConfig
{
    /**
     * @param array<string, array{name: string, river: string, url: string, design_flow: float|int|null}> $gauges
     * @param array<string, string> $units MaStR number => gauge key
     */
    public function __construct(
        #[Autowire('%app.hydro.gauges%')]
        private array $gauges,
        #[Autowire('%app.hydro.units%')]
        private array $units,
        #[Autowire('%app.hydro.full_load_hours%')]
        public int $fullLoadHours,
        #[Autowire('%app.hydro.full_load_hours_source%')]
        public string $fullLoadHoursSource,
        #[Autowire('%app.hydro.calibration_years%')]
        public int $calibrationYears,
        #[Autowire('%app.hydro.max_age_minutes%')]
        public int $maxAgeMinutes,
        #[Autowire('%app.hydro.license%')]
        public string $license,
    ) {}

    /**
     * @return list<string>
     */
    public function gaugeKeys(): array
    {
        return array_keys($this->gauges);
    }

    public function url(string $gauge): string
    {
        return $this->gauges[$gauge]['url'];
    }

    public function designFlow(string $gauge): ?float
    {
        $value = $this->gauges[$gauge]['design_flow'] ?? null;

        return null === $value || $value <= 0 ? null : (float) $value;
    }

    /**
     * @return string|null null if the unit is not assigned or points at a gauge that is not configured
     */
    public function gaugeOf(string $mastrNumber): ?string
    {
        $gauge = $this->units[$mastrNumber] ?? null;

        return null !== $gauge && array_key_exists($gauge, $this->gauges) ? $gauge : null;
    }

    /**
     * @return list<Gauge>
     */
    public function gauges(): array
    {
        $gauges = [];
        foreach ($this->gauges as $key => $gauge) {
            $gauges[] = [
                'key' => $key,
                'name' => $gauge['name'],
                'river' => $gauge['river'],
                'designFlowM3s' => $this->designFlow($key),
            ];
        }

        return $gauges;
    }

    /**
     * @return array{fullLoadHours: int, source: string, calibrationYears: int, maxAgeMinutes: int, gauges: list<Gauge>}
     */
    public function assumptions(): array
    {
        return [
            'fullLoadHours' => $this->fullLoadHours,
            'source' => $this->fullLoadHoursSource,
            'calibrationYears' => $this->calibrationYears,
            'maxAgeMinutes' => $this->maxAgeMinutes,
            'gauges' => $this->gauges(),
        ];
    }
}
