<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PvUnit;
use App\Enum\UnitStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PvUnit>
 */
class PvUnitRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PvUnit::class);
    }

    /**
     * @return array<string, PvUnit>
     */
    public function findAllIndexedByNumber(): array
    {
        /** @var array<string, PvUnit> */
        return $this->createQueryBuilder('u', 'u.mastrNumber')->getQuery()->getResult();
    }

    /**
     * @return list<PvUnit>
     */
    public function findOperating(): array
    {
        return $this->findBy(['status' => UnitStatus::Operating]);
    }

    /**
     * Operating units of municipal operators, largest first.
     *
     * @return list<PvUnit>
     */
    public function findMunicipalOperating(): array
    {
        return $this->findBy(['status' => UnitStatus::Operating, 'municipal' => true], ['grossKwp' => 'DESC']);
    }

    public function sumOperatingKwp(): float
    {
        $value = $this
            ->createQueryBuilder('u')
            ->select('COALESCE(SUM(u.grossKwp), 0)')
            ->where('u.status = :status')
            ->setParameter('status', UnitStatus::Operating)
            ->getQuery()
            ->getSingleScalarResult();

        return is_numeric($value) ? (float) $value : 0.0;
    }
}
