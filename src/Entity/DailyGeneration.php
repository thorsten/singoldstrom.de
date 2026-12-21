<?php

declare(strict_types=1);

namespace App\Entity;

use App\Daily\DailyFigures;
use App\Repository\DailyGenerationRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Estimated PV figures of one local day (Europe/Berlin), rebuilt from generation_estimate.
 */
#[ORM\Entity(repositoryClass: DailyGenerationRepository::class)]
#[ORM\Table(name: 'daily_generation')]
#[ORM\UniqueConstraint(name: 'uniq_daily_generation_day', columns: ['day'])]
class DailyGeneration
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $energyKwh = 0.0;

    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $peakKw = 0.0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public private(set) ?DateTimeImmutable $peakAt = null;

    #[ORM\Column]
    public private(set) int $greenMinutes = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public private(set) ?DateTimeImmutable $greenFrom = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public private(set) ?DateTimeImmutable $greenTo = null;

    #[ORM\Column]
    public private(set) bool $corrected = false;

    /** Energy from the weather model alone, before the satellite correction; null if unknown (see DailyCalculator) */
    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    public private(set) ?float $modelEnergyKwh = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public private(set) DateTimeImmutable $updatedAt;

    public function __construct(
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        public private(set) DateTimeImmutable $day,
        DateTimeImmutable $updatedAt,
    ) {
        $this->updatedAt = $updatedAt;
    }

    public function apply(DailyFigures $figures, DateTimeImmutable $updatedAt): void
    {
        $this->energyKwh = $figures->energyKwh;
        $this->peakKw = $figures->peakKw;
        $this->peakAt = self::time($figures->peakAt);
        $this->greenMinutes = $figures->greenMinutes;
        $this->greenFrom = self::time($figures->greenFrom);
        $this->greenTo = self::time($figures->greenTo);
        $this->corrected = $figures->corrected;
        $this->modelEnergyKwh = $figures->modelEnergyKwh;
        $this->updatedAt = $updatedAt;
    }

    private static function time(?int $timestamp): ?DateTimeImmutable
    {
        return null === $timestamp ? null : new DateTimeImmutable('@' . $timestamp);
    }
}
