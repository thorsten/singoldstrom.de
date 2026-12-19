<?php

declare(strict_types=1);

namespace App\Mastr;

use App\Enum\UnitStatus;
use DateTimeImmutable;

/**
 * One battery storage unit as written by app:mastr:extract. Coordinates only from the configured capacity on (the
 * register publishes them only above 30 kW); of the operator only the organisation flag and, only then, its name.
 */
final readonly class StorageUnitRecord
{
    public function __construct(
        public string $mastrNumber,
        public float $usableKwh,
        public float $powerKw,
        public ?DateTimeImmutable $commissionedAt,
        public ?DateTimeImmutable $decommissionedAt,
        public UnitStatus $status,
        public string $postalCode,
        public string $city,
        public ?string $district,
        public ?string $linkedPvUnitNumber,
        public ?float $latitude = null,
        public ?float $longitude = null,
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
            usableKwh: $reader->float('usableKwh') ?? 0.0,
            powerKw: $reader->float('powerKw') ?? 0.0,
            commissionedAt: $reader->date('commissionedAt'),
            decommissionedAt: $reader->date('decommissionedAt'),
            status: $reader->enum('status', UnitStatus::class, UnitStatus::Operating),
            postalCode: $reader->string('postalCode') ?? '',
            city: $reader->string('city') ?? '',
            district: $reader->string('district'),
            linkedPvUnitNumber: $reader->string('linkedPvUnitNumber'),
            latitude: $reader->float('latitude'),
            longitude: $reader->float('longitude'),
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
            'usableKwh' => $this->usableKwh,
            'powerKw' => $this->powerKw,
            'commissionedAt' => $this->commissionedAt?->format('Y-m-d'),
            'decommissionedAt' => $this->decommissionedAt?->format('Y-m-d'),
            'status' => $this->status->value,
            'postalCode' => $this->postalCode,
            'city' => $this->city,
            'district' => $this->district,
            'linkedPvUnitNumber' => $this->linkedPvUnitNumber,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            ...$this->operator->toArray(),
        ];
    }
}
