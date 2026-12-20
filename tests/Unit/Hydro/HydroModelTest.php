<?php

declare(strict_types=1);

namespace App\Tests\Unit\Hydro;

use App\Hydro\HydroModel;
use PHPUnit\Framework\TestCase;

final class HydroModelTest extends TestCase
{
    private const array UNITS = [
        ['kw' => 2590.0, 'gauge' => 'tuerkheim'],
        ['kw' => 55.0, 'gauge' => 'langerringen'],
        ['kw' => 37.0, 'gauge' => 'langerringen'],
    ];
    private const array DESIGN = ['tuerkheim' => 10.0, 'langerringen' => 1.0];

    public function testScalesWithTheFlowBelowTheDesignFlow(): void
    {
        // 2590 × 0.5 + (55 + 37) × 0.8
        static::assertEqualsWithDelta(
            1368.6,
            HydroModel::powerKw(self::UNITS, ['tuerkheim' => 5.0, 'langerringen' => 0.8], self::DESIGN),
            0.001,
        );
    }

    public function testIsCappedAtTheRatedPower(): void
    {
        static::assertEqualsWithDelta(
            2682.0,
            HydroModel::powerKw(self::UNITS, ['tuerkheim' => 180.0, 'langerringen' => 7.7], self::DESIGN),
            0.001,
        );
    }

    public function testZeroAndNegativeFlowGiveNoPower(): void
    {
        static::assertSame(0.0, HydroModel::powerKw(
            self::UNITS,
            ['tuerkheim' => 0.0, 'langerringen' => -0.1],
            self::DESIGN,
        ));
    }

    public function testNullWithoutUnits(): void
    {
        static::assertNull(HydroModel::powerKw([], ['tuerkheim' => 5.0], self::DESIGN));
    }

    public function testNullWhenAUsedGaugeHasNoFlow(): void
    {
        // A partial sum would be too small
        static::assertNull(HydroModel::powerKw(self::UNITS, ['tuerkheim' => 5.0], self::DESIGN));
    }

    public function testNullWhenAUsedGaugeIsNotCalibrated(): void
    {
        static::assertNull(HydroModel::powerKw(
            self::UNITS,
            ['tuerkheim' => 5.0, 'langerringen' => 0.8],
            ['tuerkheim' => 10.0, 'langerringen' => null],
        ));
    }

    public function testAnUnusedGaugeMayBeMissing(): void
    {
        static::assertEqualsWithDelta(
            1295.0,
            HydroModel::powerKw(
                [['kw' => 2590.0, 'gauge' => 'tuerkheim']],
                ['tuerkheim' => 5.0],
                ['tuerkheim' => 10.0],
            ),
            0.001,
        );
    }
}
