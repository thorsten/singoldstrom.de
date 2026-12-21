<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ChargePointStatusChange;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ChargePointStatusChange> */
final class ChargePointStatusChangeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChargePointStatusChange::class);
    }

    /** @return list<ChargePointStatusChange> */
    public function findByEvseId(string $evseId): array
    {
        return $this->findBy(['evseId' => $evseId], ['changedAt' => 'ASC', 'id' => 'ASC']);
    }

    public function deleteBefore(DateTimeImmutable $before): int
    {
        return (int) $this
            ->createQueryBuilder('c')
            ->delete()
            ->where('c.changedAt < :before')
            ->setParameter('before', $before)
            ->getQuery()
            ->execute();
    }
}
