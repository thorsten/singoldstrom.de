<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Conversion factors for the rotating sentence below the live figure (energy per unit with source).
 */
final readonly class EquivalentsMeta
{
    /**
     * @param list<array{key: string, kwh: float|int, source: string}> $equivalents
     */
    public function __construct(
        #[Autowire('%app.equivalents%')]
        private array $equivalents,
    ) {}

    /**
     * @return list<array{key: string, kwh: float, source: string}>
     */
    public function equivalents(): array
    {
        return array_map(static fn(array $item): array => [
            'key' => $item['key'],
            'kwh' => (float) $item['kwh'],
            'source' => $item['source'],
        ], $this->equivalents);
    }
}
