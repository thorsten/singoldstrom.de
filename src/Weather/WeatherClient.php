<?php

declare(strict_types=1);

namespace App\Weather;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Hourly air temperature (2 m) from Open-Meteo: forecast API for the last and next days, archive API for the past.
 */
final readonly class WeatherClient
{
    public const string FORECAST = 'https://api.open-meteo.com/v1/forecast';
    public const string ARCHIVE = 'https://archive-api.open-meteo.com/v1/archive';
    private const string VARIABLE = 'temperature_2m';

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%app.city.latitude%')]
        private float $latitude,
        #[Autowire('%app.city.longitude%')]
        private float $longitude,
    ) {}

    /**
     * @return array<int, float> unix timestamp (start of hour, UTC) => °C
     */
    public function forecast(int $pastDays = 2, int $forecastDays = 2): array
    {
        return $this->fetch(self::FORECAST, ['past_days' => $pastDays, 'forecast_days' => $forecastDays]);
    }

    /**
     * @return array<int, float> unix timestamp (start of hour, UTC) => °C
     */
    public function archive(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $utc = new DateTimeZone('UTC');

        return $this->fetch(self::ARCHIVE, [
            'start_date' => $from->setTimezone($utc)->format('Y-m-d'),
            'end_date' => $to->setTimezone($utc)->format('Y-m-d'),
        ]);
    }

    /**
     * @param array<string, int|string> $range
     *
     * @return array<int, float>
     */
    private function fetch(string $url, array $range): array
    {
        $data = $this->httpClient->request('GET', $url, [
            'query' => [
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
                'hourly' => self::VARIABLE,
                'timezone' => 'GMT',
                ...$range,
            ],
            'timeout' => 30,
        ])->toArray();

        $hourly = $data['hourly'] ?? null;
        $times = is_array($hourly) ? $hourly['time'] ?? null : null;
        $values = is_array($hourly) ? $hourly[self::VARIABLE] ?? null : null;
        if (!is_array($times) || !is_array($values)) {
            throw new RuntimeException('Open-Meteo response has no hourly.temperature_2m');
        }

        $utc = new DateTimeZone('UTC');
        $result = [];
        foreach ($times as $index => $time) {
            $date = is_string($time) ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $time, $utc) : false;
            $value = $values[$index] ?? null;
            if (false === $date || !is_int($value) && !is_float($value)) {
                continue;
            }
            $result[$date->getTimestamp()] = (float) $value;
        }

        return $result;
    }
}
