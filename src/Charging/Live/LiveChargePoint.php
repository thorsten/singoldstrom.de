<?php

declare(strict_types=1);

namespace App\Charging\Live;

use App\Enum\ChargePointStatus;
use DateTimeImmutable;

/** One charge point (EVSE) with live status from the OCPDB of MobiData BW */
final readonly class LiveChargePoint
{
    public function __construct(
        public string $evseId,
        public string $source,
        public string $locationId,
        public string $operator,
        public string $street,
        public float $latitude,
        public float $longitude,
        public ?float $maxPowerKw,
        public ChargePointStatus $status,
        /** Last status change (OCPI last_updated), UTC */
        public ?DateTimeImmutable $statusSince,
    ) {}
}
