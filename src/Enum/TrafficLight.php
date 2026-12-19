<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Stromampel of Energy-Charts (Fraunhofer ISE) for one quarter hour. Congestion is a regional grid bottleneck and only
 * appears when the signal is requested with a postal code.
 */
enum TrafficLight: string
{
    case Congestion = 'congestion';
    case Red = 'red';
    case Yellow = 'yellow';
    case Green = 'green';

    public static function fromSignal(int $signal): ?self
    {
        return match ($signal) {
            -1 => self::Congestion,
            0 => self::Red,
            1 => self::Yellow,
            2 => self::Green,
            default => null,
        };
    }

    /**
     * @param list<self> $lights
     */
    public static function worst(array $lights): ?self
    {
        $worst = null;
        foreach ($lights as $light) {
            if (null !== $worst && $light->rank() >= $worst->rank()) {
                continue;
            }

            $worst = $light;
        }

        return $worst;
    }

    /** Lower is worse */
    private function rank(): int
    {
        return match ($this) {
            self::Congestion => 0,
            self::Red => 1,
            self::Yellow => 2,
            self::Green => 3,
        };
    }
}
