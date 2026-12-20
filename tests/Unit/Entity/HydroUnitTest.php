<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\HydroUnit;
use App\Enum\UnitStatus;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class HydroUnitTest extends TestCase
{
    /**
     * @return iterable<string, array{UnitStatus, ?string, ?string, bool}>
     */
    public static function cases(): iterable
    {
        yield 'operating, no commissioning date' => [UnitStatus::Operating, null, null, true];
        yield 'commissioned long before' => [UnitStatus::Operating, '1952-06-01', null, true];
        yield 'commissioned on the day' => [UnitStatus::Operating, '2025-12-31', null, true];
        yield 'commissioned after the day' => [UnitStatus::Operating, '2026-03-01', null, false];
        yield 'decommissioned after the day' => [UnitStatus::Decommissioned, '1990-01-01', '2026-06-30', true];
        yield 'decommissioned on the day' => [UnitStatus::Decommissioned, '1990-01-01', '2025-12-31', false];
        yield 'decommissioned before the day' => [UnitStatus::Decommissioned, '1990-01-01', '2020-01-01', false];
        yield 'decommissioned without date' => [UnitStatus::Decommissioned, '1990-01-01', null, false];
        // Paused today says nothing against the past year; without this a pause would change published years
        yield 'temporarily decommissioned without date' => [
            UnitStatus::TemporarilyDecommissioned,
            '1990-01-01',
            null,
            true,
        ];
        yield 'temporarily decommissioned, commissioned after the day' => [
            UnitStatus::TemporarilyDecommissioned,
            '2026-03-01',
            null,
            false,
        ];
        yield 'planned' => [UnitStatus::Planned, null, null, false];
        yield 'planned with a past date' => [UnitStatus::Planned, '2020-01-01', null, false];
    }

    #[DataProvider('cases')]
    public function testOperatedOnTheLastDayOf2025(
        UnitStatus $status,
        ?string $commissioned,
        ?string $decommissioned,
        bool $expected,
    ): void {
        $unit = new HydroUnit('SEE1', new DateTimeImmutable('2026-12-17 UTC'));
        new ReflectionProperty(HydroUnit::class, 'status')->setValue($unit, $status);
        new ReflectionProperty(HydroUnit::class, 'commissionedAt')->setValue(
            $unit,
            null === $commissioned ? null : new DateTimeImmutable($commissioned),
        );
        new ReflectionProperty(HydroUnit::class, 'decommissionedAt')->setValue(
            $unit,
            null === $decommissioned ? null : new DateTimeImmutable($decommissioned),
        );

        static::assertSame($expected, $unit->operatedOn(new DateTimeImmutable('2025-12-31')));
    }
}
