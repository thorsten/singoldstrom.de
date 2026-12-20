<?php

declare(strict_types=1);

namespace App\Hydro;

use DateTimeImmutable;
use RuntimeException;

/**
 * Daily mean discharge from a download of the Gewässerkundlicher Dienst Bayern (semicolon-separated, metadata lines
 * before the header). Expects UTF-8: the download itself is ISO 8859-1 and is converted by the caller.
 */
final readonly class GkdDailyParser
{
    private const string MEAN_HEADER = 'Mittelwert';
    private const string NUMBER = '/^-?(\d{1,3}(\.\d{3})+|\d+)(,\d+)?$|^-?\d+\.\d+$/';

    /**
     * @return array<string, float> Y-m-d => m³/s
     */
    public function parse(string $content): array
    {
        $column = 1;
        $daily = [];
        $lines = preg_split('/\R/', $content);
        foreach (false === $lines ? [] : $lines as $line) {
            $cells = array_map(trim(...), explode(';', $line));
            if ('Datum' === $cells[0]) {
                $found = array_search(self::MEAN_HEADER, $cells, true);
                $column = is_int($found) ? $found : 1;
                continue;
            }
            $date = self::date($cells[0]);
            $value = $cells[$column] ?? '';
            if (null === $date || 1 !== preg_match(self::NUMBER, $value)) {
                continue;
            }
            $daily[$date] = str_contains($value, ',')
                ? (float) str_replace(['.', ','], ['', '.'], $value)
                : (float) $value;
        }
        if ([] === $daily) {
            throw new RuntimeException('GKD file has no daily values');
        }

        return $daily;
    }

    private static function date(string $cell): ?string
    {
        foreach (['!d.m.Y', '!Y-m-d'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, substr($cell, 0, 10));
            if (false !== $date && $date->format(substr($format, 1)) === substr($cell, 0, 10)) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }
}
