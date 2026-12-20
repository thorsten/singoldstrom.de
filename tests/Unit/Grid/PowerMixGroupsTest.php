<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grid;

use App\Grid\PowerMixGroups;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use Stringable;

final class PowerMixGroupsTest extends TestCase
{
    private const array GROUPS = [
        'solar' => ['Solar'],
        'wind' => ['Wind onshore', 'Wind offshore'],
        'hydro' => ['Hydro Run-of-River', 'Hydro water reservoir'],
        'biomass' => ['Biomass'],
        'coal' => ['Fossil brown coal / lignite', 'Fossil hard coal'],
        'gas' => ['Fossil gas'],
        'other' => ['Fossil oil', 'Fossil coal-derived gas', 'Geothermal', 'Hydro pumped storage', 'Others', 'Waste'],
    ];
    private const array IGNORED = [
        'Hydro pumped storage consumption',
        'Cross border electricity trading',
        'Load',
        'Residual load',
        'Renewable share of load',
        'Renewable share of generation',
    ];

    public function testGroupsTheRealAnswer(): void
    {
        // last step of tests/Fixtures/energy-charts/public_power.json
        $groups = new PowerMixGroups(self::GROUPS, self::IGNORED, new NullLogger());

        $mix = $groups->group([
            'Solar' => 0.0,
            'Wind onshore' => 10813.6,
            'Wind offshore' => 1691.9,
            'Hydro Run-of-River' => 1340.3,
            'Hydro water reservoir' => 14.1,
            'Biomass' => 4533.4,
            'Fossil brown coal / lignite' => 7947.2,
            'Fossil hard coal' => 5917.1,
            'Fossil gas' => 8128.5,
            'Fossil oil' => 470.0,
            'Fossil coal-derived gas' => 370.3,
            'Geothermal' => 13.2,
            'Hydro pumped storage' => 49.0,
            'Others' => 222.2,
            'Waste' => 1453.5,
            'Load' => 46278.7,
            'Hydro pumped storage consumption' => -140.8,
        ]);

        static::assertNotNull($mix);
        static::assertSame(['solar', 'hydro', 'wind', 'biomass', 'coal', 'gas', 'other'], array_keys($mix));
        static::assertSame(0.0, $mix['solar']);
        static::assertEqualsWithDelta(12505.5, $mix['wind'], 0.01);
        static::assertEqualsWithDelta(13864.3, $mix['coal'], 0.01);
        static::assertEqualsWithDelta(2578.2, $mix['other'], 0.01);
    }

    public function testAStepWithAMissingSeriesIsIncomplete(): void
    {
        $groups = new PowerMixGroups(self::GROUPS, self::IGNORED, new NullLogger());

        static::assertNull($groups->group(['Solar' => null, 'Wind onshore' => 100.0]));
    }

    public function testAnIgnoredSeriesMayBeNull(): void
    {
        $groups = new PowerMixGroups(self::GROUPS, self::IGNORED, new NullLogger());

        static::assertNotNull($groups->group(['Solar' => 1.0, 'Load' => null]));
    }

    public function testUnknownSeriesCountAsOtherAndAreLogged(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $messages = [];

            #[\Override]
            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->messages[] = (string) $message;
            }
        };
        $groups = new PowerMixGroups(self::GROUPS, self::IGNORED, $logger);

        $mix = $groups->group(['Solar' => 1.0, 'Fusion' => 5.0]);

        static::assertNotNull($mix);
        static::assertSame(5.0, $mix['other']);
        static::assertCount(1, $logger->messages);
    }

    public function testNegativeGenerationCountsAsZero(): void
    {
        $groups = new PowerMixGroups(self::GROUPS, self::IGNORED, new NullLogger());

        $mix = $groups->group(['Solar' => -0.4, 'Biomass' => 10.0]);

        static::assertNotNull($mix);
        static::assertSame(0.0, $mix['solar']);
    }
}
