<?php

declare(strict_types=1);

namespace App\Review;

use App\Api\UnitLifetime;
use App\Repository\PvUnitRepository;
use DateTimeImmutable;

/**
 * Installed PV capacity (gross kWp) on every day of a year, including units decommissioned since.
 */
final readonly class FleetCapacity
{
    public function __construct(
        private PvUnitRepository $pvUnits,
    ) {}

    /**
     * @return array<string, float> Y-m-d => kWp
     */
    public function dailyKwp(int $year): array
    {
        $units = [];
        foreach ($this->pvUnits->findAll() as $unit) {
            $lifetime = UnitLifetime::of($unit->status, $unit->commissionedAt, $unit->decommissionedAt);
            if (null !== $lifetime) {
                $units[] = ['lifetime' => $lifetime, 'kwp' => $unit->grossKwp];
            }
        }

        $days = [];
        $day = new DateTimeImmutable(sprintf('%d-01-01', $year));
        while ((int) $day->format('Y') === $year) {
            $key = $day->format('Y-m-d');
            $kwp = 0.0;
            foreach ($units as $unit) {
                $kwp += $unit['lifetime']->activeOn($key) ? $unit['kwp'] : 0.0;
            }
            $days[$key] = round($kwp, 3);
            $day = $day->modify('+1 day');
        }

        return $days;
    }
}
