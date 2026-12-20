<?php

declare(strict_types=1);

namespace App\Scenario;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reference year for the scenario sliders and the annual yield of municipal units (config/scenario/*.json,
 * written by app:scenario:build-reference). Hourly fleet yield per kWp and hourly consumption of the city, plus the
 * hourly yield per kW of an imagined wind turbine if the file has one. Returns null if the file is missing, broken
 * or inconsistent; a missing or broken wind series only drops the wind.
 */
final class ReferenceYear
{
    /** @var array{year: int, pvPerKwp: list<float>, consumptionKw: list<float>, windPerKw: ?list<float>}|false|null false = checked, unusable */
    private array|false|null $data = null;

    public function __construct(
        #[Autowire('%app.scenario.reference_file%')]
        private readonly string $file,
    ) {}

    /**
     * @return array{year: int, pvPerKwp: list<float>, consumptionKw: list<float>, windPerKw: ?list<float>}|null
     */
    public function load(): ?array
    {
        $this->data ??= $this->read() ?? false;

        return false === $this->data ? null : $this->data;
    }

    /** Sum of the hourly yield per kWp, i.e. kWh per kWp and year */
    public function specificYield(): ?float
    {
        $data = $this->load();

        return null === $data ? null : round(array_sum($data['pvPerKwp']), 2);
    }

    /**
     * @return array{year: int, pvPerKwp: list<float>, consumptionKw: list<float>, windPerKw: ?list<float>}|null
     */
    private function read(): ?array
    {
        $raw = is_file($this->file) ? json_decode((string) file_get_contents($this->file), true) : null;
        if (!is_array($raw) || !is_int($raw['year'] ?? null)) {
            return null;
        }

        $pv = self::numbers($raw['pvPerKwp'] ?? null);
        $consumption = self::numbers($raw['consumptionKw'] ?? null);
        if (null === $pv || null === $consumption || count($pv) !== count($consumption)) {
            return null;
        }

        $wind = self::numbers($raw['windPerKw'] ?? null);

        return [
            'year' => $raw['year'],
            'pvPerKwp' => $pv,
            'consumptionKw' => $consumption,
            'windPerKw' => null !== $wind && count($wind) === count($pv) ? $wind : null,
        ];
    }

    /**
     * @return list<float>|null
     */
    private static function numbers(mixed $values): ?array
    {
        if (!is_array($values)) {
            return null;
        }

        $numbers = [];
        foreach ($values as $value) {
            if (!is_int($value) && !is_float($value)) {
                return null;
            }
            $numbers[] = (float) $value;
        }

        return $numbers;
    }
}
