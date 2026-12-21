<?php

declare(strict_types=1);

namespace App\Review;

use App\Api\BalconyProvider;
use App\Api\BuildoutProvider;
use App\Api\Co2Factor;
use App\Api\LocalTime;
use App\Entity\EvShare;
use App\Hydro\HydroProvider;
use App\Repository\EvShareRepository;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Year review: PV energy from the archive-based reference year × fleet capacity of each day, plus buildout, CO2 and
 * the electric car share of the year. Hydropower comes as its own figure (expected annual yield of the units
 * operating at the end of the year); it has no monthly values and stays out of the PV figures.
 *
 * @phpstan-type Month array{month: string, energyMwh: float}
 * @phpstan-type Review array{
 *     year: int,
 *     energyMwh: float,
 *     previousYear: array{year: int, energyMwh: float}|null,
 *     months: list<Month>,
 *     bestMonth: Month,
 *     worstMonth: Month,
 *     buildout: array{addedKwp: ?float, addedUnits: int, addedStorageKwh: ?float, addedChargePoints: int, balcony: array{added: int, addedKwp: ?float}},
 *     hydro: array{units: int, capacityKw: float, annualMwh: float, fullLoadHours: int}|null,
 *     co2: array{tonnes: float, hydroTonnes: ?float, factorYear: int}|null,
 *     evShare: array{from: array{period: string, sharePercent: float}, to: array{period: string, sharePercent: float}}|null,
 *     source: string
 * }
 */
final readonly class ReviewProvider
{
    public const string SOURCE = 'Open-Meteo Archiv, Schätzung ohne Satellitenkorrektur';

    /**
     * @param list<array{ags: string, name: string}> $municipalities
     */
    public function __construct(
        private ReferenceYearFiles $files,
        private FleetCapacity $fleet,
        private BuildoutProvider $buildout,
        private BalconyProvider $balcony,
        private Co2Factor $co2,
        private EvShareRepository $evShare,
        private LocalTime $time,
        #[Autowire('%app.ev_share.municipalities%')]
        private array $municipalities,
        private HydroProvider $hydro,
    ) {}

    /**
     * @return list<int>
     */
    public function years(): array
    {
        return $this->files->years();
    }

    /**
     * @return Review|null
     */
    public function review(int $year): ?array
    {
        $months = $this->monthsKwh($year);
        if (null === $months) {
            return null;
        }
        $total = array_sum($months);
        $previous = $this->monthsKwh($year - 1);
        $rows = [];
        foreach ($months as $month => $kwh) {
            $rows[] = ['month' => $month, 'energyMwh' => round($kwh / 1000, 1)];
        }
        $sorted = $rows;
        // Stable sort: on equal energy the earlier month wins
        usort($sorted, static fn(array $a, array $b): int => $b['energyMwh'] <=> $a['energyMwh']);
        $co2Meta = $this->co2->meta();
        $tonnes = $this->co2->tonnes($total);
        $hydro = $this->hydro->onDay(new DateTimeImmutable(sprintf('%d-12-31', $year), $this->time->zone));

        return [
            'year' => $year,
            'energyMwh' => round($total / 1000, 1),
            'previousYear' => null === $previous
                ? null
                : ['year' => $year - 1, 'energyMwh' => round(array_sum($previous) / 1000, 1)],
            'months' => $rows,
            'bestMonth' => $sorted[0],
            'worstMonth' => $sorted[count($sorted) - 1],
            'buildout' => $this->buildout($year),
            'hydro' => $hydro,
            'co2' =>
                null === $co2Meta || null === $tonnes
                    ? null
                    : [
                        'tonnes' => round($tonnes, 1),
                        'hydroTonnes' => null === $hydro ? null : $this->hydro->co2Tonnes($hydro['annualMwh']),
                        'factorYear' => $co2Meta['year'],
                    ],
            'evShare' => $this->evShare($year),
            'source' => self::SOURCE,
        ];
    }

    /**
     * Energy of one month from the reference year, for the comparison in the monthly report.
     *
     * @param string $month Y-m
     */
    public function monthKwh(string $month): ?float
    {
        return $this->monthsKwh((int) substr($month, 0, 4))[$month] ?? null;
    }

    /**
     * @return array<string, float>|null Y-m => kWh, all twelve months
     */
    private function monthsKwh(int $year): ?array
    {
        $pv = $this->files->pvPerKwp($year);
        if (null === $pv) {
            return null;
        }
        $capacity = $this->fleet->dailyKwp($year);
        $months = [];
        for ($month = 1; $month <= 12; ++$month) {
            $months[sprintf('%d-%02d', $year, $month)] = 0.0;
        }
        $start = ReferenceYearFiles::start($year);
        foreach ($pv as $hour => $perKwp) {
            // Hour stamped with its start; the last hour of the year is already 1 January locally and is skipped
            $local = new DateTimeImmutable('@' . ($start + ($hour * 3600)))->setTimezone($this->time->zone);
            $kwp = $capacity[$local->format('Y-m-d')] ?? null;
            if (null === $kwp) {
                continue;
            }
            $months[$local->format('Y-m')] += $perKwp * $kwp;
        }

        return $months;
    }

    /**
     * @return array{addedKwp: ?float, addedUnits: int, addedStorageKwh: ?float, addedChargePoints: int, balcony: array{added: int, addedKwp: ?float}}
     */
    private function buildout(int $year): array
    {
        $row = null;
        foreach ($this->buildout->years() as $candidate) {
            if ($candidate['year'] !== $year) {
                continue;
            }
            $row = $candidate;
        }

        return [
            // Capacities are null when they would give away a single unit
            'addedKwp' => null === $row ? 0.0 : $row['addedKwp'],
            'addedUnits' => $row['addedUnits'] ?? 0,
            'addedStorageKwh' => null === $row ? 0.0 : $row['addedStorageKwh'],
            'addedChargePoints' => $row['addedChargePoints'] ?? 0,
            'balcony' => $this->balcony->addedInYear($year),
        ];
    }

    /**
     * First and last KBA value of the city within the year (1 January of the next year included).
     *
     * @return array{from: array{period: string, sharePercent: float}, to: array{period: string, sharePercent: float}}|null
     */
    private function evShare(int $year): ?array
    {
        $ags = $this->municipalities[0]['ags'] ?? '';
        $from = sprintf('%d-01-01', $year);
        $to = sprintf('%d-01-01', $year + 1);
        $rows = array_values(array_filter(
            $this->evShare->findAllOrdered(),
            static fn(EvShare $row): bool => (
                $row->ags === $ags
                && $row->period->format('Y-m-d') >= $from
                && $row->period->format('Y-m-d') <= $to
            ),
        ));
        if (count($rows) < 2) {
            return null;
        }

        return ['from' => self::point($rows[0]), 'to' => self::point($rows[count($rows) - 1])];
    }

    /**
     * @return array{period: string, sharePercent: float}
     */
    private static function point(EvShare $row): array
    {
        return ['period' => $row->period->format('Y-m-d'), 'sharePercent' => round($row->sharePercent, 1)];
    }
}
