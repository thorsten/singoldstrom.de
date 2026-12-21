<?php

declare(strict_types=1);

namespace App\Api;

use App\Enum\UnitStatus;
use App\Repository\PvUnitRepository;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Yearly additions and cumulative values. Cumulative values at the end of a year count units commissioned
 * up to that year and not decommissioned within it, so decommissioned units still show up historically.
 * Counts are always given; capacities (kWp, kWh) only where they stand for a group of units.
 */
final readonly class BuildoutProvider
{
    public function __construct(
        private PvUnitRepository $pvUnits,
        private StorageBuildout $storage,
        private ChargingProvider $charging,
        private LocalTime $time,
        #[Autowire('%app.mastr.ticker_min_group%')]
        private int $minGroup,
    ) {}

    /**
     * @return list<array{year: int, addedKwp: ?float, cumulativeKwp: ?float, addedUnits: int, cumulativeUnits: int, addedStorageKwh: ?float, cumulativeStorageKwh: ?float, addedChargingKw: float, cumulativeChargingKw: float, addedChargePoints: int, cumulativeChargePoints: int}>
     */
    public function years(): array
    {
        /** @var list<array{from: int, to: ?int, value: float}> $pv */
        $pv = [];
        foreach ($this->pvUnits->findAll() as $unit) {
            $span = $this->span($unit->status, $unit->commissionedAt, $unit->decommissionedAt);
            if (null !== $span) {
                $pv[] = [...$span, 'value' => $unit->grossKwp];
            }
        }
        if ([] === $pv) {
            return [];
        }

        $first = min(array_column($pv, 'from'));
        $last = (int) $this->time->now()->format('Y');
        $charging = $this->charging->byYear();
        // Capacities are null where a value would give away a single unit, see GroupedYears
        $capacity = GroupedYears::series($pv, $first, $last, $this->minGroup);
        $storage = $this->storage->years($first, $last);
        $years = [];
        for ($year = $first; $year <= $last; $year++) {
            $years[] = [
                'year' => $year,
                'addedKwp' => $capacity[$year]['added'],
                'cumulativeKwp' => $capacity[$year]['cumulative'],
                'addedUnits' => self::count($pv, static fn(array $s): bool => $s['from'] === $year),
                'cumulativeUnits' => self::count($pv, static fn(array $s): bool => self::active($s, $year)),
                ...$storage[$year],
                ...self::chargingYear($charging, $year),
            ];
        }

        return $years;
    }

    /**
     * @return array{from: int, to: ?int}|null
     */
    private function span(
        UnitStatus $status,
        ?DateTimeImmutable $commissioned,
        ?DateTimeImmutable $decommissioned,
    ): ?array {
        $lifetime = UnitLifetime::of($status, $commissioned, $decommissioned);
        if (null === $lifetime) {
            return null;
        }

        return [
            'from' => (int) $lifetime->from->format('Y'),
            'to' => null === $lifetime->to ? null : (int) $lifetime->to->format('Y'),
        ];
    }

    /**
     * @param array{from: int, to: ?int, value: float} $span
     */
    private static function active(array $span, int $year): bool
    {
        return $span['from'] <= $year && (null === $span['to'] || $span['to'] > $year);
    }

    /**
     * @param list<array{from: int, to: ?int, value: float}> $spans
     * @param callable(array{from: int, to: ?int, value: float}): bool $predicate
     */
    private static function count(array $spans, callable $predicate): int
    {
        return count(array_filter($spans, static fn(array $s): bool => $predicate($s)));
    }

    /**
     * @param array<int, array{kw: float, points: int}> $charging
     *
     * @return array{addedChargingKw: float, cumulativeChargingKw: float, addedChargePoints: int, cumulativeChargePoints: int}
     */
    private static function chargingYear(array $charging, int $year): array
    {
        $upTo = array_filter($charging, static fn(int $y): bool => $y <= $year, ARRAY_FILTER_USE_KEY);

        return [
            'addedChargingKw' => round($charging[$year]['kw'] ?? 0.0, 1),
            'cumulativeChargingKw' => round(array_sum(array_column($upTo, 'kw')), 1),
            'addedChargePoints' => $charging[$year]['points'] ?? 0,
            'cumulativeChargePoints' => (int) array_sum(array_column($upTo, 'points')),
        ];
    }
}
