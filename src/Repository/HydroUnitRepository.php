<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\HydroUnit;
use App\Enum\UnitStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<HydroUnit>
 */
class HydroUnitRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HydroUnit::class);
    }

    /**
     * @return array<string, HydroUnit>
     */
    public function findAllIndexedByNumber(): array
    {
        /** @var array<string, HydroUnit> */
        return $this->createQueryBuilder('h', 'h.mastrNumber')->getQuery()->getResult();
    }

    /**
     * @return list<HydroUnit>
     */
    public function findOperating(): array
    {
        return $this->findBy(['status' => UnitStatus::Operating]);
    }
}
