<?php

declare(strict_types=1);

namespace App\Estimation;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Fetches measured (satellite-derived) global tilted irradiance from the Open-Meteo satellite radiation API.
 * Used to correct past estimates: weather models miss fog and low stratus, satellites see it.
 *
 * The model must be named explicitly, otherwise the archive endpoint answers with forecast data.
 * temporal_resolution=native keeps the 15-minute steps of EUMETSAT LSA SAF MSG; the values still come in the
 * "hourly" block. MSG returns null at night and for missing scans.
 */
final readonly class SatelliteIrradianceClient
{
    public const string ENDPOINT = 'https://satellite-api.open-meteo.com/v1/archive';

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%app.city.latitude%')]
        private float $latitude,
        #[Autowire('%app.city.longitude%')]
        private float $longitude,
        #[Autowire('%app.estimation.satellite_model%')]
        private string $model,
    ) {}

    /** An empty model in the config switches the correction off. */
    public function isEnabled(): bool
    {
        return '' !== $this->model;
    }

    /**
     * @param array<string, PlaneOfArray> $planes keyed by plane key
     *
     * @return array<string, array<int, float|null>> plane key => unix timestamp (UTC) => GTI in W/m²
     */
    public function fetch(array $planes, int $pastDays = 2): array
    {
        /** @var array<string, ResponseInterface> $responses */
        $responses = [];
        foreach ($planes as $key => $plane) {
            $responses[$key] = $this->httpClient->request('GET', self::ENDPOINT, [
                'query' => [
                    'latitude' => $this->latitude,
                    'longitude' => $this->longitude,
                    'hourly' => IrradianceSeries::VARIABLE,
                    'tilt' => $plane->tilt,
                    'azimuth' => $plane->azimuth,
                    'models' => $this->model,
                    'temporal_resolution' => 'native',
                    'past_days' => $pastDays,
                    'timezone' => 'GMT',
                ],
                'timeout' => 15,
            ]);
        }

        $series = [];
        foreach ($responses as $key => $response) {
            $series[$key] = IrradianceSeries::parse(IrradianceSeries::decode($response), 'hourly');
        }

        return $series;
    }
}
