<?php

declare(strict_types=1);

namespace App\Entity;

use App\Charging\Tariff\TariffRecord;
use App\Repository\ChargePointTariffRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ad hoc price of one charge point from MobiData BW (OCPDB), replaced by every weekly delivery. Only the energy
 * price is a figure; a time fee is only known to exist.
 */
#[ORM\Entity(repositoryClass: ChargePointTariffRepository::class)]
#[ORM\Table(name: 'charge_point_tariff')]
#[ORM\UniqueConstraint(name: 'uniq_charge_point_tariff_evse', columns: ['evse_id'])]
class ChargePointTariff
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(length: 64)]
    public private(set) string $evseId;

    /** EUR per kWh as delivered: net unless $taxIncluded */
    #[ORM\Column]
    public private(set) float $energyPrice;

    /** 7.0 or 19.0; null if the source does not state the tax */
    #[ORM\Column(nullable: true)]
    public private(set) ?float $vatPercent;

    #[ORM\Column]
    public private(set) bool $taxIncluded;

    #[ORM\Column]
    public private(set) bool $timeFee;

    /** When the operator last changed the tariff (UTC) */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public private(set) DateTimeImmutable $updatedAt;

    public function __construct(
        TariffRecord $record,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public private(set) DateTimeImmutable $fetchedAt,
    ) {
        $this->evseId = $record->evseId;
        $this->energyPrice = $record->energyPrice;
        $this->vatPercent = $record->vatPercent;
        $this->taxIncluded = $record->taxIncluded;
        $this->timeFee = $record->timeFee;
        // Stored like every other timestamp: UTC wall time in a zone-less DATETIME column
        $this->updatedAt = new DateTimeImmutable($record->updatedAt->format('Y-m-d H:i:s'));
    }
}
