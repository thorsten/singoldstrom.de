<?php

declare(strict_types=1);

namespace App\Mastr;

use App\Enum\EnergyCarrier;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Generation units of the municipality that are neither solar nor hydropower: biomass, combustion (combined heat and
 * power), wind and geothermal. Coordinates only from the configured capacity on.
 */
final readonly class GenerationUnitExtractor
{
    /**
     * File prefix => [element, carrier when the unit names none we know].
     */
    private const array FILES = [
        'EinheitenBiomasse' => ['EinheitBiomasse', EnergyCarrier::Biomass],
        'EinheitenVerbrennung' => ['EinheitVerbrennung', EnergyCarrier::Other],
        'EinheitenWind' => ['EinheitWind', EnergyCarrier::Wind],
        'EinheitenGeothermieGrubengasDruckentspannung' => [
            'EinheitGeothermieGrubengasDruckentspannung',
            EnergyCarrier::Other,
        ],
    ];

    public function __construct(
        private MunicipalityFilter $filter,
        #[Autowire('%app.mastr.min_kwp_for_coordinates%')]
        private float $minKwForCoordinates,
    ) {}

    public function extract(string $directory, CatalogMapper $mapper, ExtractResult $result): void
    {
        foreach (self::FILES as $prefix => [$element, $fallback]) {
            foreach (XmlElementStream::files($directory, $prefix) as $file) {
                foreach (XmlElementStream::read($file, $element, $this->filter->mightMatch(...)) as $fields) {
                    if (!array_key_exists('EinheitMastrNummer', $fields) || !$this->filter->matches($fields)) {
                        continue;
                    }
                    $result->generationUnits[] = $this->record($fields, $mapper, $fallback);
                    $result->rememberOperator($fields);
                    $result->increment('generationMatched');
                }
            }
        }
    }

    /**
     * @param array<string, string> $fields
     */
    private function record(array $fields, CatalogMapper $mapper, EnergyCarrier $fallback): GenerationUnitRecord
    {
        $carrier = $mapper->carrier($fields['Energietraeger'] ?? null);
        $grossKw = XmlElementStream::float($fields, 'Bruttoleistung') ?? 0.0;
        $withCoordinates = $grossKw >= $this->minKwForCoordinates;

        return new GenerationUnitRecord(
            mastrNumber: $fields['EinheitMastrNummer'],
            carrier: EnergyCarrier::Other === $carrier ? $fallback : $carrier,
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
    }
}
