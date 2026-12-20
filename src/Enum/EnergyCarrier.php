<?php

declare(strict_types=1);

namespace App\Enum;

/** Energieträger einer Erzeugungseinheit, die weder Solar noch Wasserkraft ist */
enum EnergyCarrier: string
{
    case Biomass = 'biomass';
    case NaturalGas = 'natural_gas';
    case OtherGas = 'other_gas';
    case Wind = 'wind';
    case Other = 'other';

    /** Fallback when the export has no Katalogwerte.xml: well-known ids of the Energieträger catalogue */
    private const array IDS = [
        '2493' => self::Biomass,
        '2410' => self::NaturalGas,
        '2411' => self::OtherGas,
        '2497' => self::Wind,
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
            str_contains($label, 'wind') => self::Wind,
            str_contains($label, 'gas') => self::OtherGas,
            default => self::IDS[$id] ?? self::Other,
        };
    }

    /** Everything that burns a fuel: shown as one group "Blockheizkraftwerke und Biomasse" */
    public function thermal(): bool
    {
        return self::Wind !== $this;
    }
}
