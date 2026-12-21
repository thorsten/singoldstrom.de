<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ChargePointStatusChange;
use App\Enum\ChargePointStatus;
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

    /**
     * Deletes the rows before $before, except the newest row of every charge point: it is the status the point
     * still has, and the usage statistics start each day from it.
     */
    public function deleteBefore(DateTimeImmutable $before): int
    {
        /** @var list<int|string> $keep */
        $keep = $this
            ->createQueryBuilder('c')
            ->select('MAX(c.id)')
            ->groupBy('c.evseId')
            ->getQuery()
            ->getSingleColumnResult();
        $query = $this
            ->createQueryBuilder('c')
            ->delete()
            ->where('c.changedAt < :before')
            ->setParameter('before', $before);
        if ([] !== $keep) {
            $query->andWhere('c.id NOT IN (:keep)')->setParameter('keep', array_map(intval(...), $keep));
        }

        return (int) $query->getQuery()->execute();
    }

    public function earliestChange(): ?DateTimeImmutable
    {
        $first = $this->findOneBy([], ['changedAt' => 'ASC', 'id' => 'ASC']);

        return $first?->changedAt;
    }

    /**
     * @return array<string, list<array{status: ChargePointStatus, at: DateTimeImmutable}>> changes before $before
     *     by EVSE id, each list ascending by time, then by id
     */
    public function historyByEvse(DateTimeImmutable $before): array
    {
        /** @var list<array{evseId: string, status: ChargePointStatus|string, changedAt: DateTimeImmutable}> $rows */
        $rows = $this
            ->createQueryBuilder('c')
            ->select('c.evseId', 'c.status', 'c.changedAt')
            ->where('c.changedAt < :before')
            ->setParameter('before', $before)
            ->orderBy('c.evseId', 'ASC')
            ->addOrderBy('c.changedAt', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->getQuery()
            ->getArrayResult();
        $history = [];
        foreach ($rows as $row) {
            $status = $row['status'];
            $history[$row['evseId']][] = [
                'status' => $status instanceof ChargePointStatus ? $status : ChargePointStatus::from($status),
                'at' => $row['changedAt'],
            ];
        }

        return $history;
    }
}
