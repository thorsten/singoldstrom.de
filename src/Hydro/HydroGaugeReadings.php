<?php

declare(strict_types=1);

namespace App\Hydro;

use App\Api\LocalTime;
use App\Repository\RiverFlowRepository;
use DateTimeImmutable;

/**
 * Newest value per river gauge in use.
 *
 * @phpstan-type Latest array<string, array{at: DateTimeImmutable, flowM3s: float}|null>
 */
final readonly class HydroGaugeReadings
{
    public function __construct(
        private RiverFlowRepository $rows,
        private HydroConfig $config,
        private LocalTime $time,
    ) {}

    /**
     * @param list<string> $gauges
     *
     * @return Latest
     */
    public function latest(array $gauges): array
    {
        $latest = [];
        foreach ($gauges as $gauge) {
            $latest[$gauge] = $this->rows->latest($gauge);
        }

        return $latest;
    }

    /**
     * @param Latest $latest
     *
     * @return DateTimeImmutable|null the older one of the newest instants; null if a gauge has no value at all
     */
    public function asOf(array $latest): ?DateTimeImmutable
    {
        $asOf = null;
        foreach ($latest as $row) {
            if (null === $row) {
                return null;
            }
            if (null === $asOf || $row['at'] < $asOf) {
                $asOf = $row['at'];
            }
        }

        return $asOf;
    }

    /**
     * @param list<string> $gauges
     * @param Latest $latest
     *
     * @return list<array{key: string, name: string, river: string, flowM3s: ?float, asOf: ?string}>
     */
    public function describe(array $gauges, array $latest): array
    {
        $result = [];
        foreach ($this->config->gauges() as $gauge) {
            if (!in_array($gauge['key'], $gauges, true)) {
                continue;
            }
            $row = $latest[$gauge['key']] ?? null;
            $result[] = [
                'key' => $gauge['key'],
                'name' => $gauge['name'],
                'river' => $gauge['river'],
                'flowM3s' => $row['flowM3s'] ?? null,
                'asOf' => null === $row ? null : $this->time->format($row['at']),
            ];
        }

        return $result;
    }
}
