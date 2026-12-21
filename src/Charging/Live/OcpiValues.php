<?php

declare(strict_types=1);

namespace App\Charging\Live;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

/** Reads single values of an OCPI answer defensively: wrong types become empty or null */
final class OcpiValues
{
    /** @return array<array-key, mixed> */
    public static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /** @return list<array<array-key, mixed>> */
    public static function maps(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }

    /** @return ?array{float, float} latitude, longitude */
    public static function position(mixed $coordinates): ?array
    {
        $latitude = self::map($coordinates)['latitude'] ?? null;
        $longitude = self::map($coordinates)['longitude'] ?? null;

        return is_numeric($latitude) && is_numeric($longitude) ? [(float) $latitude, (float) $longitude] : null;
    }

    public static function text(mixed $value): string
    {
        return is_string($value) || is_int($value) ? (string) $value : '';
    }

    public static function maxPowerKw(mixed $connectors): ?float
    {
        if (!is_array($connectors)) {
            return null;
        }
        $watts = array_filter(
            array_map(static fn(mixed $c): mixed => is_array($c)
                ? $c['max_electric_power'] ?? null
                : null, $connectors),
            is_numeric(...),
        );

        return [] === $watts ? null : max(array_map(floatval(...), $watts)) / 1000;
    }

    public static function time(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || '' === $value) {
            return null;
        }
        try {
            return new DateTimeImmutable($value)->setTimezone(new DateTimeZone('UTC'));
        } catch (Exception) {
            return null;
        }
    }
}
