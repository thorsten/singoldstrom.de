<?php

declare(strict_types=1);

namespace App\Consumption;

use ZipArchive;

/**
 * Reads xl/sharedStrings.xml of an .xlsx; plain and rich text items are flattened to one string each.
 */
final class XlsxSharedStrings
{
    /**
     * @return list<string>
     */
    public static function read(ZipArchive $zip): array
    {
        if (false === $zip->locateName('xl/sharedStrings.xml')) {
            return [];
        }
        $strings = [];
        foreach (XlsxXml::children(XlsxXml::load($zip, 'xl/sharedStrings.xml'))->si as $item) {
            $text = (string) XlsxXml::children($item)->t;
            foreach (XlsxXml::children($item)->r as $run) {
                $text .= (string) XlsxXml::children($run)->t;
            }
            $strings[] = trim($text);
        }

        return $strings;
    }
}
