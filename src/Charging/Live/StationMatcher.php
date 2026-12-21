<?php

declare(strict_types=1);

namespace App\Charging\Live;

use App\Charging\GeoDistance;
use App\Entity\ChargingStation;
use App\Enum\ChargingType;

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
     * Where the register lists several stations at that address (KreuterMedeleSchäfer: one fast and two normal
     * stations, one live location with six points), the point goes to a station of its own kind that still has a
     * free charge point: fast above $fastKw, otherwise normal. Without $fastKw or without a fitting station the
     * nearest one stays.
     *
     * @param list<ChargingStation> $stations
     * @param array<string, int> $assigned live points already matched in this run, by externalId
     */
    public static function match(
        LiveChargePoint $point,
        array $stations,
        float $nearMeters,
        float $addressMeters,
        ?float $fastKw = null,
        array $assigned = [],
    ): ?string {
        $candidates = self::ranked($point->latitude, $point->longitude, $stations, $nearMeters);
        if ([] === $candidates) {
            $address = self::address($point->street);
            if ('' === $address) {
                return null;
            }
            $sameAddress = array_values(array_filter(
                $stations,
                static fn(ChargingStation $station): bool => self::address($station->street) === $address,
            ));
            $candidates = self::ranked($point->latitude, $point->longitude, $sameAddress, $addressMeters);
        }
        if ([] === $candidates) {
            return null;
        }
        $nearest = $candidates[0];
        if (null === $fastKw || null === $point->maxPowerKw) {
            return $nearest->externalId;
        }
        $type = $point->maxPowerKw > $fastKw ? ChargingType::Fast : ChargingType::Normal;
        $address = self::address($nearest->street);
        $fitting = array_values(array_filter(
            $candidates,
            static fn(ChargingStation $station): bool => (
                $station->type === $type
                && self::address($station->street) === $address
            ),
        ));
        foreach ($fitting as $station) {
            if (($assigned[$station->externalId] ?? 0) < $station->chargePointCount) {
                return $station->externalId;
            }
        }

        return ($fitting[0] ?? $nearest)->externalId;
    }

    /**
     * Stations within $maxMeters, nearest first; equally distant ones by externalId, so the order stays the same
     * from run to run.
     *
     * @param list<ChargingStation> $stations
     *
     * @return list<ChargingStation>
     */
    private static function ranked(float $latitude, float $longitude, array $stations, float $maxMeters): array
    {
        $ranked = [];
        foreach ($stations as $station) {
            $meters = GeoDistance::km($latitude, $longitude, $station->latitude, $station->longitude) * 1000;
            if ($meters <= $maxMeters) {
                $ranked[] = ['meters' => $meters, 'station' => $station];
            }
        }
        usort(
            $ranked,
            static fn(array $a, array $b): int => (
                [$a['meters'], $a['station']->externalId] <=> [$b['meters'], $b['station']->externalId]
            ),
        );

        return array_column($ranked, 'station');
    }

    /** "Siemensstraße 25" and "Siemensstr. 25" become "siemensstr25" */
    private static function address(string $street): string
    {
        $text = str_replace(['straße', 'strasse'], 'str', mb_strtolower($street));

        return (string) preg_replace('/[\s.\-]+/u', '', $text);
    }
}
