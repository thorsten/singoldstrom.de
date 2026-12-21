<?php

declare(strict_types=1);

namespace App\Charging\Live;

use JsonException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Open charging database (OCPDB) of MobiData BW: locations around the town centre via public/v1 (OCPI field names, EVSEs on the location), without account or
 * token. Only sources with real-time status are kept (app.charging.live_sources); bnetza_api is the register and
 * carries the status STATIC. Licence: Datenlizenz Deutschland – Namensnennung 2.0, plus the licence of each source.
 */
final readonly class ChargingLiveClient
{
    private const int MAX_PAGES = 5;
    private const int PAGE_SIZE = 100;
    private const float TIMEOUT_S = 20.0;
    // timeout only limits the wait for each chunk; this limits the whole request
    private const float MAX_DURATION_S = 45.0;

    /**
     * @param list<string> $sources
     */
    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%app.charging.live_url%')]
        private string $baseUrl,
        #[Autowire('%app.city.latitude%')]
        private float $latitude,
        #[Autowire('%app.city.longitude%')]
        private float $longitude,
        #[Autowire('%app.charging.radius_km%')]
        private float $radiusKm,
        #[Autowire('%app.charging.live_sources%')]
        private array $sources,
    ) {}

    /**
     * @return array{points: list<LiveChargePoint>, skipped: int} skipped: EVSEs without id or without coordinates
     */
    public function fetch(): array
    {
        $points = [];
        $skipped = 0;
        // public/v1 carries the EVSEs on the location; OCPI 3.0 nests them in charging_pool
        $url = rtrim($this->baseUrl, '/') . '/api/public/v1/locations';
        $query = [
            'lat' => $this->latitude,
            'lon' => $this->longitude,
            'radius' => (int) round($this->radiusKm * 1000),
            'limit' => self::PAGE_SIZE,
        ];
        for ($page = 0; $page < self::MAX_PAGES && null !== $url; $page++) {
            $data = $this->page($url, $query);
            foreach ($data['items'] as $item) {
                array_push($points, ...OcpiLocationParser::points($item, $this->sources, $skipped));
            }
            // next_path is absolute from the host and already carries the query
            $url = is_string($data['next_path']) && '' !== $data['next_path']
                ? $this->origin() . $data['next_path']
                : null;
            $query = [];
        }

        return ['points' => $points, 'skipped' => $skipped];
    }

    /**
     * @param array<string, int|float> $query
     *
     * @return array{items: list<mixed>, next_path: mixed}
     */
    private function page(string $url, array $query): array
    {
        $response = $this->httpClient->request('GET', $url, [
            'query' => $query,
            'timeout' => self::TIMEOUT_S,
            'max_duration' => self::MAX_DURATION_S,
        ]);
        $status = $response->getStatusCode();
        if (200 !== $status) {
            throw new RuntimeException(sprintf('MobiData BW answered HTTP %d', $status));
        }
        try {
            $data = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('MobiData BW answer is not JSON', previous: $exception);
        }
        $items = is_array($data) ? $data['items'] ?? null : null;
        if (!is_array($items)) {
            throw new RuntimeException('MobiData BW answer has no items');
        }

        return ['items' => array_values($items), 'next_path' => $data['next_path'] ?? null];
    }

    private function origin(): string
    {
        $parts = parse_url($this->baseUrl);

        return ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '');
    }
}
