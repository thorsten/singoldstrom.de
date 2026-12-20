<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\GridMixRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Net public electricity generation of Germany for one 15-minute step (UTC) from Energy-Charts, summed into the
 * groups of App\Grid\PowerMixGroups. Only complete steps are stored.
 */
#[ORM\Entity(repositoryClass: GridMixRepository::class)]
#[ORM\Table(name: 'grid_mix')]
#[ORM\UniqueConstraint(name: 'uniq_grid_mix_timestamp', columns: ['timestamp'])]
class GridMix
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    /** @var array<string, float> group key => MW */
    #[ORM\Column(type: Types::JSON)]
    public private(set) array $mix = [];

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    public private(set) ?float $loadMw = null;

    public function __construct(
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public private(set) DateTimeImmutable $timestamp,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public private(set) DateTimeImmutable $fetchedAt,
    ) {}

    /**
     * @param array<string, float> $mix
     */
    public function record(array $mix, ?float $loadMw, DateTimeImmutable $at): void
    {
        $this->mix = $mix;
        $this->loadMw = $loadMw;
        $this->fetchedAt = $at;
    }
}
