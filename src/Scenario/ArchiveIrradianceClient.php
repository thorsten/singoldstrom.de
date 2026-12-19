<?php

declare(strict_types=1);

namespace App\Scenario;

use App\Estimation\IrradianceSeries;
use App\Estimation\PlaneOfArray;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Fetches a whole year of hourly global tilted irradiance (W/m²) from the Open-Meteo historical weather API.
 * Hourly radiation is the mean of the preceding hour. One request per plane, one after another.
 */
final readonly class ArchiveIrradianceClient
{
    public const string ENDPOINT = 'https://archive-api.open-meteo.com/v1/archive';

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%app.city.latitude%')]
        private float $latitude,
        #[Autowire('%app.city.longitude%')]
        private float $longitude,
    ) {}

    /**
     * @param array<string, PlaneOfArray> $planes
     *
     * @return array<string, array<int, float|null>> plane key => unix timestamp (UTC, end of the hour) => GTI in W/m²
     */
    public function fetch(array $planes, int $year): array
    {
        $series = [];
        foreach ($planes as $key => $plane) {
            $response = $this->httpClient->request('GET', self::ENDPOINT, [
                'query' => [
                    'latitude' => $this->latitude,
                    'longitude' => $this->longitude,
                    'hourly' => 'global_tilted_irradiance',
                    'tilt' => $plane->tilt,
                    'azimuth' => $plane->azimuth,
                    'start_date' => sprintf('%d-01-01', $year),
                    'end_date' => sprintf('%d-12-31', $year),
                    'timezone' => 'GMT',
                ],
                'timeout' => 60,
            ]);
            $series[$key] = IrradianceSeries::parse(IrradianceSeries::decode($response), 'hourly');
        }

        return $series;
    }
}
