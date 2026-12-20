<?php

declare(strict_types=1);

namespace App\Grid;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Energy-Charts API (Fraunhofer ISE) for the page /netz: grid frequency. The answer carries no licence field
 * (CC BY 4.0 per the Energy-Charts documentation).
 */
final readonly class EnergyChartsFrequencyClient
{
    public const string FREQUENCY_PATH = '/frequency';
    public const string FREQUENCY_KEY = 'data';
    public const string TIME_KEY = 'unix_seconds';

    /** A visitor waits for this request, so it must fail fast */
    private const int TIMEOUT_SECONDS = 5;
    /** Readings outside this range are measurement errors */
    private const float MIN_HZ = 45.0;
    private const float MAX_HZ = 55.0;

    public function __construct(
        private HttpClientInterface $httpClient,
    ) {}

    /**
     * Grid frequency, one reading per second. Without start and end the API sends the whole day; whether it honours
     * them is not confirmed, so callers must cut the window themselves.
     *
     * @return array<int, float> unix second => Hz, ordered by time
     */
    public function frequency(string $region, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $utc = new DateTimeZone('UTC');
        $data = new EnergyChartsRequest($this->httpClient)->get(
            self::FREQUENCY_PATH,
            [
                'region' => $region,
                'start' => $from->setTimezone($utc)->format('Y-m-d\TH:i\Z'),
                // Minute precision: round the end up so the newest readings are inside
                'end' => $to->setTimezone($utc)->modify('+59 seconds')->format('Y-m-d\TH:i\Z'),
            ],
            self::TIMEOUT_SECONDS,
        );
        $times = $data[self::TIME_KEY] ?? null;
        $values = $data[self::FREQUENCY_KEY] ?? null;
        if (!is_array($times) || !is_array($values)) {
            throw new RuntimeException(sprintf(
                'Energy-Charts response has no %s/%s',
                self::TIME_KEY,
                self::FREQUENCY_KEY,
            ));
        }

        $readings = [];
        foreach ($times as $index => $time) {
            $value = $values[$index] ?? null;
            if (!is_int($time) || !is_int($value) && !is_float($value)) {
                continue;
            }
            if ($value >= self::MIN_HZ && $value <= self::MAX_HZ) {
                $readings[$time] = (float) $value;
            }
        }
        ksort($readings);

        return $readings;
    }
}
