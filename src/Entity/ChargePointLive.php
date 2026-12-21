<?php

declare(strict_types=1);

namespace App\Entity;

use App\Charging\Live\LiveChargePoint;
use App\Enum\ChargePointStatus;
use App\Repository\ChargePointLiveRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Current status of one public charge point from MobiData BW (OCPDB). Coordinates are stored as delivered; the API
 * rounds them for points without a register station.
 */
#[ORM\Entity(repositoryClass: ChargePointLiveRepository::class)]
#[ORM\Table(name: 'charge_point_live')]
#[ORM\UniqueConstraint(name: 'uniq_charge_point_live_evse', columns: ['evse_id'])]
class ChargePointLive
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(length: 64)]
    public private(set) string $source = '';

    #[ORM\Column(length: 64)]
    public private(set) string $locationId = '';

    #[ORM\Column(length: 255)]
    public private(set) string $operator = '';

    #[ORM\Column(length: 255)]
    public private(set) string $street = '';

    #[ORM\Column]
    public private(set) float $latitude = 0.0;

    #[ORM\Column]
    public private(set) float $longitude = 0.0;

    #[ORM\Column(nullable: true)]
    public private(set) ?float $maxPowerKw = null;

    #[ORM\Column(length: 16, enumType: ChargePointStatus::class)]
    public private(set) ChargePointStatus $status = ChargePointStatus::Unknown;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public private(set) ?DateTimeImmutable $statusSince = null;

    #[ORM\Column(length: 64, nullable: true)]
    public private(set) ?string $stationExternalId = null;

    public function __construct(
        #[ORM\Column(length: 64)]
        public private(set) string $evseId,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public private(set) DateTimeImmutable $fetchedAt,
    ) {}

    public function record(LiveChargePoint $point, ?string $stationExternalId, DateTimeImmutable $fetchedAt): void
    {
        $this->source = $point->source;
        $this->locationId = $point->locationId;
        $this->operator = mb_substr($point->operator, 0, 255);
        $this->street = mb_substr($point->street, 0, 255);
        $this->latitude = $point->latitude;
        $this->longitude = $point->longitude;
        $this->maxPowerKw = $point->maxPowerKw;
        $this->status = $point->status;
        $this->statusSince = $point->statusSince;
        $this->stationExternalId = $stationExternalId;
        $this->fetchedAt = $fetchedAt;
    }

    /** No answer for too long: the stored status is no longer meaningful */
    public function markUnknown(): void
    {
        $this->status = ChargePointStatus::Unknown;
        $this->statusSince = null;
    }
}
