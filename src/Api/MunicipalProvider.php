<?php

declare(strict_types=1);

namespace App\Api;

use App\Energy\CarrierClassifier;
use App\Entity\GenerationUnit;
use App\Entity\PvUnit;
use App\Repository\GenerationUnitRepository;
use App\Repository\PvUnitRepository;
use App\Scenario\ReferenceYear;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Units run by the city or its municipal companies: solar units with an estimated annual yield (capacity ×
 * fleet-average yield per kWp of the reference year, or the configured fallback), and combined heat and power units
 * with their energy carrier and installed capacity. For the latter there is no yield estimate, and only the carrier
 * decides whether they are renewable (App\Energy\CarrierClassifier).
 */
final readonly class MunicipalProvider
{
    public function __construct(
        private PvUnitRepository $pvUnits,
        private GenerationUnitRepository $generationUnits,
        private CarrierClassifier $classifier,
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

        $generation = array_map(fn(GenerationUnit $unit): array => [
            'name' => self::displayName($unit->municipalName, $unit->mastrNumber),
            'kw' => round($unit->netKw, 1),
            'commissionedYear' => null === $unit->commissionedAt ? null : (int) $unit->commissionedAt->format('Y'),
            'fuel' => $unit->fuelLabel(),
            'renewable' => $this->classifier->renewable($unit->carrier),
        ], $this->generationUnits->findMunicipalOperating());

        return [
            'units' => $units,
            'generationUnits' => $generation,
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
