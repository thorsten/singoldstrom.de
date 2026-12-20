<?php

declare(strict_types=1);

namespace App\Grid;

use RuntimeException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * One GET request against the Energy-Charts API with the shared error handling.
 */
final readonly class EnergyChartsRequest
{
    public const string BASE_URL = 'https://api.energy-charts.info';

    public function __construct(
        private HttpClientInterface $httpClient,
    ) {}

    /**
     * @param array<string, string> $query
     * @param int $timeoutSeconds idle timeout; the whole request may take twice as long
     *
     * @return array<array-key, mixed>
     */
    public function get(string $path, array $query, int $timeoutSeconds = 15): array
    {
        $response = $this->httpClient->request('GET', self::BASE_URL . $path, [
            'query' => $query,
            'timeout' => $timeoutSeconds,
            'max_duration' => 2 * $timeoutSeconds,
        ]);
        $status = $response->getStatusCode();
        if (429 === $status) {
            $retryAfter = $response->getHeaders(false)['retry-after'][0] ?? 'unknown';

            throw new RateLimitedException(
                sprintf('Energy-Charts HTTP 429 on %s, Retry-After: %s', $path, $retryAfter),
                ctype_digit($retryAfter) ? (int) $retryAfter : null,
            );
        }
        if ($status >= 400) {
            throw new RuntimeException(sprintf('Energy-Charts HTTP %d on %s', $status, $path));
        }

        return $response->toArray();
    }
}
