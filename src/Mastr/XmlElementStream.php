<?php

declare(strict_types=1);

namespace App\Mastr;

use DateTimeImmutable;
use DateTimeZone;
use Generator;
use RuntimeException;
use SimpleXMLElement;
use XMLReader;
use ZipArchive;

/**
 * Streams elements of a (possibly multi-GB, UTF-16) MaStR XML file one by one
 * and returns each as a flat map of child element name to trimmed text.
 */
final class XmlElementStream
{
    /**
     * @param (callable(string): bool)|null $prefilter cheap check on the raw XML before parsing
     *
     * @return Generator<int, array<string, string>>
     */
    public static function read(string $file, string $element, ?callable $prefilter = null): Generator
    {
        $reader = XMLReader::open(
            InvalidCharacterFilter::path($file),
            null,
            LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE,
        );
        if (!$reader instanceof XMLReader) {
            throw new RuntimeException(sprintf('Cannot open %s', $file));
        }

        try {
            // Jump to the first element of the wanted type
            while ($reader->read() && !(XMLReader::ELEMENT === $reader->nodeType && $element === $reader->localName)) {
            }

            while (XMLReader::ELEMENT === $reader->nodeType && $element === $reader->localName) {
                $xml = $reader->readOuterXml();
                if (null === $prefilter || $prefilter($xml)) {
                    yield self::fields($xml);
                }

                if (!$reader->next($element)) {
                    break;
                }
            }
        } finally {
            $reader->close();
        }
    }

    /**
     * @return array<string, string>
     */
    private static function fields(string $xml): array
    {
        $node = simplexml_load_string($xml);
        $children = $node instanceof SimpleXMLElement ? $node->children() : null;
        if (null === $children) {
            return [];
        }

        $fields = [];
        foreach ($children as $name => $child) {
            $value = trim((string) $child);
            if ('' !== $value) {
                $fields[$name] = $value;
            }
        }

        return $fields;
    }

    /**
     * @param array<string, string> $fields
     */
    public static function float(array $fields, string $name): ?float
    {
        $value = $fields[$name] ?? null;

        return null !== $value && is_numeric($value) ? (float) $value : null;
    }

    public static function date(?string $value): ?DateTimeImmutable
    {
        if (null === $value) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10), new DateTimeZone('UTC'));

        return false === $date ? null : $date;
    }

    /**
     * Files of one kind, e.g. EinheitenSolar_1.xml … EinheitenSolar_42.xml, in natural order.
     * The source is either a directory with unpacked files or the export ZIP itself (read via zip://,
     * so the multi-GB XML files never have to be unpacked).
     *
     * @return list<string>
     */
    public static function files(string $source, string $prefix): array
    {
        $pattern = '/^' . preg_quote($prefix, '/') . '(_\d+)?\.xml$/';
        $files = str_ends_with(strtolower($source), '.zip') && is_file($source)
            ? self::zipEntries($source)
            : self::directoryEntries($source);

        $files = array_values(array_filter(
            $files,
            static fn(string $file): bool => 1 === preg_match($pattern, basename(str_replace('#', '/', $file))),
        ));
        natsort($files);

        return array_values($files);
    }

    /**
     * @return list<string>
     */
    private static function directoryEntries(string $directory): array
    {
        $files = glob(rtrim($directory, '/') . '/*.xml');

        return false === $files ? [] : $files;
    }

    /**
     * @return list<string>
     */
    private static function zipEntries(string $zipFile): array
    {
        $zip = new ZipArchive();
        if (true !== $zip->open($zipFile, ZipArchive::RDONLY)) {
            throw new RuntimeException(sprintf('Cannot open %s', $zipFile));
        }

        $path = (string) realpath($zipFile);
        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (false !== $name && str_ends_with($name, '.xml')) {
                $entries[] = 'zip://' . $path . '#' . $name;
            }
        }
        $zip->close();

        return $entries;
    }
}
