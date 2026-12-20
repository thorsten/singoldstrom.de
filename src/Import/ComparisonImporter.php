<?php

declare(strict_types=1);

namespace App\Import;

use App\Entity\ComparisonCapacity;
use App\Repository\ComparisonCapacityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Part of the MaStR import: sums of PV capacity per area for the comparison "kWp per inhabitant". Stored sums are
 * only replaced when the payload has the "comparison" key at all (older extracts lack it).
 */
final readonly class ComparisonImporter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ComparisonCapacityRepository $capacities,
        private ClockInterface $clock,
    ) {}

    /**
     * @param array<array-key, mixed> $payload
     *
     * @return array<string, array{kwp: float, units: int}>|null by area key; null if the payload carries no sums
     *
     * @throws ImportRejectedException
     */
    public function parse(array $payload): ?array
    {
        if (!array_key_exists('comparison', $payload)) {
            return null;
        }
        $rows = $payload['comparison'];
        if (!is_array($rows)) {
            throw new ImportRejectedException('"comparison" must be a list.');
        }

        $sums = [];
        foreach ($rows as $row) {
            [$key, $sum] = self::row($row);
            if (array_key_exists($key, $sums)) {
                throw new ImportRejectedException(sprintf('"comparison" names the area "%s" twice.', $key));
            }
            $sums[$key] = $sum;
        }

        return $sums;
    }

    /**
     * @return array{string, array{kwp: float, units: int}}
     *
     * @throws ImportRejectedException
     */
    private static function row(mixed $row): array
    {
        $key = is_array($row) ? $row['key'] ?? null : null;
        $kwp = is_array($row) ? $row['kwp'] ?? null : null;
        $units = is_array($row) ? $row['units'] ?? null : null;

        if (!is_string($key) || '' === $key || strlen($key) > ComparisonCapacity::KEY_LENGTH) {
            throw new ImportRejectedException(sprintf(
                'Every row of "comparison" needs a "key" of at most %d characters.',
                ComparisonCapacity::KEY_LENGTH,
            ));
        }
        if (!is_int($kwp) && !is_float($kwp) || $kwp < 0 || !is_finite((float) $kwp)) {
            throw new ImportRejectedException(sprintf('"comparison" for "%s" needs a non-negative "kwp".', $key));
        }
        if (!is_int($units) || $units < 0) {
            throw new ImportRejectedException(sprintf(
                '"comparison" for "%s" needs a non-negative whole number of "units".',
                $key,
            ));
        }

        return [$key, ['kwp' => (float) $kwp, 'units' => $units]];
    }

    /**
     * @param array<string, array{kwp: float, units: int}>|null $sums
     */
    public function store(?array $sums): void
    {
        if (null === $sums) {
            return;
        }
        $now = $this->clock->now();
        $this->entityManager->wrapInTransaction(function () use ($sums, $now): void {
            $this->capacities->deleteAll();
            foreach ($sums as $key => $sum) {
                $this->entityManager->persist(new ComparisonCapacity((string) $key, $sum['kwp'], $sum['units'], $now));
            }
        });
    }
}
