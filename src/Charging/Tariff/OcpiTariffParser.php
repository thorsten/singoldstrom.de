<?php

declare(strict_types=1);

namespace App\Charging\Tariff;

use App\Charging\Live\OcpiValues;
use DateTimeImmutable;

/**
 * Reads the ad hoc price of one OCPI tariff of the OCPDB. Only the energy price is taken as a figure; time
 * components (blocking fees) come doubled and partly without their restrictions, so they only count as "there is a
 * time fee". Eco-Movement delivers net prices with VAT, chargecloud no tax at all.
 */
final class OcpiTariffParser
{
    /**
     * @return ?array{energyPrice: float, vatPercent: ?float, taxIncluded: bool, timeFee: bool, updatedAt: DateTimeImmutable}
     *     null without an energy price in EUR or without a date
     */
    public static function parse(mixed $tariff): ?array
    {
        $tariff = OcpiValues::map($tariff);
        $updatedAt = OcpiValues::time($tariff['last_updated'] ?? null);
        if (null === $updatedAt || 'EUR' !== ($tariff['currency'] ?? null)) {
            return null;
        }
        $energy = null;
        $timeFee = false;
        foreach (self::components($tariff['elements'] ?? null) as $component) {
            if ('ENERGY' === $component['type']) {
                $energy ??= $component;
            }
            $timeFee = $timeFee || 'TIME' === $component['type'] && $component['price'] > 0;
        }
        if (null === $energy) {
            return null;
        }

        return [
            'energyPrice' => $energy['price'],
            'vatPercent' => VatRate::fromTaxes($energy['taxes']),
            'taxIncluded' => true === $energy['taxIncluded'],
            'timeFee' => $timeFee,
            'updatedAt' => $updatedAt,
        ];
    }

    /**
     * @return list<array{type: string, price: float, taxes: mixed, taxIncluded: mixed}> all price components with a
     *     number as price, in the order of the tariff
     */
    private static function components(mixed $elements): array
    {
        $components = [];
        foreach (OcpiValues::maps($elements) as $element) {
            foreach (OcpiValues::maps($element['price_components'] ?? null) as $component) {
                $price = $component['price'] ?? null;
                if (!is_int($price) && !is_float($price)) {
                    continue;
                }
                $components[] = [
                    'type' => OcpiValues::text($component['type'] ?? null),
                    'price' => (float) $price,
                    'taxes' => $component['taxes'] ?? null,
                    'taxIncluded' => $component['tax_included'] ?? null,
                ];
            }
        }

        return $components;
    }
}
