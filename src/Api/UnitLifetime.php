<?php

declare(strict_types=1);

namespace App\Api;

use App\Enum\UnitStatus;
use DateTimeImmutable;

/**
 * When a unit produced: from commissioning until the day before decommissioning. Planned units and units without a
 * commissioning date never count. Shared by the yearly buildout, the balcony figures and the year review.
 */
final readonly class UnitLifetime
{
    private function __construct(
        public DateTimeImmutable $from,
        public ?DateTimeImmutable $to,
    ) {}

    public static function of(
        UnitStatus $status,
        ?DateTimeImmutable $commissioned,
        ?DateTimeImmutable $decommissioned,
    ): ?self {
        if (UnitStatus::Planned === $status || null === $commissioned) {
            return null;
        }

        return new self($commissioned, $decommissioned);
    }

    /** @param string $day Y-m-d */
    public function activeOn(string $day): bool
    {
        return $this->from->format('Y-m-d') <= $day && (null === $this->to || $this->to->format('Y-m-d') > $day);
    }
}
