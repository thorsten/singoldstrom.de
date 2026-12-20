<?php

declare(strict_types=1);

namespace App\Scenario;

use App\Estimation\IrradianceSeries;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Fetches a whole year of hourly wind speed 100 m above ground (m/s) from the Open-Meteo historical weather API,
 * for the imagined wind turbine of the scenario sliders. The values hold at their timestamp. One request per year.
 */
final readonly class ArchiveWindClient
{
    private const string VARIABLE = 'wind_speed_100m';

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%app.city.latitude%')]
        private float $latitude,
        #[Autowire('%app.city.longitude%')]
        private float $longitude,
    ) {}

    /**
     * @return array<int, float|null> unix timestamp (UTC) => wind speed in m/s, null = no value
     */
    public function fetch(int $year): array
    {
        $response = $this->httpClient->request('GET', ArchiveIrradianceClient::ENDPOINT, [
            'query' => [
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
                'hourly' => self::VARIABLE,
                'wind_speed_unit' => 'ms',
                'start_date' => sprintf('%d-01-01', $year),
                'end_date' => sprintf('%d-12-31', $year),
                'timezone' => 'GMT',
            ],
            'timeout' => 60,
        ]);
        $data = IrradianceSeries::decode($response);
        $hourly = $data['hourly'] ?? null;
        $times = is_array($hourly) ? $hourly['time'] ?? null : null;
        $values = is_array($hourly) ? $hourly[self::VARIABLE] ?? null : null;
        if (!is_array($times) || !is_array($values)) {
            throw new RuntimeException(sprintf('Open-Meteo response has no hourly.%s', self::VARIABLE));
        }

        $utc = new DateTimeZone('UTC');
        $series = [];
        foreach ($times as $index => $time) {
            $date = is_string($time) ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $time, $utc) : false;
            if (false === $date) {
                continue;
            }
            $value = $values[$index] ?? null;
            $series[$date->getTimestamp()] = is_int($value) || is_float($value) ? max(0.0, (float) $value) : null;
        }

        return $series;
    }
}
