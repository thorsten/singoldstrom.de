<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ChargingUsageHourRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Seconds per status of all charge points of one register station in one local hour of one day, condensed from
 * the status history. Published only as averages over many days (app.charging.usage_min_days).
 */
#[ORM\Entity(repositoryClass: ChargingUsageHourRepository::class)]
#[ORM\Table(name: 'charging_usage_hour')]
#[ORM\UniqueConstraint(name: 'uniq_charging_usage_hour', columns: ['station_external_id', 'usage_date', 'hour_of_day'])]
#[ORM\Index(name: 'idx_charging_usage_hour_day', columns: ['usage_date'])]
class ChargingUsageHour
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 64)]
        public private(set) string $stationExternalId,
        /** Calendar day in local time */
        #[ORM\Column(name: 'usage_date', type: Types::DATE_IMMUTABLE)]
        public private(set) DateTimeImmutable $day,
        /** Local hour 0–23 */
        #[ORM\Column(name: 'hour_of_day', type: Types::SMALLINT)]
        public private(set) int $hour,
        #[ORM\Column]
        public private(set) int $availableSeconds,
        #[ORM\Column]
        public private(set) int $occupiedSeconds,
        #[ORM\Column]
        public private(set) int $outOfServiceSeconds,
    ) {}
}
