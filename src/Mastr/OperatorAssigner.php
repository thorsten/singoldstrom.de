<?php

declare(strict_types=1);

namespace App\Mastr;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Replaces the default operator (natural person) of every extracted unit by what the register says about it:
 * organisation with company name, or natural person without any name. Excluded operators
 * (app.mastr.excluded_operators: organisations whose company name contains names of persons) are treated like
 * natural persons, so their name is never stored.
 */
final readonly class OperatorAssigner
{
    /**
     * @param list<string> $excludedOperators MaStR numbers of operators (app.mastr.excluded_operators)
     */
    public function __construct(
        private OperatorDirectory $operators,
        #[Autowire('%app.mastr.excluded_operators%')]
        private array $excludedOperators = [],
    ) {}

    /**
     * @param array<string, string> $catalog
     */
    public function assign(string $directory, array $catalog, ExtractResult $result): void
    {
        $found = $this->operators->lookup($directory, $catalog, array_values(array_unique($result->operatorNumbers)));
        $excluded = array_flip($this->excludedOperators);
        foreach ($found as $number => $operator) {
            $result->increment(match (true) {
                array_key_exists($number, $excluded) => 'operatorsExcluded',
                $operator['naturalPerson'] => 'operatorsPersonOrUnknown',
                default => 'operatorsOrganisation',
            });
        }
        $operatorOf = static function (string $unit) use ($result, $found, $excluded): Operator {
            $number = $result->operatorNumbers[$unit] ?? '';
            $entry = $found[$number] ?? null;

            return null === $entry || $entry['naturalPerson'] || array_key_exists($number, $excluded)
                ? new Operator()
                : new Operator(true, $entry['name']);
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
