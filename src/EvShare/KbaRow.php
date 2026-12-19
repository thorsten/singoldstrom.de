<?php

declare(strict_types=1);

namespace App\EvShare;

/**
 * One feature of the KBA answer. Values with a KBA sign (ZS_*, e.g. "." = not published) count as missing.
 */
final class KbaRow
{
    /**
     * @param array<array-key, mixed> $attributes
     *
     * @return array{ags: string, municipality: string, period: string, share: float}|null
     */
    public static function parse(array $attributes): ?array
    {
        $sign = $attributes['ZS_Pkw_Elektro_Anteil'] ?? null;
        $share = $attributes['Pkw_Elektro_Anteil'] ?? null;
        $period = $attributes['Berichtszeitpunkt'] ?? null;
        $ags = $attributes['AGS'] ?? null;
        $municipality = $attributes['Gemeinde'] ?? null;
        $match = [];
        if (
            is_string($sign) && '' !== trim($sign)
            || !is_int($share) && !is_float($share)
            || !is_string($period)
            || 1 !== preg_match('/^(\d{4})\.(\d{2})$/', $period, $match)
            || !is_string($ags)
        ) {
            return null;
        }

        return [
            'ags' => $ags,
            'municipality' => is_string($municipality) ? $municipality : '',
            'period' => $match[1] . '-' . $match[2],
            'share' => (float) $share,
        ];
    }
}
