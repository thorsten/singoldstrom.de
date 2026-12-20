<?php

declare(strict_types=1);

namespace App\Tests\Unit\Hydro;

use App\Hydro\HydroConfig;
use PHPUnit\Framework\TestCase;

final class HydroConfigTest extends TestCase
{
    private static function config(): HydroConfig
    {
        return new HydroConfig(
            [
                'tuerkheim' => [
                    'name' => 'Türkheim',
                    'river' => 'Wertach',
                    'url' => 'https://hnd.test/t',
                    'design_flow' => 12,
                ],
                'langerringen' => [
                    'name' => 'Langerringen',
                    'river' => 'Singold',
                    'url' => 'https://hnd.test/l',
                    'design_flow' => null,
                ],
            ],
            ['SEE1' => 'tuerkheim', 'SEE2' => 'langerringen', 'SEE3' => 'nowhere'],
            4132,
            'Quelle',
            10,
            180,
            'CC BY 4.0',
        );
    }

    public function testGaugesAndAssignments(): void
    {
        $config = self::config();

        static::assertSame(['tuerkheim', 'langerringen'], $config->gaugeKeys());
        static::assertSame('https://hnd.test/t', $config->url('tuerkheim'));
        static::assertSame(12.0, $config->designFlow('tuerkheim'));
        static::assertNull($config->designFlow('langerringen'));
        static::assertNull($config->designFlow('unknown'));
        static::assertSame('tuerkheim', $config->gaugeOf('SEE1'));
        // A unit pointing at a gauge that is not configured counts as unassigned
        static::assertNull($config->gaugeOf('SEE3'));
        static::assertNull($config->gaugeOf('SEE9'));
    }

    public function testAssumptionsForTheApi(): void
    {
        static::assertSame(
            [
                'fullLoadHours' => 4132,
                'source' => 'Quelle',
                'calibrationYears' => 10,
                'maxAgeMinutes' => 180,
                'gauges' => [
                    ['key' => 'tuerkheim', 'name' => 'Türkheim', 'river' => 'Wertach', 'designFlowM3s' => 12.0],
                    ['key' => 'langerringen', 'name' => 'Langerringen', 'river' => 'Singold', 'designFlowM3s' => null],
                ],
            ],
            self::config()->assumptions(),
        );
    }
}
