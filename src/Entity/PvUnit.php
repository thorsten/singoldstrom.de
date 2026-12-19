<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Orientation;
use App\Enum\PvLocation;
use App\Enum\PvUsage;
use App\Enum\TiltClass;
use App\Enum\UnitStatus;
use App\Mastr\PvUnitRecord;
use App\Repository\PvUnitRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PvUnitRepository::class)]
#[ORM\Table(name: 'pv_unit')]
#[ORM\Index(name: 'idx_pv_unit_status', columns: ['status'])]
class PvUnit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    public private(set) string $mastrNumber;

    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $grossKwp = 0.0;

    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $netKw = 0.0;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public private(set) ?DateTimeImmutable $commissionedAt = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public private(set) ?DateTimeImmutable $decommissionedAt = null;

    #[ORM\Column(length: 32, enumType: UnitStatus::class)]
    public private(set) UnitStatus $status = UnitStatus::Operating;

    #[ORM\Column(length: 16, enumType: PvLocation::class)]
    public private(set) PvLocation $location = PvLocation::Other;

    #[ORM\Column(length: 16, enumType: Orientation::class)]
    public private(set) Orientation $orientation = Orientation::Unknown;

    #[ORM\Column(length: 16, enumType: TiltClass::class)]
    public private(set) TiltClass $tilt = TiltClass::Unknown;

    #[ORM\Column(name: 'pv_usage', length: 16, enumType: PvUsage::class)]
    public private(set) PvUsage $usage = PvUsage::Unknown;

    #[ORM\Column(length: 10)]
    public private(set) string $postalCode = '';

    #[ORM\Column(length: 100)]
    public private(set) string $city = '';

    #[ORM\Column(length: 100, nullable: true)]
    public private(set) ?string $district = null;

    #[ORM\Column(length: 12)]
    public private(set) string $municipalityKey = '';

    #[ORM\Column(nullable: true)]
    public private(set) ?float $latitude = null;

    #[ORM\Column(nullable: true)]
    public private(set) ?float $longitude = null;

    /** Operated by the city or one of its municipal companies (app.mastr.municipal_operators) */
    #[ORM\Column(options: ['default' => false])]
    public private(set) bool $municipal = false;

    /** Unit name from the register, only for municipal units */
    #[ORM\Column(length: 120, nullable: true)]
    public private(set) ?string $municipalName = null;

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

    public static function fromRecord(PvUnitRecord $record, DateTimeImmutable $importedAt): self
    {
        $unit = new self($record->mastrNumber, $importedAt);
        $unit->apply($record, $importedAt);

        return $unit;
    }

    public function apply(PvUnitRecord $record, DateTimeImmutable $importedAt): void
    {
        $this->grossKwp = $record->grossKwp;
        $this->netKw = $record->netKw;
        $this->commissionedAt = $record->commissionedAt;
        $this->decommissionedAt = $record->decommissionedAt;
        $this->status = $record->status;
        $this->location = $record->location;
        $this->orientation = $record->orientation;
        $this->tilt = $record->tilt;
        $this->usage = $record->usage;
        $this->postalCode = $record->postalCode;
        $this->city = $record->city;
        $this->district = $record->district;
        $this->municipalityKey = $record->municipalityKey;
        $this->latitude = $record->latitude;
        $this->longitude = $record->longitude;
        $this->municipal = null !== $record->municipal;
        $this->municipalName = $record->municipal?->name;
        $this->operatorOrganisation = $record->operator->organisation;
        $this->operatorName = $record->operator->name;
        $this->importedAt = $importedAt;
    }
}
