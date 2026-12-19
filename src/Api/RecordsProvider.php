<?php

declare(strict_types=1);

namespace App\Api;

use App\Daily\DailyAggregates;
use App\Entity\DailyGeneration;
use App\Repository\DailyGenerationRepository;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Response of GET /api/records: everything is derived from daily_generation, nothing is stored separately, so a
 * satellite correction re-evaluates the records automatically. Ties keep the earliest day. Today counts but is
 * provisional.
 */
final readonly class RecordsProvider
{
    /**
     * @param list<int> $milestonesMwh
     */
    public function __construct(
        private DailyGenerationRepository $days,
        private LocalTime $time,
        private Co2Factor $co2,
        #[Autowire('%app.records.milestones_mwh%')]
        private array $milestonesMwh,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function records(): array
    {
        $today = $this->time->today();

        return self::fromDays(
            $this->days->findUntil($today),
            $today->format('Y-m-d'),
            $this->milestonesMwh,
            $this->time->format(...),
            $this->co2->gramsPerKwh(),
        );
    }

    /**
     * @param list<DailyGeneration> $days ordered by day
     * @param list<int> $milestonesMwh
     * @param callable(DateTimeImmutable): string $format
     * @param ?float $gramsPerKwh CO2 factor, null hides the CO2 figure
     *
     * @return array<string, mixed>
     */
    public static function fromDays(
        array $days,
        string $today,
        array $milestonesMwh,
        callable $format,
        ?float $gramsPerKwh = null,
    ): array {
        $best = self::max($days, self::energy(...));

        return [
            'bestDay' => null === $best
                ? null
                : ['day' => self::date($best), 'energyKwh' => $best->energyKwh, 'corrected' => $best->corrected],
            'peak' => self::peak(self::max($days, self::peakKw(...)), $format),
            'longestGreen' => self::green(self::max($days, self::greenMinutes(...)), $format),
            'months' => DailyAggregates::months($days, (int) substr($today, 0, 4)),
            'years' => DailyAggregates::years($days),
            'milestones' => array_map(static fn(int $mwh): array => [
                'mwh' => $mwh,
                'firstDay' => DailyAggregates::firstAbove($days, $mwh * 1000.0),
            ], $milestonesMwh),
            'today' => ['day' => $today, 'provisional' => true, 'records' => self::todayRecords($days, $today)],
            'co2' => null === $gramsPerKwh
                ? null
                : [
                    'yearTonnes' =>
                        (DailyAggregates::yearKwh($days, (int) substr($today, 0, 4)) * $gramsPerKwh) / 1_000_000,
                ],
        ];
    }

    /**
     * @param callable(DateTimeImmutable): string $format
     *
     * @return array{day: string, kw: float, at: string}|null
     */
    private static function peak(?DailyGeneration $day, callable $format): ?array
    {
        $at = $day?->peakAt;
        if (null === $day || null === $at) {
            return null;
        }

        return ['day' => self::date($day), 'kw' => $day->peakKw, 'at' => $format($at)];
    }

    /**
     * @param callable(DateTimeImmutable): string $format
     *
     * @return array{day: string, minutes: int, from: string, to: string}|null
     */
    private static function green(?DailyGeneration $day, callable $format): ?array
    {
        $from = $day?->greenFrom;
        $to = $day?->greenTo;
        if (null === $day || null === $from || null === $to) {
            return null;
        }

        return [
            'day' => self::date($day),
            'minutes' => $day->greenMinutes,
            'from' => $format($from),
            'to' => $format($to),
        ];
    }

    private static function energy(DailyGeneration $day): float
    {
        return $day->energyKwh;
    }

    private static function peakKw(DailyGeneration $day): float
    {
        return $day->peakKw;
    }

    private static function greenMinutes(DailyGeneration $day): float
    {
        return (float) $day->greenMinutes;
    }

    /**
     * Strictly greater wins, so the earliest day keeps a tie; zero is no record.
     *
     * @param list<DailyGeneration> $days
     * @param callable(DailyGeneration): float $value
     */
    private static function max(array $days, callable $value): ?DailyGeneration
    {
        $best = null;
        foreach ($days as $day) {
            if ($value($day) <= 0 || null !== $best && $value($day) <= $value($best)) {
                continue;
            }
            $best = $day;
        }

        return $best;
    }

    private static function date(DailyGeneration $day): string
    {
        return $day->day->format('Y-m-d');
    }

    /**
     * Records that today beats compared with all earlier days.
     *
     * @param list<DailyGeneration> $days
     *
     * @return list<string>
     */
    private static function todayRecords(array $days, string $today): array
    {
        $current = array_find($days, static fn(DailyGeneration $day): bool => self::date($day) === $today);
        if (null === $current) {
            return [];
        }
        $earlier = array_values(array_filter(
            $days,
            static fn(DailyGeneration $day): bool => self::date($day) !== $today,
        ));

        $records = [];
        $checks = [
            'bestDay' => self::energy(...),
            'peak' => self::peakKw(...),
            'longestGreen' => self::greenMinutes(...),
        ];
        foreach ($checks as $key => $value) {
            $previous = self::max($earlier, $value);
            if ($value($current) > 0 && (null === $previous || $value($current) > $value($previous))) {
                $records[] = $key;
            }
        }

        return $records;
    }
}
