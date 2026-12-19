<?php

declare(strict_types=1);

namespace App\Mastr;

/**
 * Usable capacity of storage plants (AnlagenStromSpeicher_*.xml), linked to the units via the SpeMastrNummer.
 */
final readonly class StorageCapacities
{
    /**
     * @param array<string, string> $plantNumbers unit number => plant number
     *
     * @return array<string, float> plant number => usable capacity in kWh
     */
    public function read(string $directory, array $plantNumbers): array
    {
        if ([] === $plantNumbers) {
            return [];
        }

        $wanted = array_flip($plantNumbers);
        $prefilter = static function (string $xml) use ($wanted): bool {
            $match = [];

            return (
                1 === preg_match('/<MaStRNummer>([^<]+)<\/MaStRNummer>/', $xml, $match)
                && array_key_exists($match[1], $wanted)
            );
        };

        $capacities = [];
        foreach (XmlElementStream::files($directory, 'AnlagenStromSpeicher') as $file) {
            foreach (XmlElementStream::read($file, 'AnlageStromSpeicher', $prefilter) as $fields) {
                $capacity = XmlElementStream::float($fields, 'NutzbareSpeicherkapazitaet');
                if (array_key_exists('MaStRNummer', $fields) && null !== $capacity) {
                    $capacities[$fields['MaStRNummer']] = $capacity;
                }
            }
        }

        return $capacities;
    }
}
