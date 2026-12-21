<?php

declare(strict_types=1);

namespace App\Api;

use App\Enum\Orientation;
use App\Estimation\OrientationProfile;
use App\Repository\PvUnitRepository;

/**
 * Response of GET /api/orientation: which way the operating PV capacity faces (groups from the main orientation in
 * the register), and what that does to the day curve (OrientationProfile).
 */
final readonly class OrientationProvider
{
    /** Group => orientations of the register */
    private const array GROUPS = [
        'south' => [Orientation::South],
        'southEastWest' => [Orientation::SouthEast, Orientation::SouthWest],
        'eastWest' => [Orientation::EastWest, Orientation::East, Orientation::West],
        'other' => [Orientation::North, Orientation::NorthEast, Orientation::NorthWest, Orientation::Tracked],
        'unknown' => [Orientation::Unknown],
    ];

    public function __construct(
        private PvUnitRepository $pvUnits,
        private OrientationProfile $profile,
    ) {}

    /**
     * @return array{totalKwp: float, groups: list<array{key: string, kwp: float, units: int, share: float}>, profile: array{date: string, southTilt: int, points: list<array{time: string, fleet: float, south: float}>, fleet: array{peak: float, peakTime: ?string, halfPeakHours: float}, south: array{peak: float, peakTime: ?string, halfPeakHours: float}, energyRatio: float}|null}
     */
    public function orientation(): array
    {
        $groups = $this->groups();

        return [
            'totalKwp' => round(array_sum(array_column($groups, 'kwp')), 1),
            'groups' => $groups,
            'profile' => $this->profile->profile(),
        ];
    }

    /**
     * @return list<array{key: string, kwp: float, units: int, share: float}>
     */
    private function groups(): array
    {
        $sums = [];
        $total = 0.0;
        foreach ($this->pvUnits->findOperating() as $unit) {
            $key = self::group($unit->orientation);
            $sums[$key] = [
                'kwp' => ($sums[$key]['kwp'] ?? 0.0) + $unit->grossKwp,
                'units' => ($sums[$key]['units'] ?? 0) + 1,
            ];
            $total += $unit->grossKwp;
        }

        $groups = [];
        foreach (array_keys(self::GROUPS) as $key) {
            $kwp = $sums[$key]['kwp'] ?? 0.0;
            $groups[] = [
                'key' => $key,
                'kwp' => round($kwp, 1),
                'units' => $sums[$key]['units'] ?? 0,
                'share' => $total > 0.0 ? round($kwp / $total, 4) : 0.0,
            ];
        }

        return $groups;
    }

    private static function group(Orientation $orientation): string
    {
        foreach (self::GROUPS as $key => $orientations) {
            if (in_array($orientation, $orientations, true)) {
                return $key;
            }
        }

        return 'unknown';
    }
}
