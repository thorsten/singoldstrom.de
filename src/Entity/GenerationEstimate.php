<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\GenerationEstimateRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Estimated PV output of the town for one 15-minute step (UTC).
 */
#[ORM\Entity(repositoryClass: GenerationEstimateRepository::class)]
#[ORM\Table(name: 'generation_estimate')]
#[ORM\UniqueConstraint(name: 'uniq_generation_estimate_timestamp', columns: ['timestamp'])]
class GenerationEstimate
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    /**
     * What the weather model said before the satellite correction replaced it; null for rows that were never corrected
     * and for rows the satellite created. Kept for the forecast accuracy on /methodik.
     */
    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    public private(set) ?float $modelKw = null;

    public function __construct(
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public private(set) DateTimeImmutable $timestamp,
        #[ORM\Column(type: Types::FLOAT)]
        public private(set) float $estimatedKw,
        #[ORM\Column(type: Types::FLOAT)]
        public private(set) float $irradianceWeighted,
        #[ORM\Column(length: 32)]
        public private(set) string $source,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public private(set) DateTimeImmutable $createdAt,
    ) {}

    /** Call before a satellite value replaces a model value; a later correction keeps the first model value */
    public function keepModel(): void
    {
        $this->modelKw ??= $this->estimatedKw;
    }

    public function update(
        float $estimatedKw,
        float $irradianceWeighted,
        string $source,
        DateTimeImmutable $createdAt,
    ): void {
        $this->estimatedKw = $estimatedKw;
        $this->irradianceWeighted = $irradianceWeighted;
        $this->source = $source;
        $this->createdAt = $createdAt;
    }
}
