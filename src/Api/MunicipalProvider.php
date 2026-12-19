<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\PvUnit;
use App\Repository\PvUnitRepository;
use App\Scenario\ReferenceYear;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Solar units run by the city or its municipal companies, with an estimated annual yield
 * (capacity × fleet-average yield per kWp of the reference year, or the configured fallback).
 */
final readonly class MunicipalProvider
{
    public function __construct(
        private PvUnitRepository $pvUnits,
        private ReferenceYear $reference,
        #[Autowire('%app.municipal.fallback_specific_yield%')]
        private float $fallbackYield,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function municipal(): array
    {
        $reference = $this->reference->load();
        $yield = $this->reference->specificYield() ?? $this->fallbackYield;

        $units = array_map(static fn(PvUnit $unit): array => [
            'name' => self::displayName($unit->municipalName, $unit->mastrNumber),
            'kwp' => round($unit->grossKwp, 1),
            'commissionedYear' => null === $unit->commissionedAt ? null : (int) $unit->commissionedAt->format('Y'),
            'estimatedAnnualKwh' => round($unit->grossKwp * $yield, -1),
        ], $this->pvUnits->findMunicipalOperating());

        return [
            'units' => $units,
            'totals' => [
                'count' => count($units),
                'kwp' => round(array_sum(array_column($units, 'kwp')), 1),
                'estimatedAnnualKwh' => round(array_sum(array_column($units, 'estimatedAnnualKwh')), -1),
            ],
            'specificYieldKwhPerKwp' => round($yield),
            'specificYieldSource' => null === $reference ? 'config' : 'reference-' . $reference['year'],
        ];
    }

    /** Register name if it says something; empty names, bare numbers and unit numbers become null */
    public static function displayName(?string $name, string $mastrNumber): ?string
    {
        $name = trim($name ?? '');
        if ('' === $name || ctype_digit($name) || $name === $mastrNumber || 1 === preg_match('/^SEE\d+$/', $name)) {
            return null;
        }

        return $name;
    }
}
