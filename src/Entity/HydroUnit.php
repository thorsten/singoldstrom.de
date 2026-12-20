<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\UnitStatus;
use App\Mastr\HydroUnitRecord;
use App\Repository\HydroUnitRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Hydropower unit from the MaStR (EinheitenWasser). Basis for the plant map and the hydropower estimate (Phase 9).
 */
#[ORM\Entity(repositoryClass: HydroUnitRepository::class)]
#[ORM\Table(name: 'hydro_unit')]
#[ORM\UniqueConstraint(name: 'uniq_hydro_unit_mastr_number', columns: ['mastr_number'])]
class HydroUnit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(length: 20)]
    public private(set) string $mastrNumber;

    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $grossKw = 0.0;

    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $netKw = 0.0;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public private(set) ?DateTimeImmutable $commissionedAt = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public private(set) ?DateTimeImmutable $decommissionedAt = null;

    #[ORM\Column(length: 32, enumType: UnitStatus::class)]
    public private(set) UnitStatus $status = UnitStatus::Operating;

    #[ORM\Column(length: 10)]
    public private(set) string $postalCode = '';

    #[ORM\Column(length: 100)]
    public private(set) string $city = '';

    /** Only from 30 kW on, like in the register */
    #[ORM\Column(nullable: true)]
    public private(set) ?float $latitude = null;

    #[ORM\Column(nullable: true)]
    public private(set) ?float $longitude = null;

    /** Operator is an organisation without personal reference (docs/DECISIONS.md); unknown counts as natural person */
    #[ORM\Column(options: ['default' => false])]
    public private(set) bool $operatorOrganisation = false;

    /** Company name of the operator, only for organisations; never the name of a natural person */
    #[ORM\Column(length: 200, nullable: true)]
    public private(set) ?string $operatorName = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public private(set) DateTimeImmutable $importedAt;

    public function __construct(string $mastrNumber, DateTimeImmutable $importedAt)
    {
        $this->mastrNumber = $mastrNumber;
        $this->importedAt = $importedAt;
    }

    public static function fromRecord(HydroUnitRecord $record, DateTimeImmutable $importedAt): self
    {
        $unit = new self($record->mastrNumber, $importedAt);
        $unit->apply($record, $importedAt);

        return $unit;
    }

    /**
     * Whether the unit was in operation on the given day. Without a commissioning date it counts as long in
     * operation. A unit that is out of operation for good without a date never counts, because nobody knows since
     * when; a unit that only pauses today still counts, so a pause does not change the years already published.
     */
    public function operatedOn(DateTimeImmutable $day): bool
    {
        if (UnitStatus::Planned === $this->status) {
            return false;
        }
        $date = $day->format('Y-m-d');
        if (null !== $this->commissionedAt && $this->commissionedAt->format('Y-m-d') > $date) {
            return false;
        }
        if (null === $this->decommissionedAt) {
            return UnitStatus::Decommissioned !== $this->status;
        }

        return $this->decommissionedAt->format('Y-m-d') > $date;
    }

    public function apply(HydroUnitRecord $record, DateTimeImmutable $importedAt): void
    {
        $this->grossKw = $record->grossKw;
        $this->netKw = $record->netKw;
        $this->commissionedAt = $record->commissionedAt;
        $this->decommissionedAt = $record->decommissionedAt;
        $this->status = $record->status;
        $this->postalCode = $record->postalCode;
        $this->city = $record->city;
        $this->latitude = $record->latitude;
        $this->longitude = $record->longitude;
        $this->operatorOrganisation = $record->operator->organisation;
        $this->operatorName = $record->operator->name;
        $this->importedAt = $importedAt;
    }
}
