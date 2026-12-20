<?php

declare(strict_types=1);

namespace App\Command;

use App\Scenario\ReferenceYearBuilder;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Writes the reference year for the scenario sliders. Needs network access (Open-Meteo archive) and the current
 * orientation buckets, so it runs locally; the resulting JSON file is committed.
 */
#[AsCommand(
    name: 'app:scenario:build-reference',
    description: 'Builds the reference year (hourly yield per kWp, consumption, wind yield per kW) for the scenario sliders',
)]
final readonly class ScenarioBuildReferenceCommand
{
    public function __construct(
        private ReferenceYearBuilder $builder,
        private ClockInterface $clock,
        #[Autowire('%app.scenario.reference_file%')]
        private string $referenceFile,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Calendar year (default: last year)')]
        ?int $year = null,
        #[Option(description: 'Output file (default: app.scenario.reference_file)')]
        ?string $output = null,
    ): int {
        $year ??= (int) $this->clock->now()->format('Y') - 1;
        $output ??= $this->referenceFile;

        try {
            $data = $this->builder->build($year);
        } catch (RuntimeException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        // The reason for a missing wind series is for the operator, not for the file
        $windError = $data['windError'] ?? null;
        unset($data['windError']);

        if (!is_dir(dirname($output))) {
            mkdir(dirname($output), 0o775, true);
        }
        file_put_contents($output, json_encode($data, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION) . "\n");

        $io->definitionList(
            ['Year' => (string) $year],
            ['Hours' => (string) count($data['pvPerKwp'])],
            ['Yield' => number_format(array_sum($data['pvPerKwp']), 0, ',', '.') . ' kWh/kWp'],
            ['Consumption' => number_format(array_sum($data['consumptionKw']) / 1000, 0, ',', '.') . ' MWh'],
            [
                'Wind' => isset($data['wind'])
                    ? sprintf(
                        '%s Volllaststunden, %d Stunden ohne Wert',
                        number_format($data['wind']['fullLoadHours'], 0, ',', '.'),
                        $data['wind']['missingHours'],
                    )
                    : 'nicht verfügbar',
            ],
        );
        $io->success(sprintf('Written %s', $output));
        if (null !== $windError) {
            $io->error(sprintf('Written without wind, the scenario page will have no wind slider: %s', $windError));

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
