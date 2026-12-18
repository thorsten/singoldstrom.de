<?php

declare(strict_types=1);

namespace App\Consumption;

/**
 * Day types of the BDEW standard load profiles (column labels in the Excel file).
 */
enum DayType: string
{
    case Saturday = 'SA';
    case Holiday = 'FT';
    case Workday = 'WT';
}
