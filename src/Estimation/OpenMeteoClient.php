<?php

declare(strict_types=1);

namespace App\Estimation;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Fetches 15-minute global tilted irradiance (W/m²) from the Open-Meteo forecast API.
 * One request per plane, one after another: Open-Meteo answers 429 "Too many concurrent requests" to parallel calls.
 */
final readonly class OpenMeteoClient
{
    public const string ENDPOINT = 'https://api.open-meteo.com/v1/forecast';

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%app.city.latitude%')]
        private float $latitude,
        #[Autowire('%app.city.longitude%')]
        private float $longitude,
    ) {}

    /**
     * @param array<string, PlaneOfArray> $planes keyed by PlaneOfArray::key()
     *
     * @return array<string, array<int, float|null>> plane key => unix timestamp (UTC) => GTI in W/m²
     */
    public function fetch(array $planes, int $pastDays = 2, int $forecastDays = 2): array
    {
        $series = [];
        foreach ($planes as $key => $plane) {
            $response = $this->httpClient->request('GET', self::ENDPOINT, [
                'query' => [
                    'latitude' => $this->latitude,
                    'longitude' => $this->longitude,
                    'minutely_15' => 'global_tilted_irradiance',
                    'tilt' => $plane->tilt,
                    'azimuth' => $plane->azimuth,
                    'past_days' => $pastDays,
                    'forecast_days' => $forecastDays,
                    'timezone' => 'GMT',
                ],
                'timeout' => 15,
            ]);
            $series[$key] = $this->parse(IrradianceSeries::decode($response));
        }

        return $series;
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<int, float|null>
     */
    public function parse(array $data): array
    {
        return IrradianceSeries::parse($data, 'minutely_15');
    }
}
