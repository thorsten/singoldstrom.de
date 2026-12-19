<?php

declare(strict_types=1);

namespace App\Command;

use App\Api\LocalTime;
use App\Daily\DailyGenerationBuilder;
use App\Repository\GenerationEstimateRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:daily:rebuild', description: 'Rebuild the daily PV figures (records, CO2, downloads)')]
final readonly class DailyRebuildCommand
{
    public function __construct(
        private DailyGenerationBuilder $builder,
        private GenerationEstimateRepository $estimates,
        private LocalTime $time,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'First local day (YYYY-MM-DD), default: oldest estimate')]
        ?string $from = null,
        #[Option(description: 'Last local day (YYYY-MM-DD), default: today')]
        ?string $to = null,
    ): int {
        $first = $this->estimates->findFirstTimestamp();
        $start = null === $from
            ? $first?->setTimezone($this->time->zone)->setTime(0, 0)
            : $this->time->parseDate($from);
        $end = null === $to ? $this->time->today() : $this->time->parseDate($to);
        if (null !== $from && null === $start || null === $end) {
            $io->error('Datum im Format JJJJ-MM-TT angeben.');

            return Command::INVALID;
        }
        if (null === $start) {
            $io->success('Keine Schätzungen vorhanden, nichts zu tun.');

            return Command::SUCCESS;
        }

        $count = $this->builder->rebuildRange($start, $end);
        $io->success(sprintf(
            '%d Tage neu berechnet (%s bis %s).',
            $count,
            $start->format('d.m.Y'),
            $end->format('d.m.Y'),
        ));

        return Command::SUCCESS;
    }
}
