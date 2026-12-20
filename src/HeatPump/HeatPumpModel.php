<?php

declare(strict_types=1);

namespace App\HeatPump;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Rough efficiency of air-to-water heat pumps (Carnot COP × efficiency, capped) and heating degree days G20/15.
 * A guide value, not a measurement; the parameters are shown on /methodik.
 */
final readonly class HeatPumpModel
{
    private const float KELVIN = 273.15;

    public function __construct(
        #[Autowire('%app.heat_pump.carnot_efficiency%')]
        private float $efficiency,
        #[Autowire('%app.heat_pump.flow_temp_floor%')]
        private float $floorFlow,
        #[Autowire('%app.heat_pump.flow_temp_radiator%')]
        private float $radiatorFlow,
        #[Autowire('%app.heat_pump.max_cop%')]
        private float $maxCop,
        #[Autowire('%app.heat_pump.indoor_temp%')]
        private float $indoorTemp,
        #[Autowire('%app.heat_pump.heating_limit%')]
        private float $heatingLimit,
    ) {}

    public function floorFlow(): float
    {
        return $this->floorFlow;
    }

    public function radiatorFlow(): float
    {
        return $this->radiatorFlow;
    }

    public function hourlyCop(float $outdoorC, float $flowC): float
    {
        $flow = $flowC + self::KELVIN;
        $outdoor = $outdoorC + self::KELVIN;
        if ($outdoor >= $flow) {
            return $this->maxCop;
        }

        return min($this->maxCop, ($this->efficiency * $flow) / ($flow - $outdoor));
    }

    /**
     * Heat-demand weighted: ΣQ / Σ(Q / COP) with Q = max(0, indoor − T). Null without heat demand.
     *
     * @param list<float> $temperatures
     */
    public function dailyCop(array $temperatures, float $flowC): ?float
    {
        $heat = 0.0;
        $electricity = 0.0;
        foreach ($temperatures as $celsius) {
            $demand = max(0.0, $this->indoorTemp - $celsius);
            if ($demand <= 0.0) {
                continue;
            }
            $heat += $demand;
            $electricity += $demand / $this->hourlyCop($celsius, $flowC);
        }

        return $heat > 0.0 ? $heat / $electricity : null;
    }

    public function degreeDays(float $meanC): float
    {
        return $meanC < $this->heatingLimit ? $this->indoorTemp - $meanC : 0.0;
    }

    /**
     * @return array{carnotEfficiency: float, flowTempFloor: float, flowTempRadiator: float, maxCop: float, indoorTemp: float, heatingLimit: float}
     */
    public function assumptions(): array
    {
        return [
            'carnotEfficiency' => $this->efficiency,
            'flowTempFloor' => $this->floorFlow,
            'flowTempRadiator' => $this->radiatorFlow,
            'maxCop' => $this->maxCop,
            'indoorTemp' => $this->indoorTemp,
            'heatingLimit' => $this->heatingLimit,
        ];
    }
}
