<?php

declare(strict_types=1);

namespace App\Command;

use App\Hydro\DesignFlowCalibrator;
use App\Hydro\GkdDailyParser;
use App\Hydro\HydroConfig;
use RuntimeException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:hydro:calibrate',
    description: 'Computes the design flow of a gauge from GKD daily values, for app.hydro.gauges.<gauge>.design_flow',
)]
final readonly class HydroCalibrateCommand
{
    public function __construct(
        private HydroConfig $config,
        private GkdDailyParser $parser,
        private DesignFlowCalibrator $calibrator,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Key of the gauge in app.hydro.gauges')]
        string $gauge,
        #[Argument(description: 'GKD download with daily values (ISO 8859-1)')]
        string $file,
    ): int {
        $known = array_column($this->config->gauges(), 'name', 'key');
        if (!array_key_exists($gauge, $known)) {
            $io->error(sprintf('Unknown gauge "%s". Configured: %s', $gauge, implode(', ', array_keys($known))));

            return Command::FAILURE;
        }
        $content = is_file($file) ? file_get_contents($file) : false;
        if (false === $content) {
            $io->error(sprintf('Cannot read %s', $file));

            return Command::FAILURE;
        }

        try {
            $result = $this->calibrator->calibrate(
                $this->parser->parse(self::toUtf8($content)),
                (float) $this->config->fullLoadHours,
                $this->config->calibrationYears,
            );
        } catch (RuntimeException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->title(sprintf('%s: Ausbauabfluss für %d Volllaststunden', $known[$gauge], $this->config->fullLoadHours));
        $rows = [];
        foreach ($result->hoursByYear as $year => $hours) {
            $rows[] = [(string) $year, number_format($hours, 0, ',', '.')];
        }
        $io->table(['Jahr', 'Volllaststunden'], $rows);
        if ([] !== $result->skippedYears) {
            $io->warning('Ausgelassen (zu viele fehlende Tage): ' . implode(', ', $result->skippedYears));
        }
        $io->writeln(sprintf('design_flow: %s', rtrim(
            rtrim(number_format($result->designFlow, 4, '.', ''), '0'),
            '.',
        )));
        $io->writeln(sprintf(
            'Eintragen unter app.hydro.gauges.%s.design_flow in config/packages/singoldstrom.yaml.',
            $gauge,
        ));

        return Command::SUCCESS;
    }

    private static function toUtf8(string $content): string
    {
        $converted = mb_convert_encoding($content, 'UTF-8', 'ISO-8859-1');

        return false === $converted ? '' : $converted;
    }
}
