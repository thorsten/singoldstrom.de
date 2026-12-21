<?php

declare(strict_types=1);

namespace App\Charging\Live;

use App\Charging\GeoDistance;
use App\Entity\ChargingStation;

/** Finds the register station a live charge point belongs to */
final class StationMatcher
{
    /**
     * @param iterable<ChargingStation> $stations
     *
     * @return ?string externalId of the nearest station within $maxMeters
     */
    public static function nearest(float $latitude, float $longitude, iterable $stations, float $maxMeters): ?string
    {
        $best = null;
        $bestMeters = $maxMeters;
        foreach ($stations as $station) {
            $meters = GeoDistance::km($latitude, $longitude, $station->latitude, $station->longitude) * 1000;
            if ($meters <= $bestMeters) {
                $best = $station->externalId;
                $bestMeters = $meters;
            }
        }

        return $best;
    }
}
