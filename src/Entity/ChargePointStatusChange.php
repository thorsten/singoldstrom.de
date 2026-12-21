<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ChargePointStatus;
use App\Repository\ChargePointStatusChangeRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** One status change of a charge point; kept for app.charging.live_history_days, never published per point */
#[ORM\Entity(repositoryClass: ChargePointStatusChangeRepository::class)]
#[ORM\Table(name: 'charge_point_status_change')]
#[ORM\Index(name: 'idx_charge_point_status_change_evse', columns: ['evse_id', 'changed_at'])]
class ChargePointStatusChange
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 64)]
        public private(set) string $evseId,
        #[ORM\Column(length: 16, enumType: ChargePointStatus::class)]
        public private(set) ChargePointStatus $status,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public private(set) DateTimeImmutable $changedAt,
    ) {}
}
