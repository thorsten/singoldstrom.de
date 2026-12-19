<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\EvShareRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Share of electric cars (BEV, plug-in hybrid, fuel cell) among all cars of a municipality, per KBA reporting date.
 */
#[ORM\Entity(repositoryClass: EvShareRepository::class)]
#[ORM\Table(name: 'ev_share')]
#[ORM\UniqueConstraint(name: 'uniq_ev_share_ags_period', columns: ['ags', 'period'])]
class EvShare
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(length: 8)]
    public private(set) string $ags;

    /** First day of the reporting month */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    public private(set) DateTimeImmutable $period;

    #[ORM\Column(length: 100)]
    public private(set) string $municipality = '';

    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $sharePercent = 0.0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public private(set) DateTimeImmutable $fetchedAt;

    public function __construct(string $ags, DateTimeImmutable $period, DateTimeImmutable $fetchedAt)
    {
        $this->ags = $ags;
        $this->period = $period;
        $this->fetchedAt = $fetchedAt;
    }

    public function update(string $municipality, float $sharePercent, DateTimeImmutable $fetchedAt): void
    {
        $this->municipality = $municipality;
        $this->sharePercent = $sharePercent;
        $this->fetchedAt = $fetchedAt;
    }
}
