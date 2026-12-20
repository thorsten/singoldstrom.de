<?php

declare(strict_types=1);

namespace App\Scenario;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The imagined wind turbine of the scenario sliders. Schwabmünchen has no wind turbine; the curve is a generic one
 * for low-wind turbines, not a manufacturer's: nothing up to cut-in, a cubic rise to the rated speed, rated power up
 * to cut-out, nothing in a storm. The wind data is for 100 m and is scaled to hub height with the power law. A flat
 * loss factor stands for downtime, electrical losses and curtailment.
 */
final readonly class WindPowerCurve
{
    private const float DATA_HEIGHT_M = 100.0;

    public function __construct(
        #[Autowire('%app.scenario.wind.turbine_kw%')]
        private float $turbineKw,
        #[Autowire('%app.scenario.wind.hub_height_m%')]
        private float $hubHeightM,
        #[Autowire('%app.scenario.wind.max_turbines%')]
        private int $maxTurbines,
        #[Autowire('%app.scenario.wind.shear_exponent%')]
        private float $shearExponent,
        #[Autowire('%app.scenario.wind.cut_in_ms%')]
        private float $cutInMs,
        #[Autowire('%app.scenario.wind.rated_ms%')]
        private float $ratedMs,
        #[Autowire('%app.scenario.wind.cut_out_ms%')]
        private float $cutOutMs,
        #[Autowire('%app.scenario.wind.loss_factor%')]
        private float $lossFactor,
    ) {}

    /**
     * Share of the rated power at a wind speed of $speed100m (m/s, 100 m above ground), after losses.
     */
    public function perKw(float $speed100m): float
    {
        $speed = $speed100m * (($this->hubHeightM / self::DATA_HEIGHT_M) ** $this->shearExponent);
        if ($speed <= $this->cutInMs || $speed >= $this->cutOutMs) {
            return 0.0;
        }
        if ($speed >= $this->ratedMs) {
            return $this->lossFactor;
        }

        return ($this->lossFactor * ($speed ** 3 - $this->cutInMs ** 3)) / ($this->ratedMs ** 3 - $this->cutInMs ** 3);
    }

    /**
     * @return array{turbineKw: float, hubHeightM: float, maxTurbines: int, lossFactor: float}
     */
    public function assumptions(): array
    {
        return [
            'turbineKw' => $this->turbineKw,
            'hubHeightM' => $this->hubHeightM,
            'maxTurbines' => $this->maxTurbines,
            'lossFactor' => $this->lossFactor,
        ];
    }

    /**
     * Everything the curve is built from, for /methodik and for the reference year file.
     *
     * @return array{turbineKw: float, hubHeightM: float, maxTurbines: int, shearExponent: float, cutInMs: float, ratedMs: float, cutOutMs: float, lossFactor: float}
     */
    public function parameters(): array
    {
        return [
            'turbineKw' => $this->turbineKw,
            'hubHeightM' => $this->hubHeightM,
            'maxTurbines' => $this->maxTurbines,
            'shearExponent' => $this->shearExponent,
            'cutInMs' => $this->cutInMs,
            'ratedMs' => $this->ratedMs,
            'cutOutMs' => $this->cutOutMs,
            'lossFactor' => $this->lossFactor,
        ];
    }
}
