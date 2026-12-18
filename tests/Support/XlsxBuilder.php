<?php

declare(strict_types=1);

namespace App\Tests\Support;

use ZipArchive;

/**
 * Writes a minimal .xlsx with the layout of the BDEW profile file: per sheet, row 4 has the day type labels
 * (inline strings) from column C, rows 5–100 the 96 values. value(month, dayTypeIndex, slot) fills the cells.
 */
final class XlsxBuilder
{
    /**
     * @param array<string, callable(int, int, int): float> $sheets sheet name => value(month 1–12, day type 0–2, slot 0–95)
     */
    public static function write(string $path, array $sheets): void
    {
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $sheetEntries = '';
        $relEntries = '';
        $index = 1;
        foreach ($sheets as $name => $value) {
            $sheetEntries .= sprintf('<sheet name="%s" sheetId="%d" r:id="rId%d"/>', $name, $index, $index);
            $relEntries .= sprintf(
                '<Relationship Id="rId%d" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet%d.xml"/>',
                $index,
                $index,
            );
            $zip->addFromString(sprintf('xl/worksheets/sheet%d.xml', $index), self::sheet($value));
            ++$index;
        }

        $zip->addFromString(
            'xl/workbook.xml',
            '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
            . $sheetEntries
            . '</sheets></workbook>',
        );
        $zip->addFromString(
            'xl/_rels/workbook.xml.rels',
            '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $relEntries
            . '</Relationships>',
        );
        $zip->close();
    }

    /**
     * @param callable(int, int, int): float $value
     */
    private static function sheet(callable $value): string
    {
        $labels = ['SA', 'FT', 'WT'];
        $rows = '<row r="4"><c r="B4" t="inlineStr"><is><t>[kWh]</t></is></c>';
        for ($column = 0; $column < 36; ++$column) {
            $rows .= sprintf(
                '<c r="%s4" t="inlineStr"><is><t>%s</t></is></c>',
                self::letter($column + 2),
                $labels[$column % 3],
            );
        }
        $rows .= '</row>';

        for ($slot = 0; $slot < 96; ++$slot) {
            $row = $slot + 5;
            $rows .= sprintf('<row r="%d">', $row);
            for ($column = 0; $column < 36; ++$column) {
                $rows .= sprintf(
                    '<c r="%s%d"><v>%s</v></c>',
                    self::letter($column + 2),
                    $row,
                    $value(intdiv($column, 3) + 1, $column % 3, $slot),
                );
            }
            $rows .= '</row>';
        }

        return (
            '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            . $rows
            . '</sheetData></worksheet>'
        );
    }

    /** 0 = A, 25 = Z, 26 = AA */
    private static function letter(int $index): string
    {
        $letters = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $letters = chr(65 + (($n - 1) % 26)) . $letters;
        }

        return $letters;
    }
}
