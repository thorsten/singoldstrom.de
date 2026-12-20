<?php

declare(strict_types=1);

namespace App\Mastr;

use Generator;

/**
 * Part of the MaStR extract: sums the operating solar capacity per comparison area (app.comparison.areas). Unlike the
 * town's own units there is no fallback to the postal code: all areas are counted the same way, by
 * Gemeindeschlüssel only.
 */
final readonly class ComparisonCounter
{
    public function __construct(
        private ComparisonAreas $areas,
    ) {}

    /**
     * Every configured area appears in the result, also with zero units.
     */
    public function start(ExtractResult $result): void
    {
        foreach ($this->areas->keys() as $key) {
            $result->comparison[$key] = ['kwp' => 0.0, 'units' => 0];
        }
    }

    /**
     * Streams the solar units of one export file that may belong to the town itself, and on the way counts every
     * unit of a comparison area. Units let through for the comparison only are not handed on: they get no statistics
     * and never leave the extract.
     *
     * @return Generator<int, array<string, string>>
     */
    public function solarUnits(
        string $file,
        MunicipalityFilter $filter,
        CatalogMapper $mapper,
        ExtractResult $result,
    ): Generator {
        // The stream yields right after the prefilter ran, so $own belongs to the element at hand
        $own = false;
        $prefilter = function (string $xml) use (&$own, $filter): bool {
            $own = $filter->mightMatch($xml);

            return $own || $this->areas->mightMatch($xml);
        };
        foreach (XmlElementStream::read($file, 'EinheitSolar', $prefilter) as $fields) {
            $this->count($fields, $mapper, $result);
            if ($own) {
                yield $fields;
            }
        }
    }

    /**
     * Adds an operating unit to every area its Gemeindeschlüssel belongs to.
     *
     * @param array<string, string> $fields
     */
    private function count(array $fields, CatalogMapper $mapper, ExtractResult $result): void
    {
        $areas = $this->areas->matching($fields['Gemeindeschluessel'] ?? null);
        if ([] === $areas || !$mapper->status($fields['EinheitBetriebsstatus'] ?? null)->counts()) {
            return;
        }
        $kwp = XmlElementStream::float($fields, 'Bruttoleistung') ?? 0.0;
        foreach ($areas as $key) {
            $result->addToComparison($key, $kwp);
        }
    }
}
