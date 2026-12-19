<?php

declare(strict_types=1);

namespace App\Api;

use App\Enum\ImportType;
use App\Repository\EvShareRepository;
use App\Repository\ImportRunRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Electric car share per configured municipality (KBA), in config order; the first municipality is the city itself.
 */
final readonly class EvShareProvider
{
    /**
     * @param list<array{ags: string, name: string}> $municipalities
     */
    public function __construct(
        private EvShareRepository $rows,
        private ImportRunRepository $importRuns,
        #[Autowire('%app.ev_share.municipalities%')]
        private array $municipalities,
    ) {}

    /**
     * @return array{series: list<array{ags: string, name: string, points: list<array{period: string, share: float}>}>, fetchedAt: ?string, primaryAgs: ?string}
     */
    public function evShare(): array
    {
        $points = [];
        foreach ($this->rows->findAllOrdered() as $row) {
            $points[$row->ags][] = ['period' => $row->period->format('Y-m'), 'share' => $row->sharePercent];
        }
        $run = $this->importRuns->findLatestSuccessful(ImportType::EvShare);
        $fetchedAt = $run?->finishedAt ?? $run?->startedAt;

        return [
            'series' => array_map(static fn(array $municipality): array => [
                'ags' => $municipality['ags'],
                'name' => $municipality['name'],
                'points' => $points[$municipality['ags']] ?? [],
            ], $this->municipalities),
            'fetchedAt' => $fetchedAt?->format('Y-m-d'),
            'primaryAgs' => $this->municipalities[0]['ags'] ?? null,
        ];
    }
}
