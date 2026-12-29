<?php

declare(strict_types=1);

namespace App\Api;

/**
 * Charge points of all stations by status, counted once on the server, so that consumers of
 * /api/charging-stations do not have to add up the features themselves.
 */
final class ChargingTotals
{
    public const array NONE = [
        'chargePoints' => 0,
        'available' => 0,
        'occupied' => 0,
        'outOfService' => 0,
        'unknown' => 0,
        'withoutLive' => 0,
    ];

    private const array NO_LIVE = ['available' => 0, 'occupied' => 0, 'outOfService' => 0, 'unknown' => 0];

    /**
     * Adds one station. It counts with the larger number where the operator reports more charge points than the
     * register lists (Präg: nine instead of two). The five figures behind chargePoints always add up to it.
     *
     * @param array{chargePoints: int, available: int, occupied: int, outOfService: int, unknown: int, withoutLive: int} $totals
     * @param ?array{available: int, occupied: int, outOfService: int, unknown: int, ...} $live
     *
     * @return array{chargePoints: int, available: int, occupied: int, outOfService: int, unknown: int, withoutLive: int}
     */
    public static function add(array $totals, int $chargePoints, ?array $live): array
    {
        $live ??= self::NO_LIVE;
        $withLive = $live['available'] + $live['occupied'] + $live['outOfService'] + $live['unknown'];
        $count = max($chargePoints, $withLive);

        return [
            'chargePoints' => $totals['chargePoints'] + $count,
            'available' => $totals['available'] + $live['available'],
            'occupied' => $totals['occupied'] + $live['occupied'],
            'outOfService' => $totals['outOfService'] + $live['outOfService'],
            'unknown' => $totals['unknown'] + $live['unknown'],
            'withoutLive' => $totals['withoutLive'] + $count - $withLive,
        ];
    }
}
