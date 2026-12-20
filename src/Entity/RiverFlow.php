<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\RiverFlowRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Discharge of a river gauge (HND Bayern) for the hydropower estimate. Written via DBAL by
 * RiverFlowRepository::upsert().
 */
#[ORM\Entity(repositoryClass: RiverFlowRepository::class)]
#[ORM\Table(name: 'river_flow')]
#[ORM\UniqueConstraint(name: 'uniq_river_flow_gauge_measured_at', columns: ['gauge', 'measured_at'])]
class RiverFlow
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    /** Key of the gauge in app.hydro.gauges */
    #[ORM\Column(length: 32)]
    public private(set) string $gauge;

    /** Time of the measurement, UTC */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public private(set) DateTimeImmutable $measuredAt;

    #[ORM\Column(name: 'flow_m3s', type: Types::FLOAT)]
    public private(set) float $flowM3s = 0.0;

    public function __construct(string $gauge, DateTimeImmutable $measuredAt, float $flowM3s)
    {
        $this->gauge = $gauge;
        $this->measuredAt = $measuredAt;
        $this->flowM3s = $flowM3s;
    }
}
