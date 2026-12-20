<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Energieträger einer Erzeugungseinheit laut MaStR. Ob ein Träger erneuerbar oder fossil ist, steht nicht hier,
 * sondern in der Config (app.energy.*, siehe App\Energy\CarrierClassifier).
 */
enum EnergyCarrier: string
{
    case Solar = 'solar';
    case Hydro = 'hydro';
    case Wind = 'wind';
    case Biomass = 'biomass';
    case NaturalGas = 'natural_gas';
    case MineralOil = 'mineral_oil';
    case HardCoal = 'hard_coal';
    case Lignite = 'lignite';
    case NonBiogenicWaste = 'non_biogenic_waste';
    case OtherGas = 'other_gas';
    case Other = 'other';

    /** Fallback when the export has no Katalogwerte.xml: well-known ids of the Energieträger catalogues */
    private const array IDS = [
        '2495' => self::Solar,
        '2498' => self::Hydro,
        '2497' => self::Wind,
        '2493' => self::Biomass,
        '2410' => self::NaturalGas,
        '2409' => self::MineralOil,
        '2407' => self::HardCoal,
        '2408' => self::Lignite,
        '2412' => self::NonBiogenicWaste,
        '2411' => self::OtherGas,
    ];

    /**
     * @param string $label normalised catalogue label (lower case, umlauts spelled out)
     * @param string $id    raw catalogue id from the export
     */
    public static function fromCatalog(string $label, string $id): self
    {
        return match (true) {
            str_contains($label, 'biomasse') => self::Biomass,
            str_contains($label, 'erdgas') => self::NaturalGas,
            str_contains($label, 'mineraloel') => self::MineralOil,
            str_contains($label, 'steinkohle') => self::HardCoal,
            str_contains($label, 'braunkohle') => self::Lignite,
            str_contains($label, 'nichtbiogen') => self::NonBiogenicWaste,
            str_contains($label, 'solarestrahlung') => self::Solar,
            // Not „Wasserstoff“ or „Druck aus Wasserleitungen“
            'wasser' === $label => self::Hydro,
            str_contains($label, 'wind') => self::Wind,
            str_contains($label, 'gas') => self::OtherGas,
            default => self::IDS[$id] ?? self::Other,
        };
    }

    /** German name for the UI and the API */
    public function label(): string
    {
        return match ($this) {
            self::Solar => 'Sonne',
            self::Hydro => 'Wasser',
            self::Wind => 'Wind',
            self::Biomass => 'Biomasse',
            self::NaturalGas => 'Erdgas',
            self::MineralOil => 'Heizöl und andere Mineralölprodukte',
            self::HardCoal => 'Steinkohle',
            self::Lignite => 'Braunkohle',
            self::NonBiogenicWaste => 'nicht biogener Abfall',
            self::OtherGas => 'andere Gase',
            self::Other => 'Sonstige',
        };
    }
}
