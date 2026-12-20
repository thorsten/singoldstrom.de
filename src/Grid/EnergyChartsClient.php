<?php

declare(strict_types=1);

namespace App\Grid;

use App\Enum\TrafficLight;
use DateTimeImmutable;
use RuntimeException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Energy-Charts API (Fraunhofer ISE): day-ahead price DE-LU, the forecast renewable share of the load and the Stromampel.
 * Power mix and grid frequency live in EnergyChartsGridClient.
 * Only API responses under CC BY 4.0 may be shown; other bidding zones are for private use only.
 */
final readonly class EnergyChartsClient
{
    public const string BASE_URL = EnergyChartsRequest::BASE_URL;
    public const string PRICE_PATH = '/price';
    public const string SHARE_PATH = '/ren_share_forecast';
    public const string SIGNAL_PATH = '/signal';
    public const string LICENSE_KEY = 'license_info';
    public const string TIME_KEY = 'unix_seconds';
    public const string PRICE_KEY = 'price';
    public const string SHARE_KEY = 'ren_share';
    public const string SIGNAL_KEY = 'signal';
    public const string REQUIRED_LICENSE = 'CC BY 4.0';
    public const string UNIT_KEY = 'unit';
    /** The price history divides by 10 to get ct/kWh; any other unit would show wrong numbers */
    public const string PRICE_UNIT = 'EUR / MWh';

    public function __construct(
        private HttpClientInterface $httpClient,
    ) {}

    /**
     * @return array<int, float> unix timestamp => €/MWh
     */
    public function prices(DateTimeImmutable $fromDay, DateTimeImmutable $toDay): array
    {
        $data = $this->get(self::PRICE_PATH, [
            'bzn' => 'DE-LU',
            'start' => $fromDay->format('Y-m-d'),
            'end' => $toDay->format('Y-m-d'),
        ]);
        $license = $data[self::LICENSE_KEY] ?? null;
        if (!is_string($license) || !str_contains($license, self::REQUIRED_LICENSE)) {
            throw new RuntimeException(sprintf(
                'Energy-Charts price licence is not %s: %s',
                self::REQUIRED_LICENSE,
                is_string($license) ? $license : 'missing',
            ));
        }
        $unit = $data[self::UNIT_KEY] ?? null;
        if (!is_string($unit) || !self::isPriceUnit($unit)) {
            throw new RuntimeException(sprintf(
                'Energy-Charts price unit is not %s: %s',
                self::PRICE_UNIT,
                is_string($unit) ? $unit : 'missing',
            ));
        }

        return self::series($data, self::PRICE_KEY);
    }

    /**
     * @return array<int, float> unix timestamp => percent
     */
    public function renewableShares(): array
    {
        return self::series($this->get(self::SHARE_PATH, ['country' => 'de']), self::SHARE_KEY);
    }

    /**
     * Stromampel for the current day only; the response has no licence field (CC BY 4.0 per Energy-Charts docs).
     *
     * @return array<int, int> unix timestamp => -1 (regional congestion), 0 red, 1 yellow, 2 green
     */
    public function trafficLights(string $postalCode): array
    {
        $data = $this->get(self::SIGNAL_PATH, ['country' => 'de', 'postal_code' => $postalCode]);

        $lights = [];
        foreach (self::series($data, self::SIGNAL_KEY) as $time => $value) {
            $signal = (int) $value;
            if ((float) $signal === $value && null !== TrafficLight::fromSignal($signal)) {
                $lights[$time] = $signal;
            }
        }

        return $lights;
    }

    /**
     * Spaces and case do not matter: "EUR / MWh" and "eur/mwh" are the same unit.
     */
    private static function isPriceUnit(string $unit): bool
    {
        $normalise = static fn(string $value): string => strtolower(str_replace(' ', '', $value));

        return $normalise($unit) === $normalise(self::PRICE_UNIT);
    }

    /**
     * @param array<string, string> $query
     *
     * @return array<array-key, mixed>
     */
    private function get(string $path, array $query): array
    {
        return new EnergyChartsRequest($this->httpClient)->get($path, $query);
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<int, float>
     */
    private static function series(array $data, string $key): array
    {
        $times = $data[self::TIME_KEY] ?? null;
        $values = $data[$key] ?? null;
        if (!is_array($times) || !is_array($values)) {
            throw new RuntimeException(sprintf('Energy-Charts response has no %s/%s', self::TIME_KEY, $key));
        }

        $series = [];
        foreach ($times as $index => $time) {
            $value = $values[$index] ?? null;
            if (is_int($time) && (is_int($value) || is_float($value))) {
                $series[$time] = (float) $value;
            }
        }

        return $series;
    }
}
