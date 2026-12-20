<?php

declare(strict_types=1);

namespace App\Mastr;

/**
 * Replaces the default operator (natural person) of every extracted unit by what the register says about it:
 * organisation with company name, or natural person without any name.
 */
final readonly class OperatorAssigner
{
    public function __construct(
        private OperatorDirectory $operators,
    ) {}

    /**
     * @param array<string, string> $catalog
     */
    public function assign(string $directory, array $catalog, ExtractResult $result): void
    {
        $found = $this->operators->lookup($directory, $catalog, array_values(array_unique($result->operatorNumbers)));
        foreach ($found as $operator) {
            $result->increment($operator['naturalPerson'] ? 'operatorsPersonOrUnknown' : 'operatorsOrganisation');
        }
        $operatorOf = static function (string $unit) use ($result, $found): Operator {
            $entry = $found[$result->operatorNumbers[$unit] ?? ''] ?? null;

            return null === $entry || $entry['naturalPerson'] ? new Operator() : new Operator(true, $entry['name']);
        };

        $result->pvUnits = array_map(
            static fn(PvUnitRecord $unit): PvUnitRecord => $unit->withOperator($operatorOf($unit->mastrNumber)),
            $result->pvUnits,
        );
        $result->storageUnits = array_map(
            static fn(
                StorageUnitRecord $unit,
            ): StorageUnitRecord => $unit->withOperator($operatorOf($unit->mastrNumber)),
            $result->storageUnits,
        );
        $result->hydroUnits = array_map(
            static fn(HydroUnitRecord $unit): HydroUnitRecord => $unit->withOperator($operatorOf($unit->mastrNumber)),
            $result->hydroUnits,
        );
        $result->generationUnits = array_map(
            static fn(
                GenerationUnitRecord $unit,
            ): GenerationUnitRecord => $unit->withOperator($operatorOf($unit->mastrNumber)),
            $result->generationUnits,
        );
        // Operator numbers never leave the extractor
        $result->operatorNumbers = [];
    }
}
