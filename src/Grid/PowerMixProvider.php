<?php

declare(strict_types=1);

namespace App\Grid;

use App\Api\LocalTime;
use App\Repository\GridMixRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The German power mix of the newest stored 15-minute step for /netz.
 */
final readonly class PowerMixProvider
{
    public const string ATTRIBUTION = 'Energy-Charts / Fraunhofer ISE (CC BY 4.0)';

    public function __construct(
        private GridMixRepository $mixes,
        private LocalTime $time,
        #[Autowire('%app.grid.mix_max_age_hours%')]
        private int $maxAgeHours,
    ) {}

    /**
     * @return array{timestamp: ?string, totalMw: ?float, renewableShare: ?float, groups: list<array{key: string, label: string, mw: float, share: float}>, attribution: string}
     */
    public function mix(): array
    {
        $latest = $this->mixes->findLatest();
        $total = null === $latest ? 0.0 : array_sum($latest->mix);
        $tooOld =
            null === $latest
            || ($this->time->now()->getTimestamp() - $latest->timestamp->getTimestamp()) > ($this->maxAgeHours * 3600);
        if (null === $latest || $tooOld || $total <= 0.0) {
            return [
                'timestamp' => null,
                'totalMw' => null,
                'renewableShare' => null,
                'groups' => [],
                'attribution' => self::ATTRIBUTION,
            ];
        }

        $groups = [];
        $renewable = 0.0;
        foreach (PowerMixGroups::LABELS as $key => $label) {
            $mw = $latest->mix[$key] ?? 0.0;
            if (in_array($key, PowerMixGroups::RENEWABLE, true)) {
                $renewable += $mw;
            }
            $groups[] = ['key' => $key, 'label' => $label, 'mw' => round($mw, 1), 'share' => round($mw / $total, 3)];
        }

        return [
            'timestamp' => $this->time->format($latest->timestamp),
            'totalMw' => round($total, 1),
            'renewableShare' => round($renewable / $total, 3),
            'groups' => $groups,
            'attribution' => self::ATTRIBUTION,
        ];
    }
}
