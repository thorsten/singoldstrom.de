<?php

declare(strict_types=1);

namespace App\Mastr;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Areas of the comparison "kWp per inhabitant" (config app.comparison.areas): municipalities by their full
 * Gemeindeschlüssel (eight digits) and districts by its first five digits. For these areas the extract counts only
 * sums; no unit of another municipality is kept.
 */
final readonly class ComparisonAreas
{
    private const int MUNICIPALITY_KEY_LENGTH = 8;

    /** @var list<array{key: string, name: string, population: int, own: bool, district: bool}> */
    private array $areas;

    /**
     * @param list<array{key: string, name: string, population: int, own?: bool}> $areas
     */
    public function __construct(#[Autowire('%app.comparison.areas%')] array $areas)
    {
        $this->areas = array_map(static fn(array $area): array => [
            'key' => $area['key'],
            'name' => $area['name'],
            'population' => $area['population'],
            'own' => $area['own'] ?? false,
            'district' => self::MUNICIPALITY_KEY_LENGTH !== strlen($area['key']),
        ], $areas);
    }

    /**
     * @return list<array{key: string, name: string, population: int, own: bool, district: bool}>
     */
    public function all(): array
    {
        return $this->areas;
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_column($this->areas, 'key');
    }

    /**
     * Cheap string check on the raw XML before it is parsed. A hit only means "look closer".
     */
    public function mightMatch(string $xml): bool
    {
        return array_any($this->keys(), static fn(string $key): bool => str_contains($xml, $key));
    }

    /**
     * Every configured area the municipality belongs to: itself and its district.
     *
     * @return list<string>
     */
    public function matching(?string $municipalityKey): array
    {
        if (null === $municipalityKey || '' === $municipalityKey) {
            return [];
        }

        return array_values(array_filter($this->keys(), static fn(
            string $key,
        ): bool => self::MUNICIPALITY_KEY_LENGTH === strlen($key)
            ? $key === $municipalityKey
            : str_starts_with($municipalityKey, $key)));
    }
}
