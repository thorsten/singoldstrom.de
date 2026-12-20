<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\GenerationUnit;
use App\Enum\UnitStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GenerationUnit>
 */
class GenerationUnitRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GenerationUnit::class);
    }

    /**
     * @return array<string, GenerationUnit>
     */
    public function findAllIndexedByNumber(): array
    {
        /** @var array<string, GenerationUnit> */
        return $this->createQueryBuilder('g', 'g.mastrNumber')->getQuery()->getResult();
    }

    /**
     * @return list<GenerationUnit>
     */
    public function findOperating(): array
    {
        return $this->findBy(['status' => UnitStatus::Operating]);
    }

    /**
     * Operating units of municipal operators, largest first.
     *
     * @return list<GenerationUnit>
     */
    public function findMunicipalOperating(): array
    {
        return $this->findBy(['status' => UnitStatus::Operating, 'municipal' => true], ['netKw' => 'DESC']);
    }
}
