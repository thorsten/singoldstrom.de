<?php

declare(strict_types=1);

namespace App\Grid;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Energy-Charts API (Fraunhofer ISE) for the page /netz and the day curve: public net electricity generation of
 * Germany and its forecast. The answers carry no licence field (CC BY 4.0 per the Energy-Charts documentation).
 */
final readonly class EnergyChartsGridClient
{
    public const string POWER_PATH = '/public_power';
    public const string POWER_KEY = 'production_types';
    public const string TIME_KEY = 'unix_seconds';
    public const string FORECAST_PATH = '/public_power_forecast';
    public const string FORECAST_KEY = 'forecast_values';

    public function __construct(
        private HttpClientInterface $httpClient,
    ) {}

    /**
     * Net public electricity generation of Germany in 15-minute steps (MW). Besides the production types the
     * answer carries load, trading and shares; the newest steps may be null. Without start and end the API answers
     * with the current day only, which has no complete step in the first hours after midnight.
     *
     * @return array{times: list<int>, series: array<string, list<?float>>}
     */
    public function publicPower(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $utc = new DateTimeZone('UTC');
        $data = new EnergyChartsRequest($this->httpClient)->get(self::POWER_PATH, [
            'country' => 'de',
            'start' => $from->setTimezone($utc)->format('Y-m-d\TH:i\Z'),
            'end' => $to->setTimezone($utc)->format('Y-m-d\TH:i\Z'),
        ]);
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

    /**
     * Forecast of one series for Germany (MW), for instance solar generation or load. Parameters and shape of the
     * answer were not checked against the real API when this was written, so everything unexpected is rejected with
     * the name of what is missing. Steps without a forecast are null.
     *
     * @return array{times: list<int>, values: list<?float>}
     */
    public function publicPowerForecast(string $productionType, string $forecastType): array
    {
        $data = new EnergyChartsRequest($this->httpClient)->get(self::FORECAST_PATH, [
            'country' => 'de',
            'production_type' => $productionType,
            'forecast_type' => $forecastType,
        ]);
        $times = $data[self::TIME_KEY] ?? null;
        if (!is_array($times) || [] === $times || !array_all($times, static fn(mixed $time): bool => is_int($time))) {
            throw new RuntimeException(sprintf('Energy-Charts forecast has no usable %s', self::TIME_KEY));
        }
        $values = $data[self::FORECAST_KEY] ?? null;
        if (!is_array($values)) {
            throw new RuntimeException(sprintf('Energy-Charts forecast has no %s', self::FORECAST_KEY));
        }
        if (count($values) !== count($times)) {
            throw new RuntimeException(sprintf(
                'Energy-Charts forecast: length of %s differs from %s',
                self::FORECAST_KEY,
                self::TIME_KEY,
            ));
        }

        return [
            'times' => array_values($times),
            'values' => array_map(static fn(mixed $value): ?float => is_int($value) || is_float($value)
                ? (float) $value
                : null, array_values($values)),
        ];
    }
}
