<?php

declare(strict_types=1);

namespace App\Command;

use App\Mastr\CatalogMapper;
use App\Mastr\MastrExtractor;
use App\Mastr\MunicipalityFilter;
use App\Mastr\OperatorDirectory;
use App\Mastr\XmlElementStream;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Helps to fill app.mastr.municipal_operators and app.mastr.excluded_operators: lists the organisations that operate
 * solar units in the municipality. Natural persons are skipped while reading; nothing is stored.
 */
#[AsCommand(
    name: 'app:mastr:operators',
    description: 'Lists organisations operating solar units in the municipality (to fill app.mastr.municipal_operators)',
)]
final readonly class MastrOperatorsCommand
{
    public function __construct(
        private MastrExtractor $extractor,
        private CatalogMapper $catalogMapper,
        private MunicipalityFilter $filter,
        private OperatorDirectory $operators,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Export ZIP or directory with the unpacked XML files')]
        string $source,
    ): int {
        if (!file_exists($source)) {
            $io->error(sprintf('Source not found: %s', $source));

            return Command::FAILURE;
        }

        $catalog = $this->extractor->loadCatalog($source);
        $totals = $this->operatingUnitsByOperator($source, $this->catalogMapper->withCatalog($catalog));
        $found = $this->operators->lookup($source, $catalog, array_map(strval(...), array_keys($totals)));

        $rows = [];
        foreach ($totals as $number => $total) {
            $operator = $found[$number] ?? null;
            if (null === $operator || $operator['naturalPerson']) {
                continue;
            }
            $rows[] = [$number, $operator['name'], $total['units'], number_format($total['kwp'], 1, ',', '.')];
        }

        $io->table(['MaStR-Nummer', 'Name', 'Anlagen', 'kWp'], $rows);
        $io->note([
            'Copy the numbers of the city and its municipal companies into app.mastr.municipal_operators.',
            'Company names that contain names of persons: copy the number (never the name) into app.mastr.excluded_operators.',
        ]);

        return Command::SUCCESS;
    }

    /**
     * @return array<string, array{units: int, kwp: float}> operator number => operating units, largest first
     */
    private function operatingUnitsByOperator(string $source, CatalogMapper $mapper): array
    {
        $totals = [];
        foreach (XmlElementStream::files($source, 'EinheitenSolar') as $file) {
            foreach (XmlElementStream::read($file, 'EinheitSolar', $this->filter->mightMatch(...)) as $fields) {
                $operator = $fields['AnlagenbetreiberMastrNummer'] ?? '';
                if (
                    '' === $operator
                    || !$this->filter->matches($fields)
                    || !$mapper->status($fields['EinheitBetriebsstatus'] ?? null)->counts()
                ) {
                    continue;
                }
                $totals[$operator] ??= ['units' => 0, 'kwp' => 0.0];
                $totals[$operator]['units']++;
                $totals[$operator]['kwp'] += XmlElementStream::float($fields, 'Bruttoleistung') ?? 0.0;
            }
        }
        uasort($totals, static fn(array $a, array $b): int => $b['kwp'] <=> $a['kwp']);

        return $totals;
    }
}
