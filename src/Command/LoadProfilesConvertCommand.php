<?php

declare(strict_types=1);

namespace App\Command;

use App\Consumption\LoadProfileConverter;
use RuntimeException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:load-profiles:convert',
    description: 'Converts the BDEW 2025 load profile Excel file (H25, G25) into config/load-profiles/bdew-2025.json',
)]
final readonly class LoadProfilesConvertCommand
{
    public function __construct(
        private LoadProfileConverter $converter,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'BDEW Excel file (keep it in var/slp/, never commit it)')]
        string $source,
        #[Option(description: 'Output file')]
        string $output = 'config/load-profiles/bdew-2025.json',
    ): int {
        try {
            $profiles = $this->converter->convert($source);
        } catch (RuntimeException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        if (!is_dir(dirname($output))) {
            mkdir(dirname($output), 0o775, true);
        }
        file_put_contents($output, json_encode([
            'meta' => [
                'source' => 'BDEW Standardlastprofile Strom 2025 (H25, G25), veröffentlicht am 18.03.2025',
                'unit' => 'kWh per quarter hour',
                'normalizedTo' => 1_000_000,
            ],
            'profiles' => $profiles,
        ], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)
            . "\n");

        $io->success(sprintf('Wrote %s', $output));

        return Command::SUCCESS;
    }
}
