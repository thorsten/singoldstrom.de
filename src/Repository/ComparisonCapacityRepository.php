<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ComparisonCapacity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ComparisonCapacity>
 */
class ComparisonCapacityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ComparisonCapacity::class);
    }

    public function deleteAll(): void
    {
        $this->createQueryBuilder('c')->delete()->getQuery()->execute();
    }
}
