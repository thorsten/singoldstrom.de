<?php

declare(strict_types=1);

namespace App\Estimation;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Parses an Open-Meteo time series of global_tilted_irradiance (forecast and satellite API share the layout,
 * only the block name differs).
 */
final class IrradianceSeries
{
    public const string VARIABLE = 'global_tilted_irradiance';

    /**
     * Decodes several concurrent responses. Every status is read first: Symfony HttpClient throws on destruct for an
     * unchecked error response, and that exception would replace the one carrying Open-Meteo's reason.
     *
     * @param array<string, ResponseInterface> $responses
     *
     * @return array<string, array<array-key, mixed>>
     */
    public static function decodeAll(array $responses): array
    {
        foreach ($responses as $response) {
            $response->getStatusCode();
        }

        return array_map(self::decode(...), $responses);
    }

    /**
     * Decodes a JSON response. On an error status Open-Meteo explains the cause in "reason" (e.g. which rate limit
     * was hit); that text goes into the exception so the import run shows it.
     *
     * @return array<array-key, mixed>
     */
    public static function decode(ResponseInterface $response): array
    {
        $status = $response->getStatusCode();
        if ($status < 400) {
            return $response->toArray();
        }

        $body = json_decode($response->getContent(false), true);
        $reason = is_array($body) && is_string($body['reason'] ?? null) ? $body['reason'] : 'no reason given';

        $message = sprintf('Open-Meteo HTTP %d: %s', $status, $reason);

        throw in_array($status, [429, 503], true)
            ? new RetryableException($message, $status)
            : new RuntimeException($message);
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<int, float|null> unix timestamp (UTC) => GTI in W/m², null = no value
     */
    public static function parse(array $data, string $block): array
    {
        $series = $data[$block] ?? null;
        $times = is_array($series) ? $series['time'] ?? null : null;
        $values = is_array($series) ? $series[self::VARIABLE] ?? null : null;
        if (!is_array($times) || !is_array($values)) {
            throw new RuntimeException(sprintf('Open-Meteo response has no %s.%s', $block, self::VARIABLE));
        }

        $utc = new DateTimeZone('UTC');
        $result = [];
        foreach ($times as $index => $time) {
            $date = is_string($time) ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $time, $utc) : false;
            if (false === $date) {
                continue;
            }
            $value = $values[$index] ?? null;
            $result[$date->getTimestamp()] = is_int($value) || is_float($value) ? max(0.0, (float) $value) : null;
        }

        return $result;
    }

    /**
     * Keeps only the timestamps for which every plane has a value. A missing satellite scan on one plane must not
     * be read as darkness; at night the model estimate is 0 anyway, so skipping is safe.
     *
     * @param array<string, array<int, float|null>> $series plane key => timestamp => GTI
     *
     * @return array<string, array<int, float>>
     */
    public static function complete(array $series, int $until): array
    {
        $timestamps = null;
        foreach ($series as $values) {
            $present = array_keys(array_filter($values, static fn(?float $value): bool => null !== $value));
            $timestamps = null === $timestamps ? $present : array_values(array_intersect($timestamps, $present));
        }
        $keep = array_flip(array_filter($timestamps ?? [], static fn(int $timestamp): bool => $timestamp <= $until));

        $result = [];
        foreach ($series as $key => $values) {
            /** @var array<int, float> $filtered */
            $filtered = array_intersect_key($values, $keep);
            $result[$key] = $filtered;
        }

        return $result;
    }
}
