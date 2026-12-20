<?php

declare(strict_types=1);

namespace App\Enum;

/** Einordnung eines Energieträgers; „unknown“ zählt nie als erneuerbar */
enum EnergyClass: string
{
    case Renewable = 'renewable';
    case Fossil = 'fossil';
    case Unknown = 'unknown';
}
