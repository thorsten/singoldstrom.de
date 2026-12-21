<?php

declare(strict_types=1);

namespace App\Command;

use App\Charging\Tariff\ChargingTariffExtractor;
use App\Charging\Tariff\TariffRecord;
use RuntimeException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;

#[AsCommand(
    name: 'app:charging:tariffs:extract',
    description: 'Reads the ad hoc tariffs of the live charge points from MobiData BW and writes charging-tariffs.json',
)]
final readonly class ChargingTariffExtractCommand
{
    public function __construct(
        private ChargingTariffExtractor $extractor,
        private ClockInterface $clock,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Output file')]
        string $output = 'charging-tariffs.json',
    ): int {
        try {
            $result = $this->extractor->extract();
        } catch (RuntimeException|HttpException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }
        // An empty file would be rejected by the import anyway; failing here makes the workflow red
        if ([] === $result['tariffs']) {
            $io->error(sprintf('No ad hoc tariff found for %d live charge points.', $result['livePoints']));

            return Command::FAILURE;
        }

        file_put_contents($output, json_encode(
            [
                'fetchedAt' => $this->clock->now()->format(DATE_ATOM),
                'tariffs' => array_map(
                    static fn(TariffRecord $record): array => $record->toArray(),
                    $result['tariffs'],
                ),
            ],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
        ));
        $io->success(sprintf(
            'Tariffs for %d of %d live charge points (%d pages of associations) written to %s',
            count($result['tariffs']),
            $result['livePoints'],
            $result['pages'],
            $output,
        ));

        return Command::SUCCESS;
    }
}
