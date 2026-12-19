<?php

declare(strict_types=1);

namespace App\Command;

use App\Enum\ImportStatus;
use App\EvShare\EvShareUpdater;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:ev-share:fetch',
    description: 'Fetches the share of electric cars for the configured municipalities from the KBA',
)]
final readonly class EvShareFetchCommand
{
    public function __construct(
        private EvShareUpdater $updater,
    ) {}

    public function __invoke(SymfonyStyle $io): int
    {
        $run = $this->updater->update();
        if (ImportStatus::Success !== $run->status) {
            $io->error((string) $run->message);

            return Command::FAILURE;
        }

        if (null !== $run->message) {
            $io->warning($run->message);
        }
        $io->success(sprintf('%d rows', $run->rowCount));

        return Command::SUCCESS;
    }
}
