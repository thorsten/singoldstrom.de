<?php

declare(strict_types=1);

namespace App\Command;

use App\Plants\PlantProvider;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lists every unit the plant map would show as its own point, so the operator can check the list before it goes
 * public. Shows exactly the fields of /api/plants, nothing else.
 */
#[AsCommand(
    name: 'app:plants:list',
    description: 'Lists the units shown as single points on the plant map (for review before publishing)',
)]
final readonly class PlantsListCommand
{
    private const array LABELS = [
        'pv-roof' => 'PV-Dach',
        'pv-ground' => 'PV-Freifläche',
        'hydro' => 'Wasserkraft',
        'storage' => 'Batteriespeicher',
    ];

    public function __construct(
        private PlantProvider $plants,
    ) {}

    public function __invoke(SymfonyStyle $io): int
    {
        $collection = $this->plants->featureCollection();
        $rows = [];
        foreach ($this->plants->points() as $plant) {
            $rows[] = [
                self::LABELS[$plant['kind']->value] ?? $plant['kind']->value,
                self::number($plant['kw']) . ' kW',
                null === $plant['kwh'] ? '' : self::number($plant['kwh']) . ' kWh',
                $plant['name'] ?? 'privat',
                $plant['municipal'] ? 'ja' : '',
                $plant['commissioned'] ?? '',
                $plant['id'],
                sprintf('%.5f, %.5f', $plant['latitude'], $plant['longitude']),
            ];
        }

        $io->table([
            'Typ',
            'Leistung',
            'Kapazität',
            'Betreiber',
            'Stadt',
            'In Betrieb seit',
            'MaStR-Nr.',
            'Koordinaten',
        ], $rows);
        $aggregate = $collection['aggregate'];
        $io->text(sprintf(
            '%d Anlagen einzeln. Ortsteile gibt es im MaStR nicht; alles andere zählt im Aggregat.',
            count($rows),
        ));
        $io->text(sprintf(
            'Aggregat Stadtgebiet: PV %d Anlagen (%s kW), Speicher %d (%s kWh), Wasserkraft %d (%s kW)',
            $aggregate['pv']['units'],
            self::number($aggregate['pv']['kw']),
            $aggregate['storage']['units'],
            self::number($aggregate['storage']['kwh']),
            $aggregate['hydro']['units'],
            self::number($aggregate['hydro']['kw']),
        ));

        return Command::SUCCESS;
    }

    private static function number(float $value): string
    {
        return number_format($value, 1, ',', '.');
    }
}
