<?php

declare(strict_types=1);

namespace App\Entity;

use App\Market\MarketDayFigures;
use App\Repository\MarketDayRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Estimated market value of the town's solar power for one local calendar day (Europe/Berlin).
 */
#[ORM\Entity(repositoryClass: MarketDayRepository::class)]
#[ORM\Table(name: 'market_day')]
#[ORM\UniqueConstraint(name: 'uniq_market_day_date', columns: ['date'])]
class MarketDay
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $energyKwh = 0.0;

    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $valueEur = 0.0;

    #[ORM\Column(type: Types::INTEGER)]
    public private(set) int $negativeQuarterHours = 0;

    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $negativeEnergyKwh = 0.0;

    /** Share of the energy that has a price, 0–1 */
    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $pricedShare = 1.0;

    public function __construct(
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        public private(set) DateTimeImmutable $date,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public private(set) DateTimeImmutable $computedAt,
    ) {}

    public function record(MarketDayFigures $figures, DateTimeImmutable $at): void
    {
        $this->energyKwh = $figures->energyKwh;
        $this->valueEur = $figures->valueEur;
        $this->negativeQuarterHours = $figures->negativeQuarterHours;
        $this->negativeEnergyKwh = $figures->negativeEnergyKwh;
        $this->pricedShare = $figures->pricedShare;
        $this->computedAt = $at;
    }
}
