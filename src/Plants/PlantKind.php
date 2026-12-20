<?php

declare(strict_types=1);

namespace App\Plants;

use App\Enum\EnergyCarrier;

/**
 * Kinds of plants on the plant map; the values are used in the config and the API. „biomass“ is combined heat and
 * power with a renewable carrier (biomass, biogas, sewage gas), „thermal“ everything else that burns a fuel.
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

    /** The carrier decides, not the kind of plant: a unit that is not renewable is never „biomass“ */
    public static function ofCarrier(EnergyCarrier $carrier, bool $renewable): self
    {
        return match (true) {
            !$renewable => self::Thermal,
            EnergyCarrier::Wind === $carrier => self::Wind,
            default => self::Biomass,
        };
    }
}
