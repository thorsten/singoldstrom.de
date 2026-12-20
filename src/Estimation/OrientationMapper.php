<?php

declare(strict_types=1);

namespace App\Estimation;

use App\Enum\Orientation;
use App\Enum\TiltClass;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Maps MaStR orientation and tilt classes to angles for the irradiance query.
 *
 * Assumptions (shown on /methodik):
 * - East-West counts as two halves facing −90° and +90°.
 * - Tracked systems count as south facing with the configured tilt and a yield factor.
 * - Tilt classes map to their mean (21–40° → 30°); missing values fall back to the configured defaults.
 */
final readonly class OrientationMapper
{
    private const array AZIMUTH = [
        'N' => 180,
        'NE' => -135,
        'E' => -90,
        'SE' => -45,
        'S' => 0,
        'SW' => 45,
        'W' => 90,
        'NW' => 135,
    ];

    private const array TILT = [
        '<5' => 3,
        '5-20' => 13,
        '21-40' => 30,
        '41-60' => 50,
        '61-89' => 75,
        '90' => 90,
    ];

    public function __construct(
        #[Autowire('%app.estimation.fallback_azimuth%')]
        private int $fallbackAzimuth,
        #[Autowire('%app.estimation.fallback_tilt%')]
        private int $fallbackTilt,
        #[Autowire('%app.estimation.tracked_tilt%')]
        private int $trackedTilt,
        #[Autowire('%app.estimation.tracked_factor%')]
        private float $trackedFactor,
    ) {}

    /**
     * @return list<PlaneOfArray>
     */
    public function planes(Orientation $orientation, TiltClass $tilt): array
    {
        if (Orientation::Tracked === $orientation || TiltClass::Tracked === $tilt) {
            return [new PlaneOfArray(0, $this->trackedTilt, 1.0, $this->trackedFactor)];
        }

        $tiltDeg = $this->tilt($tilt);
        if (Orientation::EastWest === $orientation) {
            return [new PlaneOfArray(-90, $tiltDeg, 0.5), new PlaneOfArray(90, $tiltDeg, 0.5)];
        }

        return [new PlaneOfArray(self::AZIMUTH[$orientation->value] ?? $this->fallbackAzimuth, $tiltDeg)];
    }

    public function tilt(TiltClass $tilt): int
    {
        return self::TILT[$tilt->value] ?? $this->fallbackTilt;
    }

    public function isFallback(Orientation $orientation, TiltClass $tilt): bool
    {
        return Orientation::Unknown === $orientation || TiltClass::Unknown === $tilt;
    }
}
