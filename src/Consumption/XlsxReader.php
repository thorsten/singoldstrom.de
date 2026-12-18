<?php

declare(strict_types=1);

namespace App\Consumption;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Minimal .xlsx reader: returns the cell values of named sheets as reference (e.g. "C5") => string. Dev-time only.
 */
final class XlsxReader
{
    private const string PACKAGE_RELATIONSHIPS = 'http://schemas.openxmlformats.org/package/2006/relationships';
    private const string RELATIONSHIPS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @param list<string> $sheetNames
     *
     * @return array<string, array<string, ?string>> sheet name => cell reference => value
     */
    public function read(string $path, array $sheetNames): array
    {
        $zip = new ZipArchive();
        if (!is_file($path) || true !== $zip->open($path)) {
            throw new RuntimeException('Cannot open ' . $path);
        }

        $strings = XlsxSharedStrings::read($zip);
        $paths = $this->sheetPaths($zip);
        $sheets = [];
        foreach ($sheetNames as $name) {
            $sheetPath = $paths[$name] ?? throw new RuntimeException(sprintf('Sheet %s not found in %s', $name, $path));
            $sheets[$name] = $this->cells(XlsxXml::load($zip, $sheetPath), $strings);
        }
        $zip->close();

        return $sheets;
    }

    /**
     * @param list<string> $strings
     *
     * @return array<string, ?string>
     */
    private function cells(SimpleXMLElement $sheet, array $strings): array
    {
        $cells = [];
        foreach (XlsxXml::children(XlsxXml::children($sheet)->sheetData)->row as $row) {
            foreach (XlsxXml::children($row)->c as $cell) {
                $cells[XlsxXml::attribute($cell, 'r')] = $this->cellValue($cell, $strings);
            }
        }

        return $cells;
    }

    /**
     * @param list<string> $strings
     */
    private function cellValue(SimpleXMLElement $cell, array $strings): ?string
    {
        $main = XlsxXml::children($cell);
        $value = (string) $main->v;

        return match (XlsxXml::attribute($cell, 't')) {
            'inlineStr' => trim((string) XlsxXml::children($main->is)->t),
            's' => $strings[(int) $value] ?? null,
            default => '' === $value ? null : $value,
        };
    }

    /**
     * @return array<string, string> sheet name => path inside the zip
     */
    private function sheetPaths(ZipArchive $zip): array
    {
        $targets = [];
        $relationships = XlsxXml::children(
            XlsxXml::load($zip, 'xl/_rels/workbook.xml.rels'),
            self::PACKAGE_RELATIONSHIPS,
        );
        foreach ($relationships as $relationship) {
            $targets[XlsxXml::attribute($relationship, 'Id')] =
                'xl/' . ltrim(XlsxXml::attribute($relationship, 'Target'), '/');
        }

        $paths = [];
        $workbook = XlsxXml::children(XlsxXml::load($zip, 'xl/workbook.xml'));
        foreach (XlsxXml::children($workbook->sheets)->sheet as $sheet) {
            $target = $targets[XlsxXml::attribute($sheet, 'id', self::RELATIONSHIPS)] ?? '';
            $paths[XlsxXml::attribute($sheet, 'name')] = str_replace('xl/xl/', 'xl/', $target);
        }

        return $paths;
    }
}
