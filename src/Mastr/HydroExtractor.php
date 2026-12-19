<?php

declare(strict_types=1);

namespace App\Mastr;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hydropower units of the municipality (EinheitenWasser*.xml). Coordinates only from the configured capacity on.
 */
final readonly class HydroExtractor
{
    public function __construct(
        private MunicipalityFilter $filter,
        #[Autowire('%app.mastr.min_kwp_for_coordinates%')]
        private float $minKwForCoordinates,
    ) {}

    public function extract(string $directory, CatalogMapper $mapper, ExtractResult $result): void
    {
        foreach (XmlElementStream::files($directory, 'EinheitenWasser') as $file) {
            foreach (XmlElementStream::read($file, 'EinheitWasser', $this->filter->mightMatch(...)) as $fields) {
                if (!array_key_exists('EinheitMastrNummer', $fields) || !$this->filter->matches($fields)) {
                    continue;
                }
                $grossKw = XmlElementStream::float($fields, 'Bruttoleistung') ?? 0.0;
                $withCoordinates = $grossKw >= $this->minKwForCoordinates;
                $result->hydroUnits[] = new HydroUnitRecord(
                    mastrNumber: $fields['EinheitMastrNummer'],
                    grossKw: $grossKw,
                    netKw: XmlElementStream::float($fields, 'Nettonennleistung') ?? 0.0,
                    commissionedAt: XmlElementStream::date($fields['Inbetriebnahmedatum'] ?? null),
                    decommissionedAt: XmlElementStream::date($fields['DatumEndgueltigeStilllegung'] ?? null),
                    status: $mapper->status($fields['EinheitBetriebsstatus'] ?? null),
                    postalCode: $fields['Postleitzahl'] ?? '',
                    city: $fields['Ort'] ?? '',
                    latitude: $withCoordinates ? XmlElementStream::float($fields, 'Breitengrad') : null,
                    longitude: $withCoordinates ? XmlElementStream::float($fields, 'Laengengrad') : null,
                );
                $result->rememberOperator($fields);
                $result->increment('hydroMatched');
            }
        }
    }
}
