<?php

declare(strict_types=1);

namespace App\Mastr;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Streams the MaStR full export (ZIP or unpacked directory) and keeps solar, storage, hydropower and other generation
 * units (biomass, combustion, wind, geothermal) of one municipality.
 *
 * Files used: Katalogwerte.xml, EinheitenSolar_*.xml, EinheitenStromSpeicher_*.xml, AnlagenStromSpeicher_*.xml,
 * EinheitenWasser.xml, EinheitenBiomasse.xml, EinheitenVerbrennung.xml, EinheitenWind.xml,
 * EinheitenGeothermieGrubengasDruckentspannung.xml and Marktakteure_*.xml (operator type; company names only for organisations).
 * Personal data (names of natural persons, operator numbers, unit names, streets) is never copied into the result;
 * unit names only for confirmed municipal operators. For the areas of the comparison (neighbouring municipalities,
 * the district) only the sum of the operating solar capacity is counted.
 */
final readonly class MastrExtractor
{
    /**
     * @param list<string> $municipalOperators MaStR numbers of municipal operators (app.mastr.municipal_operators)
     */
    public function __construct(
        private CatalogMapper $catalogMapper,
        private MunicipalityFilter $filter,
        private StorageExtractor $storageExtractor,
        private PvUnitRecordFactory $recordFactory,
        private OperatorDirectory $operators,
        private HydroExtractor $hydroExtractor,
        private OperatorAssigner $operatorAssigner,
        private GenerationUnitExtractor $generationExtractor,
        private ComparisonCounter $comparison,
        #[Autowire('%app.mastr.municipal_operators%')]
        private array $municipalOperators = [],
    ) {}

    public function extract(string $directory): ExtractResult
    {
        $catalog = $this->loadCatalog($directory);
        $mapper = $this->catalogMapper->withCatalog($catalog);
        $result = new ExtractResult();
        $this->comparison->start($result);

        $municipal = $this->operators->confirmOrganisations($directory, $catalog, $this->municipalOperators, $result);
        $locationToPv = $this->extractSolar($directory, $mapper, $result, $municipal);
        $this->storageExtractor->extract($directory, $mapper, $result, $locationToPv);
        $this->hydroExtractor->extract($directory, $mapper, $result);
        $this->generationExtractor->extract($directory, $mapper, $result, $municipal);
        $this->operatorAssigner->assign($directory, $catalog, $result);

        return $result;
    }

    /**
     * @return array<string, string>
     */
    public function loadCatalog(string $directory): array
    {
        $catalog = [];
        foreach (XmlElementStream::files($directory, 'Katalogwerte') as $file) {
            foreach (XmlElementStream::read($file, 'Katalogwert') as $fields) {
                if (array_key_exists('Id', $fields) && array_key_exists('Wert', $fields)) {
                    $catalog[$fields['Id']] = $fields['Wert'];
                }
            }
        }

        return $catalog;
    }

    /**
     * @param array<string, true> $municipal confirmed municipal operators
     *
     * @return array<string, string> Lokation number => PV unit number (to link storage units)
     */
    private function extractSolar(
        string $directory,
        CatalogMapper $mapper,
        ExtractResult $result,
        array $municipal,
    ): array {
        $locationToPv = [];
        foreach (XmlElementStream::files($directory, 'EinheitenSolar') as $file) {
            foreach ($this->comparison->solarUnits($file, $this->filter, $mapper, $result) as $fields) {
                $result->increment('solarScanned');
                $match = $this->filter->classify($fields);
                $result->increment(match ($match) {
                    MunicipalityFilter::BY_KEY => 'solarMatchedByKey',
                    MunicipalityFilter::BY_POSTAL_CODE => 'solarMatchedByPostalCodeOnly',
                    MunicipalityFilter::POSTAL_CODE_OTHER_KEY => 'solarPostalCodeWithOtherKey',
                    MunicipalityFilter::NONE => 'solarOther',
                });
                if (!$this->filter->matches($fields)) {
                    continue;
                }

                $record = $this->recordFactory->create($fields, $mapper, $municipal);
                $result->pvUnits[] = $record;
                $result->rememberOperator($fields);
                if (null !== $record->municipal) {
                    $result->increment('municipalUnits');
                }
                if (null !== $record->locationNumber) {
                    $locationToPv[$record->locationNumber] = $record->mastrNumber;
                }
            }
        }

        return $locationToPv;
    }
}
