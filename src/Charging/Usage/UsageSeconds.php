<?php

declare(strict_types=1);

namespace App\Charging\Usage;

/** Seconds per status; time in status "unknown" is never part of it */
final readonly class UsageSeconds
{
    public function __construct(
        public int $available = 0,
        public int $occupied = 0,
        public int $outOfService = 0,
    ) {}

    public function plus(self $other): self
    {
        return new self(
            $this->available + $other->available,
            $this->occupied + $other->occupied,
            $this->outOfService + $other->outOfService,
        );
    }

    /** Occupied share of the time the points could be used at all; null without such time */
    public function occupancy(): ?float
    {
        $usable = $this->available + $this->occupied;

        return 0 === $usable ? null : round($this->occupied / $usable, 3);
    }

    /** Share of the known time in which the points were not out of service; null without known time */
    public function availability(): ?float
    {
        $usable = $this->available + $this->occupied;
        $known = $usable + $this->outOfService;

        return 0 === $known ? null : round($usable / $known, 3);
    }
}
