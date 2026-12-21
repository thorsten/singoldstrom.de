<?php

declare(strict_types=1);

namespace App\Enum;

/** Live status of one charge point, mapped from OCPI (MobiData BW OCPDB) */
enum ChargePointStatus: string
{
    case Available = 'available';
    case Occupied = 'occupied';
    case OutOfService = 'out_of_service';
    case Unknown = 'unknown';

    public static function fromOcpi(string $status): self
    {
        return match (strtoupper($status)) {
            'AVAILABLE' => self::Available,
            'CHARGING', 'RESERVED', 'BLOCKED' => self::Occupied,
            'INOPERATIVE', 'OUTOFORDER' => self::OutOfService,
            default => self::Unknown,
        };
    }

    /** Key in the JSON API */
    public function key(): string
    {
        return match ($this) {
            self::OutOfService => 'outOfService',
            default => $this->value,
        };
    }
}
