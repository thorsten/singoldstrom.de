<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\GridSignalRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Grid signals of one 15-minute step (UTC) from Energy-Charts: day-ahead price and renewable share of the load.
 */
#[ORM\Entity(repositoryClass: GridSignalRepository::class)]
#[ORM\Table(name: 'grid_signal')]
#[ORM\UniqueConstraint(name: 'uniq_grid_signal_timestamp', columns: ['timestamp'])]
class GridSignal
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    public private(set) ?float $priceEurMwh = null;

    /** Percent, 0–100 */
    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    public private(set) ?float $renewableShare = null;

    public function __construct(
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public private(set) DateTimeImmutable $timestamp,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public private(set) DateTimeImmutable $fetchedAt,
    ) {}

    public function recordPrice(float $price, DateTimeImmutable $at): void
    {
        $this->priceEurMwh = $price;
        $this->fetchedAt = $at;
    }

    public function recordRenewableShare(float $share, DateTimeImmutable $at): void
    {
        $this->renewableShare = $share;
        $this->fetchedAt = $at;
    }
}
