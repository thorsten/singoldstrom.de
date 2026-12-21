<?php

declare(strict_types=1);

namespace App\Export;

use App\Api\BuildoutProvider;
use App\Api\EvShareProvider;
use App\Api\LocalTime;
use App\Api\SegmentProvider;
use App\Repository\DailyGenerationRepository;

/**
 * Aggregated CSV downloads for /daten. Never single units. Own estimates are CC BY 4.0; files that only reshape
 * MaStR or KBA data keep their dl-de/by-2-0 licence.
 */
final readonly class DataExport
{
    public const array NAMES = ['tagesertraege', 'zubau', 'nutzungsbereiche', 'e-auto-anteil'];
    private const string CC_BY = 'https://creativecommons.org/licenses/by/4.0/';
    private const string DL_DE_BY = 'https://www.govdata.de/dl-de/by-2-0';

    public function __construct(
        private DailyGenerationRepository $days,
        private BuildoutProvider $buildout,
        private SegmentProvider $segments,
        private EvShareProvider $evShare,
        private LocalTime $time,
    ) {}

    /**
     * @return array{body: string, license: string}|null null for an unknown name
     */
    public function csv(string $name): ?array
    {
        return match ($name) {
            'tagesertraege' => ['body' => $this->daily(), 'license' => self::CC_BY],
            'zubau' => ['body' => $this->buildoutCsv(), 'license' => self::DL_DE_BY],
            'nutzungsbereiche' => ['body' => $this->segmentsCsv(), 'license' => self::DL_DE_BY],
            'e-auto-anteil' => ['body' => $this->evShareCsv(), 'license' => self::DL_DE_BY],
            default => null,
        };
    }

    private function daily(): string
    {
        $rows = [];
        foreach ($this->days->findUntil($this->time->today()) as $day) {
            $rows[] = [
                $day->day->format('Y-m-d'),
                round($day->energyKwh, 1),
                round($day->peakKw, 1),
                $day->greenMinutes,
                $day->corrected,
            ];
        }

        return CsvWriter::write(['day', 'energy_kwh', 'peak_kw', 'green_minutes', 'satellite_corrected'], $rows);
    }

    private function buildoutCsv(): string
    {
        $rows = array_map(
            static fn(array $year): array => [
                $year['year'],
                $year['addedUnits'],
                $year['cumulativeUnits'],
                round($year['addedKwp'], 1),
                round($year['cumulativeKwp'], 1),
                // Empty where the value would give away a single storage unit
                $year['addedStorageKwh'],
                $year['cumulativeStorageKwh'],
            ],
            $this->buildout->years(),
        );

        return CsvWriter::write([
            'year',
            'added_units',
            'cumulative_units',
            'added_kwp',
            'cumulative_kwp',
            'added_storage_kwh',
            'cumulative_storage_kwh',
        ], $rows);
    }

    private function segmentsCsv(): string
    {
        $segments = $this->segments->segments();
        $rows = [];
        foreach (['usage', 'location'] as $group) {
            foreach ($segments[$group] as $segment) {
                $rows[] = [
                    $group,
                    $segment['key'],
                    $segment['units'],
                    round($segment['kwp'], 1),
                    round($segment['share'], 4),
                ];
            }
        }

        return CsvWriter::write(['group', 'segment', 'units', 'kwp', 'share'], $rows);
    }

    private function evShareCsv(): string
    {
        $rows = [];
        foreach ($this->evShare->evShare()['series'] as $series) {
            foreach ($series['points'] as $point) {
                $rows[] = [$series['name'], $series['ags'], $point['period'], $point['share']];
            }
        }

        return CsvWriter::write(['municipality', 'ags', 'reported_at', 'ev_share_percent'], $rows);
    }
}
