<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\UnitLifetime;
use App\Enum\UnitStatus;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class UnitLifetimeTest extends TestCase
{
    public function testPlannedOrUndatedUnitsHaveNoLifetime(): void
    {
        static::assertNull(UnitLifetime::of(UnitStatus::Planned, new DateTimeImmutable('2024-01-01'), null));
        static::assertNull(UnitLifetime::of(UnitStatus::Operating, null, null));
    }

    public function testActiveFromCommissioningUntilTheDayBeforeDecommissioning(): void
    {
        $lifetime = UnitLifetime::of(
            UnitStatus::Decommissioned,
            new DateTimeImmutable('2024-03-10'),
            new DateTimeImmutable('2025-06-01'),
        );
        static::assertNotNull($lifetime);

        static::assertFalse($lifetime->activeOn('2024-03-09'));
        static::assertTrue($lifetime->activeOn('2024-03-10'));
        static::assertTrue($lifetime->activeOn('2025-05-31'));
        static::assertFalse($lifetime->activeOn('2025-06-01'));
    }
}
