<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\UnitStatus;
use App\Mastr\StorageUnitRecord;
use App\Repository\StorageUnitRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: StorageUnitRepository::class)]
#[ORM\Table(name: 'storage_unit')]
class StorageUnit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    public private(set) string $mastrNumber;

    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $usableKwh = 0.0;

    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $powerKw = 0.0;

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

    #[ORM\Column(length: 100, nullable: true)]
    public private(set) ?string $district = null;

    #[ORM\Column(length: 20, nullable: true)]
    public private(set) ?string $linkedPvUnitNumber = null;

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

    public static function fromRecord(StorageUnitRecord $record, DateTimeImmutable $importedAt): self
    {
        $unit = new self($record->mastrNumber, $importedAt);
        $unit->apply($record, $importedAt);

        return $unit;
    }

    public function apply(StorageUnitRecord $record, DateTimeImmutable $importedAt): void
    {
        $this->usableKwh = $record->usableKwh;
        $this->powerKw = $record->powerKw;
        $this->commissionedAt = $record->commissionedAt;
        $this->decommissionedAt = $record->decommissionedAt;
        $this->status = $record->status;
        $this->postalCode = $record->postalCode;
        $this->city = $record->city;
        $this->district = $record->district;
        $this->linkedPvUnitNumber = $record->linkedPvUnitNumber;
        $this->latitude = $record->latitude;
        $this->longitude = $record->longitude;
        $this->operatorOrganisation = $record->operator->organisation;
        $this->operatorName = $record->operator->name;
        $this->importedAt = $importedAt;
    }
}
