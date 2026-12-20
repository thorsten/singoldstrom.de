<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\GridForecastRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Forecast of solar generation and load of Germany for one step (UTC) from Energy-Charts. The two series may come on
 * different time grids, so either value can be missing.
 */
#[ORM\Entity(repositoryClass: GridForecastRepository::class)]
#[ORM\Table(name: 'grid_forecast')]
#[ORM\UniqueConstraint(name: 'uniq_grid_forecast_timestamp', columns: ['timestamp'])]
class GridForecast
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    public private(set) ?float $solarMw = null;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    public private(set) ?float $loadMw = null;

    public function __construct(
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public private(set) DateTimeImmutable $timestamp,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public private(set) DateTimeImmutable $fetchedAt,
    ) {}

    /**
     * A value the new answer lacks keeps what is stored: one series may fail while the other arrives.
     */
    public function record(?float $solarMw, ?float $loadMw, DateTimeImmutable $at): void
    {
        $this->solarMw = $solarMw ?? $this->solarMw;
        $this->loadMw = $loadMw ?? $this->loadMw;
        $this->fetchedAt = $at;
    }
}
