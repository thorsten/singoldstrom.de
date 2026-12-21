<?php

declare(strict_types=1);

namespace App\Api;

use App\Enum\PvLocation;
use App\Repository\PvUnitRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Response of GET /api/eeg-expiry: how much PV capacity leaves the EEG funding in which year.
 *
 * The funding runs for the year of commissioning plus fundingYears calendar years, so it ends on 31 December of
 * commissioning year + fundingYears. Units older than the EEG (startYear) count as commissioned in startYear.
 * This is derived from the commissioning date alone: whether a unit really receives funding is not part of the data.
 * Balcony units are left out (most of them feed in without payment). Only operating units count, and only as sums per
 * year, like the yearly buildout.
 */
final readonly class EegExpiryProvider
{
    public function __construct(
        private PvUnitRepository $pvUnits,
        private LocalTime $time,
        #[Autowire('%app.eeg.funding_years%')]
        private int $fundingYears,
        #[Autowire('%app.eeg.start_year%')]
        private int $startYear,
        #[Autowire('%app.eeg.outlook_years%')]
        private int $outlookYears,
    ) {}

    /**
     * @return array{fundingYears: int, startYear: int, currentYear: int, totalKwp: float, totalUnits: int, years: list<array{year: int, kwp: float, units: int}>, expired: array{kwp: float, units: int}, outlook: array{untilYear: int, kwp: float, units: int}}
     */
    public function expiry(): array
    {
        /** @var array<int, array{kwp: float, units: int}> $byYear last funded year => sums */
        $byYear = [];
        $totalKwp = 0.0;
        $totalUnits = 0;
        foreach ($this->pvUnits->findOperating() as $unit) {
            if (PvLocation::Balcony === $unit->location || null === $unit->commissionedAt) {
                continue;
            }
            $year = max((int) $unit->commissionedAt->format('Y'), $this->startYear) + $this->fundingYears;
            $byYear[$year] = [
                'kwp' => ($byYear[$year]['kwp'] ?? 0.0) + $unit->grossKwp,
                'units' => ($byYear[$year]['units'] ?? 0) + 1,
            ];
            $totalKwp += $unit->grossKwp;
            ++$totalUnits;
        }

        $current = (int) $this->time->now()->format('Y');
        // The current year is still funded until 31 December: it belongs to the outlook
        $untilYear = $current + $this->outlookYears - 1;
        $years = [];
        if ([] !== $byYear) {
            for ($year = min(array_keys($byYear)); $year <= max(array_keys($byYear)); ++$year) {
                $row = $byYear[$year] ?? ['kwp' => 0.0, 'units' => 0];
                $years[] = ['year' => $year, 'kwp' => round($row['kwp'], 1), 'units' => $row['units']];
            }
        }

        return [
            'fundingYears' => $this->fundingYears,
            'startYear' => $this->startYear,
            'currentYear' => $current,
            'totalKwp' => round($totalKwp, 1),
            'totalUnits' => $totalUnits,
            'years' => $years,
            'expired' => self::sum($byYear, PHP_INT_MIN, $current - 1),
            'outlook' => ['untilYear' => $untilYear, ...self::sum($byYear, $current, $untilYear)],
        ];
    }

    /**
     * @param array<int, array{kwp: float, units: int}> $byYear
     *
     * @return array{kwp: float, units: int} sums of the years from..to, both inclusive
     */
    private static function sum(array $byYear, int $from, int $to): array
    {
        $rows = array_filter(
            $byYear,
            static fn(int $year): bool => $year >= $from && $year <= $to,
            ARRAY_FILTER_USE_KEY,
        );

        return [
            'kwp' => round(array_sum(array_column($rows, 'kwp')), 1),
            'units' => array_sum(array_column($rows, 'units')),
        ];
    }
}
