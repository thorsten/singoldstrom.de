<?php

declare(strict_types=1);

namespace App\Charging\Live;

use App\Enum\ChargePointStatus;

/**
 * Turns one OCPI 3.0 location of the OCPDB into its live charge points. EVSEs with status STATIC (the register)
 * are left out.
 */
final class OcpiLocationParser
{
    /**
     * @param list<string> $sources live sources to keep
     * @param int $skipped raised by the EVSEs without id or without coordinates
     *
     * @return list<LiveChargePoint>
     */
    public static function points(mixed $item, array $sources, int &$skipped): array
    {
        $location = OcpiValues::map($item);
        $source = OcpiValues::text($location['source'] ?? null);
        if (!in_array($source, $sources, true)) {
            return [];
        }
        // A live location without an evses list (OCPI 3.0 nests them in charging_pool) must show up in the count
        if (!is_array($location['evses'] ?? null)) {
            $skipped++;

            return [];
        }
        $evses = array_values(array_filter(
            OcpiValues::maps($location['evses']),
            static fn(array $evse): bool => 'STATIC' !== ($evse['status'] ?? null),
        ));
        $position = OcpiValues::position($location['coordinates'] ?? null);
        $withId = array_values(array_filter(
            $evses,
            static fn(array $evse): bool => '' !== OcpiValues::text($evse['evse_id'] ?? null),
        ));
        if (null === $position) {
            $skipped += count($evses);

            return [];
        }
        $skipped += count($evses) - count($withId);
        $operator = OcpiValues::text(OcpiValues::map($location['operator'] ?? null)['name'] ?? null);

        return array_map(
            static fn(array $evse): LiveChargePoint => new LiveChargePoint(
                evseId: OcpiValues::text($evse['evse_id'] ?? null),
                source: $source,
                locationId: OcpiValues::text($location['id'] ?? null),
                operator: $operator,
                street: OcpiValues::text($location['address'] ?? null),
                latitude: $position[0],
                longitude: $position[1],
                maxPowerKw: OcpiValues::maxPowerKw($evse['connectors'] ?? null),
                status: ChargePointStatus::fromOcpi(OcpiValues::text($evse['status'] ?? null)),
                statusSince: OcpiValues::time($evse['last_updated'] ?? null),
            ),
            $withId,
        );
    }
}
