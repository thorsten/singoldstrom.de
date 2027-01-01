<?php

declare(strict_types=1);

namespace App\Mastr;

/**
 * Output of app:mastr:extract (written as JSON and posted to the import endpoint).
 */
final class ExtractResult
{
    /** @var list<PvUnitRecord> */
    public array $pvUnits = [];

    /** @var list<StorageUnitRecord> */
    public array $storageUnits = [];

    /** @var list<HydroUnitRecord> */
    public array $hydroUnits = [];

    /** @var list<GenerationUnitRecord> */
    public array $generationUnits = [];

    /**
     * Units whose energy carrier is neither renewable nor fossil by the config: unit number => carrier as the register
     * names it. They never count as renewable; app:mastr:extract prints them.
     *
     * @var array<string, string>
     */
    public array $unclassifiedCarriers = [];

    /**
     * Comparison "kWp per inhabitant": area key (app.comparison.areas) => gross capacity and number of the operating
     * solar units. Sums only; no unit of another municipality is kept.
     *
     * @var array<string, array{kwp: float, units: int}>
     */
    public array $comparison = [];

    /**
     * Internal while extracting, never serialised: unit number => operator MaStR number.
     *
     * @var array<string, string>
     */
    public array $operatorNumbers = [];

    /** @var array<string, int|float|string> */
    public array $stats = [
        'solarScanned' => 0,
        'solarMatchedByKey' => 0,
        'solarMatchedByPostalCodeOnly' => 0,
        'solarPostalCodeWithOtherKey' => 0,
        'solarOther' => 0,
        'storageScanned' => 0,
        'storageMatched' => 0,
        'storageWithoutCapacity' => 0,
        'municipalUnits' => 0,
        'municipalOperatorIsPerson' => 0,
        'municipalOperatorUnknown' => 0,
        'hydroMatched' => 0,
        'generationMatched' => 0,
        'generationCarrierUnclassified' => 0,
        'operatorsOrganisation' => 0,
        'operatorsPersonOrUnknown' => 0,
        'operatorsExcluded' => 0,
    ];

    /**
     * @param array<string, string> $fields unit fields from the export
     */
    public function rememberOperator(array $fields): void
    {
        $unit = $fields['EinheitMastrNummer'] ?? '';
        $operator = $fields['AnlagenbetreiberMastrNummer'] ?? '';
        if ('' !== $unit && '' !== $operator) {
            $this->operatorNumbers[$unit] = $operator;
        }
    }

    public function addToComparison(string $areaKey, float $kwp): void
    {
        $current = $this->comparison[$areaKey] ?? ['kwp' => 0.0, 'units' => 0];
        $this->comparison[$areaKey] = ['kwp' => $current['kwp'] + $kwp, 'units' => $current['units'] + 1];
    }

    public function increment(string $key, int $by = 1): void
    {
        $current = $this->stats[$key] ?? 0;
        $this->stats[$key] = (is_int($current) ? $current : 0) + $by;
    }

    /**
     * @param array<string, mixed> $meta
     *
     * @return array{meta: array<string, mixed>, pvUnits: list<array<string, scalar|null>>, storageUnits: list<array<string, scalar|null>>, hydroUnits: list<array<string, scalar|null>>, generationUnits: list<array<string, scalar|null>>, comparison: list<array{key: string, kwp: float, units: int}>}
     */
    public function toArray(array $meta): array
    {
        return [
            'meta' => [...$meta, 'stats' => $this->stats],
            'pvUnits' => array_map(static fn(PvUnitRecord $unit): array => $unit->toArray(), $this->pvUnits),
            'storageUnits' => array_map(
                static fn(StorageUnitRecord $unit): array => $unit->toArray(),
                $this->storageUnits,
            ),
            'hydroUnits' => array_map(static fn(HydroUnitRecord $unit): array => $unit->toArray(), $this->hydroUnits),
            'generationUnits' => array_map(
                static fn(GenerationUnitRecord $unit): array => $unit->toArray(),
                $this->generationUnits,
            ),
            'comparison' => array_map(
                static fn(string $key, array $sum): array => [
                    'key' => $key,
                    'kwp' => round($sum['kwp'], 1),
                    'units' => $sum['units'],
                ],
                array_map(strval(...), array_keys($this->comparison)),
                array_values($this->comparison),
            ),
        ];
    }
}
