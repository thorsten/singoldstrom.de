<?php

declare(strict_types=1);

namespace App\Mastr;

/**
 * Reads market actors (Marktakteure_*.xml) for a given set of MaStR numbers. Names of natural persons are never
 * returned. A missing or unresolvable person type counts as natural person, so nothing personal slips through.
 */
final readonly class OperatorDirectory
{
    /**
     * @param array<string, string> $catalog catalog id => value (Katalogwerte.xml)
     * @param list<string> $numbers MaStR numbers of the wanted market actors
     *
     * @return array<string, array{name: string, naturalPerson: bool}>
     */
    public function lookup(string $directory, array $catalog, array $numbers): array
    {
        if ([] === $numbers) {
            return [];
        }

        $wanted = array_flip($numbers);
        $prefilter = static function (string $xml) use ($wanted): bool {
            $match = [];

            return (
                1 === preg_match('/<(?:Marktakteur)?MastrNummer>([^<]+)</', $xml, $match)
                && array_key_exists($match[1], $wanted)
            );
        };

        $result = [];
        foreach (XmlElementStream::files($directory, 'Marktakteure') as $file) {
            foreach (XmlElementStream::read($file, 'Marktakteur', $prefilter) as $fields) {
                $number = $fields['MastrNummer'] ?? $fields['MarktakteurMastrNummer'] ?? '';
                if (!array_key_exists($number, $wanted)) {
                    continue;
                }

                $natural = self::isNaturalPerson($catalog, $fields['Personenart'] ?? '');
                $result[$number] = [
                    'name' => $natural ? '' : trim($fields['Firmenname'] ?? ''),
                    'naturalPerson' => $natural,
                ];
            }
        }

        return $result;
    }

    /**
     * Configured operators that the register lists as organisations. Natural persons and unknown numbers are
     * dropped and counted, so no unit of a private person ever keeps its name.
     *
     * @param array<string, string> $catalog
     * @param list<string> $numbers
     *
     * @return array<string, true>
     */
    public function confirmOrganisations(
        string $directory,
        array $catalog,
        array $numbers,
        ExtractResult $result,
    ): array {
        $found = $this->lookup($directory, $catalog, $numbers);
        $confirmed = [];
        foreach ($numbers as $number) {
            $operator = $found[$number] ?? null;
            if (null === $operator) {
                $result->increment('municipalOperatorUnknown');
            } elseif ($operator['naturalPerson']) {
                $result->increment('municipalOperatorIsPerson');
            } else {
                $confirmed[$number] = true;
            }
        }

        return $confirmed;
    }

    /**
     * Only an organisation without personal reference counts (catalog „Organisation (Unternehmen, …)“). Natural persons,
     * „… mit Personenbezug“, unknown labels and unresolved catalog ids count as natural person (see docs/DECISIONS.md).
     *
     * @param array<string, string> $catalog
     */
    private static function isNaturalPerson(array $catalog, string $type): bool
    {
        $label = $catalog[$type] ?? (ctype_digit($type) ? '' : $type);
        $label = mb_strtolower(trim($label));

        return (
            !str_contains($label, 'organisation')
            || str_contains($label, 'natürlich')
            || str_contains($label, 'personenbezug')
        );
    }
}
