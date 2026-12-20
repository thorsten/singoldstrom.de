<?php

declare(strict_types=1);

namespace App\Hydro;

/**
 * Deliberately simple run-of-river model: power per unit = rated power × min(1, Q ÷ Q_design). Q_design is
 * calibrated per gauge so that the long-term mean matches the configured full-load hours; residual water is
 * covered by that calibration and has no term of its own.
 */
final readonly class HydroModel
{
    /**
     * @param list<array{kw: float, gauge: string}> $units assigned operating units
     * @param array<string, float> $flows gauge => m³/s
     * @param array<string, ?float> $designFlows gauge => m³/s
     *
     * @return float|null null without units or when a gauge in use has no flow or no design flow
     */
    public static function powerKw(array $units, array $flows, array $designFlows): ?float
    {
        if ([] === $units) {
            return null;
        }
        $sum = 0.0;
        foreach ($units as $unit) {
            $flow = $flows[$unit['gauge']] ?? null;
            $design = $designFlows[$unit['gauge']] ?? null;
            if (null === $flow || null === $design || $design <= 0.0) {
                return null;
            }
            $sum += $unit['kw'] * min(1.0, max(0.0, $flow) / $design);
        }

        return $sum;
    }
}
