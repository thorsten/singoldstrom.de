<?php

declare(strict_types=1);

namespace App\Grid;

use App\Api\LocalTime;
use DateTimeImmutable;
use Psr\Cache\CacheItemPoolInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;

/**
 * Grid frequency for the gauge on /netz. Fetched from Energy-Charts on demand, at most once per cache_seconds and
 * only while somebody asks; there is no cron and no table. If Energy-Charts fails, the last reading is served for
 * stale_seconds. The readings arrive two to three minutes late (measured on 20.12.2026).
 *
 * @phpstan-type State array{fetchedAt: int, retryAt: int, measuredAt: int, hz: float, minHz: float, maxHz: float}
 */
final readonly class FrequencyProvider
{
    public const string ATTRIBUTION = 'Netzfrequenz: Energy-Charts / Fraunhofer ISE (CC BY 4.0)';
    private const string CACHE_KEY = 'frequency';
    private const float NOMINAL_HZ = 50.0;

    public function __construct(
        private EnergyChartsFrequencyClient $client,
        #[Autowire(service: 'cache.grid')]
        private CacheItemPoolInterface $cache,
        private LocalTime $time,
        #[Autowire('%app.grid.frequency_region%')]
        private string $region,
        #[Autowire('%app.grid.frequency_window_seconds%')]
        private int $windowSeconds,
        #[Autowire('%app.grid.frequency_cache_seconds%')]
        private int $cacheSeconds,
        #[Autowire('%app.grid.frequency_stale_seconds%')]
        private int $staleSeconds,
        #[Autowire('%app.grid.frequency_scale_min_hz%')]
        private float $scaleMinHz,
        #[Autowire('%app.grid.frequency_scale_max_hz%')]
        private float $scaleMaxHz,
        #[Autowire('%app.grid.frequency_normal_mhz%')]
        private int $normalMhz,
        #[Autowire('%app.grid.frequency_full_reserve_mhz%')]
        private int $fullReserveMhz,
    ) {}

    /**
     * @return array{timestamp: string, hz: float, deviationMhz: int, minHz: float, maxHz: float, ageSeconds: int, scale: array{minHz: float, maxHz: float, normalMhz: int, fullReserveMhz: int}, attribution: string}
     *
     * @throws FrequencyUnavailableException
     */
    public function frequency(): array
    {
        $now = $this->time->now();
        $item = $this->cache->getItem(self::CACHE_KEY);
        $state = self::state($item->get());
        $age = $now->getTimestamp() - $state['fetchedAt'];
        if ($state['measuredAt'] > 0 && $age < $this->cacheSeconds) {
            return $this->answer($state, $now);
        }

        if ($now->getTimestamp() >= $state['retryAt']) {
            // Reserve the fetch before it starts: visitors who arrive while it runs get the last value (or none)
            // instead of each calling Energy-Charts themselves
            $state['retryAt'] = $now->getTimestamp() + $this->cacheSeconds;
            $this->cache->save($item->set($state));
            try {
                $state = $this->fetch($now);
            } catch (HttpClientException|RuntimeException $exception) {
                $wait = $exception instanceof RateLimitedException ? $exception->retryAfterSeconds : null;
                $state['retryAt'] = $now->getTimestamp() + max($wait ?? 0, $this->cacheSeconds);
            }
            $this->cache->save($item->set($state));
        }

        if (0 === $state['measuredAt'] || ($now->getTimestamp() - $state['fetchedAt']) > $this->staleSeconds) {
            throw new FrequencyUnavailableException('No current grid frequency');
        }

        return $this->answer($state, $now);
    }

    /**
     * @return State
     */
    private function fetch(DateTimeImmutable $now): array
    {
        // The readings lag behind: ask for twice the window so that a full window ends at the newest reading
        $readings = $this->client->frequency(
            $this->region,
            $now->modify(sprintf('-%d seconds', 2 * $this->windowSeconds)),
            $now,
        );
        if ([] === $readings) {
            throw new RuntimeException('Energy-Charts returned no frequency readings');
        }
        $measuredAt = array_key_last($readings);
        // The API may ignore start and end and send the whole day
        $window = array_filter(
            $readings,
            fn(int $time): bool => $time > ($measuredAt - $this->windowSeconds),
            ARRAY_FILTER_USE_KEY,
        );

        return [
            'fetchedAt' => $now->getTimestamp(),
            'retryAt' => 0,
            'measuredAt' => $measuredAt,
            'hz' => $readings[$measuredAt],
            'minHz' => min($window),
            'maxHz' => max($window),
        ];
    }

    /**
     * @param State $state
     *
     * @return array{timestamp: string, hz: float, deviationMhz: int, minHz: float, maxHz: float, ageSeconds: int, scale: array{minHz: float, maxHz: float, normalMhz: int, fullReserveMhz: int}, attribution: string}
     */
    private function answer(array $state, DateTimeImmutable $now): array
    {
        return [
            'timestamp' => $this->time->format(new DateTimeImmutable('@' . $state['measuredAt'])),
            'hz' => round($state['hz'], 3),
            'deviationMhz' => (int) round(($state['hz'] - self::NOMINAL_HZ) * 1000),
            'minHz' => round($state['minHz'], 3),
            'maxHz' => round($state['maxHz'], 3),
            'ageSeconds' => max(0, $now->getTimestamp() - $state['measuredAt']),
            'scale' => [
                'minHz' => $this->scaleMinHz,
                'maxHz' => $this->scaleMaxHz,
                'normalMhz' => $this->normalMhz,
                'fullReserveMhz' => $this->fullReserveMhz,
            ],
            'attribution' => self::ATTRIBUTION,
        ];
    }

    /**
     * @return State an empty state if the cache holds nothing usable
     */
    private static function state(mixed $cached): array
    {
        $state = ['fetchedAt' => 0, 'retryAt' => 0, 'measuredAt' => 0, 'hz' => 0.0, 'minHz' => 0.0, 'maxHz' => 0.0];
        if (!is_array($cached)) {
            return $state;
        }
        foreach (['fetchedAt', 'retryAt', 'measuredAt'] as $key) {
            if (is_int($cached[$key] ?? null)) {
                $state[$key] = $cached[$key];
            }
        }
        foreach (['hz', 'minHz', 'maxHz'] as $key) {
            if (is_float($cached[$key] ?? null)) {
                $state[$key] = $cached[$key];
            }
        }

        return $state;
    }
}
