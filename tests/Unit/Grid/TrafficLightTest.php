<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grid;

use App\Enum\TrafficLight;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TrafficLightTest extends TestCase
{
    /**
     * @return iterable<string, array{int, ?TrafficLight}>
     */
    public static function signals(): iterable
    {
        yield 'green' => [2, TrafficLight::Green];
        yield 'yellow' => [1, TrafficLight::Yellow];
        yield 'red' => [0, TrafficLight::Red];
        yield 'congestion' => [-1, TrafficLight::Congestion];
        yield 'unknown high' => [3, null];
        yield 'unknown low' => [-2, null];
    }

    #[DataProvider('signals')]
    public function testMapsTheApiSignal(int $signal, ?TrafficLight $expected): void
    {
        static::assertSame($expected, TrafficLight::fromSignal($signal));
    }

    public function testWorstPicksCongestionOverRedOverYellowOverGreen(): void
    {
        static::assertSame(TrafficLight::Yellow, TrafficLight::worst([TrafficLight::Green, TrafficLight::Yellow]));
        static::assertSame(
            TrafficLight::Congestion,
            TrafficLight::worst([TrafficLight::Red, TrafficLight::Congestion, TrafficLight::Green]),
        );
        static::assertSame(TrafficLight::Red, TrafficLight::worst([TrafficLight::Red, TrafficLight::Yellow]));
    }

    public function testWorstOfNothingIsNull(): void
    {
        static::assertNull(TrafficLight::worst([]));
    }
}
