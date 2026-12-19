<?php

declare(strict_types=1);

namespace App\Mastr;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Battery storage units of the municipality plus their usable capacity, which lives in a
 * separate file (AnlagenStromSpeicher) linked via the SpeMastrNummer.
 */
final readonly class StorageExtractor
{
    public function __construct(
        private DistrictResolver $districtResolver,
        private MunicipalityFilter $filter,
        private StorageCapacities $capacities,
        #[Autowire('%app.mastr.min_kwp_for_coordinates%')]
        private float $minKwForCoordinates,
    ) {}

    /**
     * @param array<string, string> $locationToPv
     */
    public function extract(string $directory, CatalogMapper $mapper, ExtractResult $result, array $locationToPv): void
    {
        /** @var array<string, array<string, string>> $units */
        $units = [];
        foreach (XmlElementStream::files($directory, 'EinheitenStromSpeicher') as $file) {
            foreach (XmlElementStream::read($file, 'EinheitStromSpeicher', $this->filter->mightMatch(...)) as $fields) {
                $result->increment('storageScanned');
                if (array_key_exists('EinheitMastrNummer', $fields) && $this->filter->matches($fields)) {
                    $units[$fields['EinheitMastrNummer']] = $fields;
                }
            }
        }

        $capacities = $this->capacities->read(
            $directory,
            array_filter(array_map(static fn(array $fields): ?string => $fields['SpeMastrNummer'] ?? null, $units)),
        );

        foreach ($units as $number => $fields) {
            $capacity = $capacities[$fields['SpeMastrNummer'] ?? ''] ?? null;
            if (null === $capacity) {
                $result->increment('storageWithoutCapacity');
            }
            $location = $fields['LokationMaStRNummer'] ?? '';
            $powerKw = XmlElementStream::float($fields, 'Bruttoleistung') ?? 0.0;
            $withCoordinates = $powerKw >= $this->minKwForCoordinates;

            $result->storageUnits[] = new StorageUnitRecord(
                mastrNumber: $number,
                usableKwh: $capacity ?? 0.0,
                powerKw: $powerKw,
                commissionedAt: XmlElementStream::date($fields['Inbetriebnahmedatum'] ?? null),
                decommissionedAt: XmlElementStream::date($fields['DatumEndgueltigeStilllegung'] ?? null),
                status: $mapper->status($fields['EinheitBetriebsstatus'] ?? null),
                postalCode: $fields['Postleitzahl'] ?? '',
                city: $fields['Ort'] ?? '',
                district: $this->districtResolver->resolve($fields['Ort'] ?? null),
                linkedPvUnitNumber: $locationToPv[$location] ?? null,
                latitude: $withCoordinates ? XmlElementStream::float($fields, 'Breitengrad') : null,
                longitude: $withCoordinates ? XmlElementStream::float($fields, 'Laengengrad') : null,
            );
            $result->rememberOperator($fields);
            $result->increment('storageMatched');
        }
    }
}
