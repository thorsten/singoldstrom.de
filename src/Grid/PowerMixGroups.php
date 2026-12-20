<?php

declare(strict_types=1);

namespace App\Grid;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Sorts the production types of Energy-Charts (/public_power) into the groups shown on /netz.
 */
final readonly class PowerMixGroups
{
    /** In the order of the stacked bar on /netz: its colours are checked for this neighbourhood */
    public const array LABELS = [
        'solar' => 'Sonne',
        'hydro' => 'Wasser',
        'wind' => 'Wind',
        'biomass' => 'Biomasse',
        'coal' => 'Kohle',
        'gas' => 'Erdgas',
        'other' => 'Sonstige',
    ];
    public const array RENEWABLE = ['solar', 'wind', 'hydro', 'biomass'];
    private const string FALLBACK = 'other';

    /** @var array<string, string> series name => group key */
    private array $groupOf;

    /**
     * @param array<string, list<string>> $groups group key => series names
     * @param list<string> $ignored series that are no generation (load, trading, shares)
     */
    public function __construct(
        #[Autowire('%app.grid.mix_groups%')]
        array $groups,
        #[Autowire('%app.grid.mix_ignored%')]
        private array $ignored,
        private LoggerInterface $logger,
    ) {
        $groupOf = [];
        foreach ($groups as $key => $names) {
            foreach ($names as $name) {
                $groupOf[$name] = $key;
            }
        }
        $this->groupOf = $groupOf;
    }

    /**
     * @param array<string, ?float> $step series name => MW of one 15-minute step
     *
     * @return array<string, float>|null MW per group in the order of LABELS; null if a generation series has no value
     */
    public function group(array $step): ?array
    {
        $mix = array_fill_keys(array_keys(self::LABELS), 0.0);
        foreach ($step as $name => $value) {
            if (in_array($name, $this->ignored, true)) {
                continue;
            }
            if (null === $value) {
                return null;
            }
            $key = $this->groupOf[$name] ?? null;
            if (null === $key || !array_key_exists($key, $mix)) {
                $this->logger->warning('Unknown Energy-Charts production type {name} counted as other', [
                    'name' => $name,
                ]);
                $key = self::FALLBACK;
            }
            // Tiny negative values happen (own consumption at night); they are no generation
            $mix[$key] += max(0.0, $value);
        }

        return $mix;
    }
}
