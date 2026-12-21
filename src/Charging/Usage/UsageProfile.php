<?php

declare(strict_types=1);

namespace App\Charging\Usage;

/** Sums of one station or one group of stations over many days, by local hour */
final class UsageProfile
{
    /** @var array<int, UsageSeconds> */
    private array $hours = [];

    /** @var array<string, true> */
    private array $days = [];

    public function add(string $day, int $hour, UsageSeconds $seconds): void
    {
        $this->days[$day] = true;
        $this->hours[$hour] = ($this->hours[$hour] ?? new UsageSeconds())->plus($seconds);
    }

    public function dayCount(): int
    {
        return count($this->days);
    }

    public function total(): UsageSeconds
    {
        return array_reduce(
            $this->hours,
            static fn(UsageSeconds $sum, UsageSeconds $hour): UsageSeconds => $sum->plus($hour),
            new UsageSeconds(),
        );
    }

    /** @return list<?float> occupancy for the hours 0–23 */
    public function occupancyByHour(): array
    {
        return array_map(fn(int $hour): ?float => ($this->hours[$hour] ?? null)?->occupancy(), range(0, 23));
    }

    /** @return ?int the hour with the highest occupancy, the earliest on a tie; null if never occupied */
    public function busiestHour(): ?int
    {
        $best = null;
        $bestShare = 0.0;
        foreach ($this->occupancyByHour() as $hour => $share) {
            if (null !== $share && $share > $bestShare) {
                $best = $hour;
                $bestShare = $share;
            }
        }

        return $best;
    }
}
