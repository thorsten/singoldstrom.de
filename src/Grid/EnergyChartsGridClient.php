<?php

declare(strict_types=1);

namespace App\Grid;

use RuntimeException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Energy-Charts API (Fraunhofer ISE) for the page /netz: public net electricity generation of Germany and the grid
 * frequency. Neither answer carries a licence field (CC BY 4.0 per the Energy-Charts documentation).
 */
final readonly class EnergyChartsGridClient
{
    public const string POWER_PATH = '/public_power';
    public const string POWER_KEY = 'production_types';
    public const string TIME_KEY = 'unix_seconds';

    public function __construct(
        private HttpClientInterface $httpClient,
    ) {}

    /**
     * Net public electricity generation of Germany for the current day in 15-minute steps (MW). Besides the
     * production types the answer carries load, trading and shares; the newest steps may be null.
     *
     * @return array{times: list<int>, series: array<string, list<?float>>}
     */
    public function publicPower(): array
    {
        $data = new EnergyChartsRequest($this->httpClient)->get(self::POWER_PATH, ['country' => 'de']);
        $times = $data[self::TIME_KEY] ?? null;
        $types = $data[self::POWER_KEY] ?? null;
        if (!is_array($times) || !is_array($types) || [] === $times) {
            throw new RuntimeException(sprintf('Energy-Charts response has no %s/%s', self::TIME_KEY, self::POWER_KEY));
        }
        $times = array_values(array_filter($times, is_int(...)));

        $series = [];
        foreach ($types as $type) {
            $name = is_array($type) ? $type['name'] ?? null : null;
            $values = is_array($type) ? $type['data'] ?? null : null;
            if (!is_string($name) || !is_array($values) || count($values) !== count($times)) {
                throw new RuntimeException(
                    'Energy-Charts public power has a series without name or of the wrong length',
                );
            }
            $series[$name] = array_map(static fn(mixed $value): ?float => is_int($value) || is_float($value)
                ? (float) $value
                : null, array_values($values));
        }

        return ['times' => $times, 'series' => $series];
    }
}
