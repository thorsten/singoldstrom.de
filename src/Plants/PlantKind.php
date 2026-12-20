<?php

declare(strict_types=1);

namespace App\Plants;

use App\Enum\EnergyCarrier;

/**
 * Kinds of plants on the plant map; the values are used in the config and the API.
 */
enum PlantKind: string
{
    case PvRoof = 'pv-roof';
    case PvGround = 'pv-ground';
    case Hydro = 'hydro';
    case Storage = 'storage';
    case Biomass = 'biomass';
    case Thermal = 'thermal';
    case Wind = 'wind';

    public static function ofCarrier(EnergyCarrier $carrier): self
    {
        return match ($carrier) {
            EnergyCarrier::Biomass => self::Biomass,
            EnergyCarrier::Wind => self::Wind,
            EnergyCarrier::NaturalGas, EnergyCarrier::OtherGas, EnergyCarrier::Other => self::Thermal,
        };
    }
}
