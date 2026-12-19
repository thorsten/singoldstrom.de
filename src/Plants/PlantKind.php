<?php

declare(strict_types=1);

namespace App\Plants;

/**
 * Kinds of plants on the plant map; the values are used in the config and the API.
 */
enum PlantKind: string
{
    case PvRoof = 'pv-roof';
    case PvGround = 'pv-ground';
    case Hydro = 'hydro';
    case Storage = 'storage';
}
