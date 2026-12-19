<?php

declare(strict_types=1);

namespace App\Export;

/**
 * RFC 4180: comma, CRLF, fields with comma, quote or line break quoted, quotes doubled. Decimal point, no exponent,
 * booleans as 1/0, null as empty field. UTF-8 without BOM.
 */
final class CsvWriter
{
    /**
     * @param list<string> $header
     * @param list<list<string|int|float|bool|null>> $rows
     */
    public static function write(array $header, array $rows): string
    {
        $lines = [self::line($header)];
        foreach ($rows as $row) {
            $lines[] = self::line($row);
        }

        return implode("\r\n", $lines) . "\r\n";
    }

    /**
     * @param list<string|int|float|bool|null> $fields
     */
    private static function line(array $fields): string
    {
        return implode(',', array_map(self::field(...), $fields));
    }

    private static function field(string|int|float|bool|null $value): string
    {
        $text = match (true) {
            null === $value => '',
            is_bool($value) => $value ? '1' : '0',
            is_float($value) => self::float($value),
            default => (string) $value,
        };

        return 1 === preg_match('/[",\r\n]/', $text) ? '"' . str_replace('"', '""', $text) . '"' : $text;
    }

    private static function float(float $value): string
    {
        $text = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');

        return '-0' === $text ? '0' : $text;
    }
}
