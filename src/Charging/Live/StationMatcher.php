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

    /**
     * The nearest station within $nearMeters; otherwise the nearest station with the same address within
     * $addressMeters. Operators and the register often place the same station some 50 m apart.
     *
     * @param list<ChargingStation> $stations
     */
    public static function match(
        LiveChargePoint $point,
        array $stations,
        float $nearMeters,
        float $addressMeters,
    ): ?string {
        $near = self::nearest($point->latitude, $point->longitude, $stations, $nearMeters);
        if (null !== $near) {
            return $near;
        }
        $address = self::address($point->street);
        if ('' === $address) {
            return null;
        }
        $sameAddress = array_values(array_filter(
            $stations,
            static fn(ChargingStation $station): bool => self::address($station->street) === $address,
        ));

        return self::nearest($point->latitude, $point->longitude, $sameAddress, $addressMeters);
    }

    /** "Siemensstraße 25" and "Siemensstr. 25" become "siemensstr25" */
    private static function address(string $street): string
    {
        $text = str_replace(['straße', 'strasse'], 'str', mb_strtolower($street));

        return (string) preg_replace('/[\s.\-]+/u', '', $text);
    }
}
