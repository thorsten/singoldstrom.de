<?php

declare(strict_types=1);

namespace App\Scenario;

/**
 * Hourly yield of the imagined wind turbine for a reference year, per kW of rated power. The wind speeds hold at
 * their timestamp, so the hour that ends at a timestamp uses the mean of that value and the one before. An hour
 * without both values counts as calm.
 *
 * @phpstan-type Wind array{turbineKw: float, hubHeightM: float, maxTurbines: int, shearExponent: float, cutInMs: float, ratedMs: float, cutOutMs: float, lossFactor: float, fullLoadHours: float, missingHours: int}
 */
final readonly class WindYearBuilder
{
    private const int HOUR = 3600;

    public function __construct(
        private ArchiveWindClient $client,
        private WindPowerCurve $curve,
    ) {}

    /**
     * @param int $start unix timestamp of 1 January 00:00 UTC
     *
     * @return array{windPerKw: list<float>, wind: Wind}
     */
    public function build(int $year, int $start, int $hours): array
    {
        $speeds = $this->client->fetch($year);
        $perKw = [];
        $missing = 0;
        for ($hour = 0; $hour < $hours; ++$hour) {
            $from = $speeds[$start + ($hour * self::HOUR)] ?? null;
            $to = $speeds[$start + (($hour + 1) * self::HOUR)] ?? null;
            if (null === $from || null === $to) {
                $perKw[] = 0.0;
                ++$missing;
                continue;
            }
            $perKw[] = round($this->curve->perKw(($from + $to) / 2), 5);
        }

        return [
            'windPerKw' => $perKw,
            'wind' => [
                ...$this->curve->parameters(),
                'fullLoadHours' => round(array_sum($perKw)),
                'missingHours' => $missing,
            ],
        ];
    }
}
