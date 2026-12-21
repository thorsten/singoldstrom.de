<?php

declare(strict_types=1);

namespace App\Charging\Tariff;

use App\Charging\Live\OcpiValues;
use App\Mastr\InvalidRecordException;
use DateTimeImmutable;

/** Ad hoc price of one charge point, as extracted in GitHub Actions and posted to the import endpoint */
final readonly class TariffRecord
{
    /** Above this a price per kWh is taken for a data error */
    public const float MAX_ENERGY_PRICE = 5.0;

    public function __construct(
        public string $evseId,
        /** EUR per kWh as delivered: net unless $taxIncluded */
        public float $energyPrice,
        /** 7.0 or 19.0; null if the source does not state the tax */
        public ?float $vatPercent,
        public bool $taxIncluded,
        /** The tariff also charges by time (blocking fee); the amount is not reliable in the source */
        public bool $timeFee,
        public DateTimeImmutable $updatedAt,
    ) {}

    /**
     * @param array<array-key, mixed> $row
     *
     * @throws InvalidRecordException
     */
    public static function fromArray(array $row): self
    {
        $evseId = $row['evseId'] ?? null;
        if (!is_string($evseId) || '' === $evseId || strlen($evseId) > 64) {
            throw new InvalidRecordException('evseId missing or too long');
        }
        $price = $row['energyPrice'] ?? null;
        if (!is_int($price) && !is_float($price) || $price <= 0 || $price > self::MAX_ENERGY_PRICE) {
            throw new InvalidRecordException(sprintf('%s: energyPrice out of range', $evseId));
        }
        $vat = $row['vatPercent'] ?? null;
        if (null !== $vat && !is_int($vat) && !is_float($vat)) {
            throw new InvalidRecordException(sprintf('%s: vatPercent is not a number', $evseId));
        }
        $updatedAt = OcpiValues::time($row['updatedAt'] ?? null);
        if (null === $updatedAt) {
            throw new InvalidRecordException(sprintf('%s: updatedAt missing', $evseId));
        }

        return new self(
            $evseId,
            (float) $price,
            null === $vat ? null : (float) $vat,
            true === ($row['taxIncluded'] ?? null),
            true === ($row['timeFee'] ?? null),
            $updatedAt,
        );
    }

    /**
     * @return array{evseId: string, energyPrice: float, vatPercent: ?float, taxIncluded: bool, timeFee: bool, updatedAt: string}
     */
    public function toArray(): array
    {
        return [
            'evseId' => $this->evseId,
            'energyPrice' => $this->energyPrice,
            'vatPercent' => $this->vatPercent,
            'taxIncluded' => $this->taxIncluded,
            'timeFee' => $this->timeFee,
            'updatedAt' => $this->updatedAt->format(DATE_ATOM),
        ];
    }
}
