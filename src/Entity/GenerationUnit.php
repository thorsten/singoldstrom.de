<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\EnergyCarrier;
use App\Enum\UnitStatus;
use App\Mastr\GenerationUnitRecord;
use App\Repository\GenerationUnitRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Generation unit from the MaStR that is neither solar nor hydropower: biomass, combustion (combined heat and power),
 * wind, geothermal. Basis for the city's generation mix and the plant map (Phase 12).
 */
#[ORM\Entity(repositoryClass: GenerationUnitRepository::class)]
#[ORM\Table(name: 'generation_unit')]
#[ORM\UniqueConstraint(name: 'uniq_generation_unit_mastr_number', columns: ['mastr_number'])]
class GenerationUnit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(length: 20)]
    public private(set) string $mastrNumber;

    #[ORM\Column(length: 32, enumType: EnergyCarrier::class)]
    public private(set) EnergyCarrier $carrier = EnergyCarrier::Other;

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

    /** Main fuel as the register names it („Klärgas“); the carrier decides about renewable or fossil */
    #[ORM\Column(length: 64, nullable: true)]
    public private(set) ?string $fuel = null;

    /** Operated by the city or one of its municipal companies (app.mastr.municipal_operators) */
    #[ORM\Column(options: ['default' => false])]
    public private(set) bool $municipal = false;

    /** Unit name from the register, only for municipal units */
    #[ORM\Column(length: 120, nullable: true)]
    public private(set) ?string $municipalName = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public private(set) DateTimeImmutable $importedAt;

    public function __construct(string $mastrNumber, DateTimeImmutable $importedAt)
    {
        $this->mastrNumber = $mastrNumber;
        $this->importedAt = $importedAt;
    }

    public static function fromRecord(GenerationUnitRecord $record, DateTimeImmutable $importedAt): self
    {
        $unit = new self($record->mastrNumber, $importedAt);
        $unit->apply($record, $importedAt);

        return $unit;
    }

    /**
     * What burns, for the UI: the main fuel for biomass units („Klärgas“, „Biogas“), the carrier for everything else
     * („Erdgas“ rather than the register's „Erdgas, Erdölgas“).
     */
    public function fuelLabel(): string
    {
        return EnergyCarrier::Biomass === $this->carrier && null !== $this->fuel
            ? $this->fuel
            : $this->carrier->label();
    }

    public function apply(GenerationUnitRecord $record, DateTimeImmutable $importedAt): void
    {
        $this->carrier = $record->carrier;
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
        $this->fuel = $record->fuel;
        $this->municipal = null !== $record->municipal;
        $this->municipalName = $record->municipal?->name;
        $this->importedAt = $importedAt;
    }
}
