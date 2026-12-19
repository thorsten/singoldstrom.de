<?php

declare(strict_types=1);

namespace App\Mastr;

use App\Enum\Orientation;
use App\Enum\PvLocation;
use App\Enum\PvUsage;
use App\Enum\TiltClass;
use App\Enum\UnitStatus;
use DateTimeImmutable;

/**
 * One solar unit as written by app:mastr:extract and read by the import endpoint.
 * Contains no personal data: no street, and of the operator only whether it is an organisation and, only then, its
 * company name. A unit name is only kept for municipal operators, which are organisations
 * (see app.mastr.municipal_operators).
 */
final readonly class PvUnitRecord
{
    public function __construct(
        public string $mastrNumber,
        public float $grossKwp,
        public float $netKw,
        public ?DateTimeImmutable $commissionedAt,
        public ?DateTimeImmutable $decommissionedAt,
        public UnitStatus $status,
        public PvLocation $location,
        public Orientation $orientation,
        public TiltClass $tilt,
        public PvUsage $usage,
        public string $postalCode,
        public string $city,
        public ?string $district,
        public string $municipalityKey,
        public ?float $latitude,
        public ?float $longitude,
        public ?string $locationNumber = null,
        public ?MunicipalUnit $municipal = null,
        public Operator $operator = new Operator(),
    ) {}

    public function withOperator(Operator $operator): self
    {
        return clone($this, ['operator' => $operator]);
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @throws InvalidRecordException
     */
    public static function fromArray(array $data): self
    {
        $reader = new RecordReader($data);

        return new self(
            mastrNumber: $reader->requiredString('mastrNumber'),
            grossKwp: $reader->float('grossKwp') ?? 0.0,
            netKw: $reader->float('netKw') ?? 0.0,
            commissionedAt: $reader->date('commissionedAt'),
            decommissionedAt: $reader->date('decommissionedAt'),
            status: $reader->enum('status', UnitStatus::class, UnitStatus::Operating),
            location: $reader->enum('location', PvLocation::class, PvLocation::Other),
            orientation: $reader->enum('orientation', Orientation::class, Orientation::Unknown),
            tilt: $reader->enum('tilt', TiltClass::class, TiltClass::Unknown),
            usage: $reader->enum('usage', PvUsage::class, PvUsage::Unknown),
            postalCode: $reader->string('postalCode') ?? '',
            city: $reader->string('city') ?? '',
            district: $reader->string('district'),
            municipalityKey: $reader->string('municipalityKey') ?? '',
            latitude: $reader->float('latitude'),
            longitude: $reader->float('longitude'),
            municipal: $reader->bool('municipal') ? new MunicipalUnit($reader->string('municipalName')) : null,
            operator: Operator::fromReader($reader),
        );
    }

    /**
     * @return array<string, scalar|null>
     */
    public function toArray(): array
    {
        return [
            'mastrNumber' => $this->mastrNumber,
            'grossKwp' => $this->grossKwp,
            'netKw' => $this->netKw,
            'commissionedAt' => $this->commissionedAt?->format('Y-m-d'),
            'decommissionedAt' => $this->decommissionedAt?->format('Y-m-d'),
            'status' => $this->status->value,
            'location' => $this->location->value,
            'orientation' => $this->orientation->value,
            'tilt' => $this->tilt->value,
            'usage' => $this->usage->value,
            'postalCode' => $this->postalCode,
            'city' => $this->city,
            'district' => $this->district,
            'municipalityKey' => $this->municipalityKey,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'municipal' => null !== $this->municipal,
            'municipalName' => $this->municipal?->name,
            ...$this->operator->toArray(),
        ];
    }
}
