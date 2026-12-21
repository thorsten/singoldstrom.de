<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ChargePointLive;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ChargePointLive> */
final class ChargePointLiveRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChargePointLive::class);
    }

    /** @return array<string, ChargePointLive> */
    public function findAllIndexedByEvseId(): array
    {
        $rows = [];
        foreach ($this->findAll() as $row) {
            $rows[$row->evseId] = $row;
        }

        return $rows;
    }

    /** @return list<ChargePointLive> */
    public function findAllOrdered(): array
    {
        return $this->findBy([], ['evseId' => 'ASC']);
    }

    /** @return list<ChargePointLive> */
    public function findFetchedBefore(DateTimeImmutable $before): array
    {
        /** @var list<ChargePointLive> */
        return $this
            ->createQueryBuilder('p')
            ->where('p.fetchedAt < :before')
            ->setParameter('before', $before)
            ->getQuery()
            ->getResult();
    }

    public function countFetchedSince(DateTimeImmutable $since): int
    {
        return (int) $this
            ->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.fetchedAt >= :since')
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function deleteFetchedBefore(DateTimeImmutable $before): int
    {
        return (int) $this
            ->createQueryBuilder('p')
            ->delete()
            ->where('p.fetchedAt < :before')
            ->setParameter('before', $before)
            ->getQuery()
            ->execute();
    }
}
