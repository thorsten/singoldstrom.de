<?php

declare(strict_types=1);

namespace App\Tests\Unit\Review;

use App\Entity\PvUnit;
use App\Mastr\PvUnitRecord;
use App\Repository\PvUnitRepository;
use App\Review\FleetCapacity;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class FleetCapacityTest extends TestCase
{
    private static function unit(string $number, float $kwp, string $from, ?string $to = null): PvUnit
    {
        return PvUnit::fromRecord(PvUnitRecord::fromArray([
            'mastrNumber' => $number,
            'grossKwp' => $kwp,
            'commissionedAt' => $from,
            'decommissionedAt' => $to,
            'status' => null === $to ? 'operating' : 'decommissioned',
        ]), new DateTimeImmutable('2026-12-01'));
    }

    public function testCapacityPerLocalDay(): void
    {
        $repository = self::createStub(PvUnitRepository::class);
        $repository
            ->method('findAll')
            ->willReturn([
                self::unit('A', 10.0, '2020-01-01'),
                self::unit('B', 5.0, '2025-03-01'),
                self::unit('C', 2.0, '2024-01-01', '2025-07-01'),
            ]);

        $days = new FleetCapacity($repository)->dailyKwp(2025);

        static::assertCount(365, $days);
        static::assertSame(12.0, $days['2025-01-01']);
        static::assertSame(12.0, $days['2025-02-28']);
        static::assertSame(17.0, $days['2025-03-01']);
        static::assertSame(17.0, $days['2025-06-30']);
        static::assertSame(15.0, $days['2025-07-01']);
        static::assertSame(15.0, $days['2025-12-31']);
    }
}
