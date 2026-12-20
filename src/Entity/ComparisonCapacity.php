<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ComparisonCapacityRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Installed PV capacity of one area of the comparison "kWp per inhabitant" as a sum from the MaStR extract. The key
 * is a Gemeindeschlüssel (eight digits) or the first five digits of it for a district. No single unit is stored.
 */
#[ORM\Entity(repositoryClass: ComparisonCapacityRepository::class)]
#[ORM\Table(name: 'comparison_capacity')]
#[ORM\UniqueConstraint(name: 'uniq_comparison_capacity_area_key', columns: ['area_key'])]
class ComparisonCapacity
{
    public const int KEY_LENGTH = 8;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column(length: self::KEY_LENGTH)]
        public private(set) string $areaKey,
        #[ORM\Column(type: Types::FLOAT)]
        public private(set) float $kwp,
        #[ORM\Column(type: Types::INTEGER)]
        public private(set) int $units,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public private(set) DateTimeImmutable $importedAt,
    ) {}
}
