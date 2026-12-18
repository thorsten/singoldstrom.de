<?php

declare(strict_types=1);

namespace App\Consumption;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * SimpleXML helpers for .xlsx parts: null-safe namespaced children and attributes, and loading a zip entry.
 */
final class XlsxXml
{
    public const string MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    public static function children(SimpleXMLElement $element, string $namespace = self::MAIN): SimpleXMLElement
    {
        return $element->children($namespace) ?? throw new RuntimeException('Unexpected XML structure');
    }

    public static function attribute(SimpleXMLElement $element, string $name, ?string $namespace = null): string
    {
        $attributes = $element->attributes($namespace);

        return null === $attributes ? '' : (string) $attributes[$name];
    }

    public static function load(ZipArchive $zip, string $name): SimpleXMLElement
    {
        $content = $zip->getFromName($name);
        $xml = false === $content ? false : simplexml_load_string($content);
        if (false === $xml) {
            throw new RuntimeException('Cannot read ' . $name);
        }

        return $xml;
    }
}
