<?php

declare(strict_types=1);

namespace App\Charging\Tariff;

use App\Charging\Live\OcpiValues;

/** VAT rate of an OCPI price component */
final class VatRate
{
    /** German VAT rates; anything else is treated as "tax not stated" */
    private const array RATES = [7.0, 19.0];

    /** The OCPDB delivers the rate as "19" and as "0.19…" */
    public static function fromTaxes(mixed $taxes): ?float
    {
        foreach (OcpiValues::maps($taxes) as $tax) {
            $percentage = $tax['percentage'] ?? null;
            if ('VAT' !== ($tax['name'] ?? null) || !is_numeric($percentage)) {
                continue;
            }
            $percent = (float) $percentage;
            $percent = round($percent > 0 && $percent < 1 ? $percent * 100 : $percent, 1);

            return in_array($percent, self::RATES, true) ? $percent : null;
        }

        return null;
    }
}
