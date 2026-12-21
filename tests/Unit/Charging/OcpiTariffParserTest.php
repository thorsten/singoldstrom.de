<?php

declare(strict_types=1);

namespace App\Tests\Unit\Charging;

use App\Charging\Tariff\OcpiTariffParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OcpiTariffParserTest extends TestCase
{
    /**
     * @param list<array<string, mixed>> $components
     *
     * @return array<string, mixed>
     */
    private static function tariff(array $components, string $currency = 'EUR'): array
    {
        return [
            'id' => '132662',
            'currency' => $currency,
            'last_updated' => '2026-11-18T13:09:36Z',
            'elements' => array_map(static fn(array $c): array => ['price_components' => [$c]], $components),
        ];
    }

    /** @return array<string, mixed> */
    private static function energy(float $price, mixed $percentage = '19', mixed $taxIncluded = false): array
    {
        return [
            'type' => 'ENERGY',
            'price' => $price,
            'taxes' => [['name' => 'VAT', 'percentage' => $percentage]],
            'tax_included' => $taxIncluded,
        ];
    }

    public function testEcoMovementDeliversTheNetEnergyPriceWithVat(): void
    {
        $parsed = OcpiTariffParser::parse(self::tariff([self::energy(0.66)]));

        static::assertNotNull($parsed);
        static::assertSame(0.66, $parsed['energyPrice']);
        static::assertSame(19.0, $parsed['vatPercent']);
        static::assertFalse($parsed['taxIncluded']);
        static::assertFalse($parsed['timeFee']);
        static::assertSame('2026-11-18 13:09:36', $parsed['updatedAt']->format('Y-m-d H:i:s'));
    }

    /** @return iterable<string, array{mixed, ?float}> */
    public static function percentages(): iterable
    {
        yield 'percent as text' => ['19', 19.0];
        yield 'fraction with float noise' => ['0.190000000000000002220446049250313080847263336181640625', 19.0];
        yield 'reduced rate' => ['7', 7.0];
        yield 'reduced rate as fraction' => [0.07, 7.0];
        yield 'not a german rate' => ['16', null];
        yield 'zero' => ['0', null];
        yield 'not a number' => ['VAT', null];
    }

    #[DataProvider('percentages')]
    public function testOnlyTheGermanVatRatesCount(mixed $percentage, ?float $expected): void
    {
        $parsed = OcpiTariffParser::parse(self::tariff([self::energy(0.66, $percentage)]));

        static::assertSame($expected, $parsed['vatPercent'] ?? null);
    }

    public function testGrossPriceIsMarked(): void
    {
        $parsed = OcpiTariffParser::parse(self::tariff([self::energy(0.79, '19', true)]));

        static::assertTrue($parsed['taxIncluded'] ?? null);
    }

    public function testChargecloudHasNoTaxAndATimeFee(): void
    {
        $parsed = OcpiTariffParser::parse(self::tariff([
            ['type' => 'ENERGY', 'price' => 0.56],
            ['type' => 'TIME', 'price' => 0.0],
            ['type' => 'TIME', 'price' => 3.0],
        ]));

        static::assertNotNull($parsed);
        static::assertSame(0.56, $parsed['energyPrice']);
        static::assertNull($parsed['vatPercent']);
        static::assertFalse($parsed['taxIncluded']);
        static::assertTrue($parsed['timeFee']);
    }

    public function testTimeComponentsAtZeroAreNoFee(): void
    {
        $parsed = OcpiTariffParser::parse(self::tariff([
            ['type' => 'ENERGY', 'price' => 0.56],
            ['type' => 'TIME', 'price' => 0.0],
        ]));

        static::assertFalse($parsed['timeFee'] ?? null);
    }

    public function testTheFirstEnergyComponentCounts(): void
    {
        $parsed = OcpiTariffParser::parse(self::tariff([self::energy(0.44), self::energy(0.99)]));

        static::assertSame(0.44, $parsed['energyPrice'] ?? null);
    }

    /** @return iterable<string, array{mixed}> */
    public static function unusable(): iterable
    {
        yield 'no energy component' => [self::tariff([['type' => 'TIME', 'price' => 3.0]])];
        yield 'other currency' => [self::tariff([self::energy(0.66)], 'CHF')];
        yield 'no elements' => [['id' => '1', 'currency' => 'EUR', 'last_updated' => '2026-11-18T13:09:36Z']];
        yield 'no date' => [[
            'id' => '1',
            'currency' => 'EUR',
            'elements' => [['price_components' => [self::energy(0.5)]]],
        ]];
        yield 'price is text' => [self::tariff([['type' => 'ENERGY', 'price' => 'free']])];
        yield 'not an object' => ['tariff'];
    }

    #[DataProvider('unusable')]
    public function testUnusableTariffsGiveNothing(mixed $tariff): void
    {
        static::assertNull(OcpiTariffParser::parse($tariff));
    }
}
