<?php

declare(strict_types=1);

namespace App\Import;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Aggregated additions and removals of one MaStR import compared with the previous successful one.
 * Never contains single units.
 */
final readonly class UnitChanges
{
    private const array COUNTS = ['pvAdded', 'balconyAdded', 'pvRemoved', 'storageAdded', 'storageRemoved'];
    private const array CAPACITIES = [
        'pvAddedKwp',
        'balconyAddedKwp',
        'pvRemovedKwp',
        'storageAddedKwh',
        'storageRemovedKwh',
    ];

    public function __construct(
        public DateTimeImmutable $comparedTo,
        public int $pvAdded,
        public float $pvAddedKwp,
        public int $balconyAdded,
        public float $balconyAddedKwp,
        public int $pvRemoved,
        public float $pvRemovedKwp,
        public int $storageAdded,
        public float $storageAddedKwh,
        public int $storageRemoved,
        public float $storageRemovedKwh,
    ) {}

    /**
     * @return array<string, int|float|string>
     */
    public function toArray(): array
    {
        return [
            'comparedTo' => $this->comparedTo->format(DATE_ATOM),
            'pvAdded' => $this->pvAdded,
            'pvAddedKwp' => $this->pvAddedKwp,
            'balconyAdded' => $this->balconyAdded,
            'balconyAddedKwp' => $this->balconyAddedKwp,
            'pvRemoved' => $this->pvRemoved,
            'pvRemovedKwp' => $this->pvRemovedKwp,
            'storageAdded' => $this->storageAdded,
            'storageAddedKwh' => $this->storageAddedKwh,
            'storageRemoved' => $this->storageRemoved,
            'storageRemovedKwh' => $this->storageRemovedKwh,
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @throws InvalidArgumentException
     */
    public static function fromArray(array $data): self
    {
        $date = $data['comparedTo'] ?? null;
        $comparedTo = is_string($date) ? DateTimeImmutable::createFromFormat(DATE_ATOM, $date) : false;
        if (false === $comparedTo) {
            throw new InvalidArgumentException('Field "comparedTo" must be an ATOM timestamp.');
        }

        $counts = [];
        foreach (self::COUNTS as $key) {
            $value = $data[$key] ?? null;
            if (!is_int($value)) {
                throw new InvalidArgumentException(sprintf('Field "%s" must be an integer.', $key));
            }
            $counts[$key] = $value;
        }

        $capacities = [];
        foreach (self::CAPACITIES as $key) {
            $value = $data[$key] ?? null;
            if (!is_int($value) && !is_float($value)) {
                throw new InvalidArgumentException(sprintf('Field "%s" must be a number.', $key));
            }
            $capacities[$key] = (float) $value;
        }

        return new self(
            comparedTo: $comparedTo,
            pvAdded: $counts['pvAdded'],
            pvAddedKwp: $capacities['pvAddedKwp'],
            balconyAdded: $counts['balconyAdded'],
            balconyAddedKwp: $capacities['balconyAddedKwp'],
            pvRemoved: $counts['pvRemoved'],
            pvRemovedKwp: $capacities['pvRemovedKwp'],
            storageAdded: $counts['storageAdded'],
            storageAddedKwh: $capacities['storageAddedKwh'],
            storageRemoved: $counts['storageRemoved'],
            storageRemovedKwh: $capacities['storageRemovedKwh'],
        );
    }
}
