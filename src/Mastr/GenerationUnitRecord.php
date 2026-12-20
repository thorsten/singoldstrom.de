<?php

declare(strict_types=1);

namespace App\Mastr;

use App\Enum\EnergyCarrier;
use App\Enum\UnitStatus;
use DateTimeImmutable;

/**
 * One generation unit that is neither solar nor hydropower (biomass, combustion, wind, geothermal) as written by
 * app:mastr:extract. No street; of the operator only the organisation flag and, only then, its name. A unit name is
 * only kept for municipal operators, which are organisations (see app.mastr.municipal_operators).
 */
final readonly class GenerationUnitRecord
{
    public function __construct(
        public string $mastrNumber,
        public EnergyCarrier $carrier,
        public float $grossKw,
        public float $netKw,
        public ?DateTimeImmutable $commissionedAt,
        public ?DateTimeImmutable $decommissionedAt,
        public UnitStatus $status,
        public string $postalCode,
        public string $city,
        public ?float $latitude,
        public ?float $longitude,
        public Operator $operator = new Operator(),
        /** Main fuel as the register names it („Klärgas“, „Erdgas, Erdölgas“); the carrier decides, this only explains */
        public ?string $fuel = null,
        public ?MunicipalUnit $municipal = null,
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
            carrier: $reader->enum('carrier', EnergyCarrier::class, EnergyCarrier::Other),
            grossKw: $reader->float('grossKw') ?? 0.0,
            netKw: $reader->float('netKw') ?? 0.0,
            commissionedAt: $reader->date('commissionedAt'),
            decommissionedAt: $reader->date('decommissionedAt'),
            status: $reader->enum('status', UnitStatus::class, UnitStatus::Operating),
            postalCode: $reader->string('postalCode') ?? '',
            city: $reader->string('city') ?? '',
            latitude: $reader->float('latitude'),
            longitude: $reader->float('longitude'),
            operator: Operator::fromReader($reader),
            fuel: $reader->string('fuel'),
            municipal: $reader->bool('municipal') ? new MunicipalUnit($reader->string('municipalName')) : null,
        );
    }

    /**
     * @return array<string, scalar|null>
     */
    public function toArray(): array
    {
        return [
            'mastrNumber' => $this->mastrNumber,
            'carrier' => $this->carrier->value,
            'grossKw' => $this->grossKw,
            'netKw' => $this->netKw,
            'commissionedAt' => $this->commissionedAt?->format('Y-m-d'),
            'decommissionedAt' => $this->decommissionedAt?->format('Y-m-d'),
            'status' => $this->status->value,
            'postalCode' => $this->postalCode,
            'city' => $this->city,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            ...$this->operator->toArray(),
            'fuel' => $this->fuel,
            'municipal' => null !== $this->municipal,
            'municipalName' => $this->municipal?->name,
        ];
    }
}
