<?php

declare(strict_types=1);

namespace App\Charging\Tariff;

use JsonException;
use RuntimeException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads the OCPDB of MobiData BW politely: a pause before every request but the first, and on HTTP 429 a wait
 * (Retry-After, otherwise 30 s) before the same request is repeated. Meant for the long extraction in GitHub
 * Actions, not for the cron on the web host.
 */
final class OcpdbReader
{
    private const int MAX_PAGES = 200;
    private const int MAX_ATTEMPTS = 6;
    private const int DEFAULT_WAIT_S = 30;
    private const float TIMEOUT_S = 30.0;
    private const float MAX_DURATION_S = 60.0;

    private bool $paused = false;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ClockInterface $clock,
        #[Autowire('%app.charging.live_url%')]
        private readonly string $baseUrl,
        #[Autowire('%app.charging.tariff_pause_seconds%')]
        private readonly int $pauseSeconds,
    ) {}

    /**
     * All pages of a list, following next_path.
     *
     * @param string $path below the base URL, with query
     *
     * @return iterable<array<array-key, mixed>> the decoded pages
     *
     * @throws RuntimeException when a page is missing or carries no items, or the list has more than MAX_PAGES pages
     */
    public function pages(string $path): iterable
    {
        $url = rtrim($this->baseUrl, '/') . $path;
        for ($page = 0; null !== $url; $page++) {
            // A list that ends early must not look complete: the import replaces the whole stock with what was found
            if ($page >= self::MAX_PAGES) {
                throw new RuntimeException(sprintf('More than %d pages at %s', self::MAX_PAGES, $path));
            }
            $data = $this->request($url) ?? [];
            if (!is_array($data['items'] ?? null)) {
                throw new RuntimeException(sprintf('List page without items: %s', $url));
            }
            yield $data;
            $url = $this->next($data['next_path'] ?? null);
        }
    }

    /**
     * @param string $path below the base URL
     *
     * @return ?array<array-key, mixed> null on HTTP 404
     *
     * @throws RuntimeException on any other answer that is not usable, or after MAX_ATTEMPTS throttled answers
     */
    public function get(string $path): ?array
    {
        return $this->request(rtrim($this->baseUrl, '/') . $path);
    }

    /** next_path is absolute from the host and already carries the query */
    private function next(mixed $nextPath): ?string
    {
        if (!is_string($nextPath) || '' === $nextPath) {
            return null;
        }
        $parts = parse_url($this->baseUrl);

        return ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . $nextPath;
    }

    /** @return ?array<array-key, mixed> */
    private function request(string $url): ?array
    {
        if ($this->paused) {
            $this->clock->sleep($this->pauseSeconds);
        }
        $this->paused = true;
        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $response = $this->httpClient->request('GET', $url, [
                'timeout' => self::TIMEOUT_S,
                'max_duration' => self::MAX_DURATION_S,
            ]);
            $status = $response->getStatusCode();
            if (429 !== $status) {
                return 404 === $status ? null : self::decode($status, $response->getContent(false), $url);
            }
            if ($attempt < self::MAX_ATTEMPTS) {
                $retryAfter = $response->getHeaders(false)['retry-after'][0] ?? '';
                $this->clock->sleep(ctype_digit($retryAfter) ? (int) $retryAfter : self::DEFAULT_WAIT_S);
            }
        }

        throw new RuntimeException(sprintf('MobiData BW answered HTTP 429 %d times for %s', self::MAX_ATTEMPTS, $url));
    }

    /** @return array<array-key, mixed> */
    private static function decode(int $status, string $content, string $url): array
    {
        if (200 !== $status) {
            throw new RuntimeException(sprintf('MobiData BW answered HTTP %d for %s', $status, $url));
        }
        try {
            $data = json_decode($content, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('MobiData BW answer is not JSON: ' . $url, previous: $exception);
        }
        if (!is_array($data)) {
            throw new RuntimeException('MobiData BW answer is not an object: ' . $url);
        }

        return $data;
    }
}
