<?php

declare(strict_types=1);

namespace App\Enum;

enum ImportType: string
{
    case Mastr = 'mastr';
    case Charging = 'charging';
    case Irradiance = 'irradiance';
    case EvShare = 'ev-share';
    case Weather = 'weather';
    case ReferenceYear = 'reference-year';
    case Hydro = 'hydro';
}
