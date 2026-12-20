<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\GridSignal;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GridSignal>
 */
class GridSignalRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GridSignal::class);
    }

    /**
     * @return list<GridSignal> ordered by time, from inclusive, to exclusive
     */
    public function findBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<GridSignal> */
        return $this
            ->createQueryBuilder('s')
            ->where('s.timestamp >= :from AND s.timestamp < :to')
            ->setParameter('from', self::utc($from), Types::DATETIME_IMMUTABLE)
            ->setParameter('to', self::utc($to), Types::DATETIME_IMMUTABLE)
            ->orderBy('s.timestamp', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<GridSignal> only signals with a price, ordered by time, from inclusive, to exclusive
     */
    public function findPricedBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<GridSignal> */
        return $this
            ->createQueryBuilder('s')
            ->where('s.timestamp >= :from AND s.timestamp < :to AND s.priceEurMwh IS NOT NULL')
            ->setParameter('from', self::utc($from), Types::DATETIME_IMMUTABLE)
            ->setParameter('to', self::utc($to), Types::DATETIME_IMMUTABLE)
            ->orderBy('s.timestamp', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<int, GridSignal> indexed by unix timestamp
     */
    public function findIndexedBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $indexed = [];
        foreach ($this->findBetween($from, $to) as $signal) {
            $indexed[$signal->timestamp->getTimestamp()] = $signal;
        }

        return $indexed;
    }

    public function findLatestFetchedAt(): ?DateTimeImmutable
    {
        /** @var GridSignal|null $latest */
        $latest = $this
            ->createQueryBuilder('s')
            ->orderBy('s.fetchedAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $latest?->fetchedAt;
    }

    public function findLatestPriceTimestamp(): ?DateTimeImmutable
    {
        /** @var GridSignal|null $latest */
        $latest = $this
            ->createQueryBuilder('s')
            ->where('s.priceEurMwh IS NOT NULL')
            ->orderBy('s.timestamp', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $latest?->timestamp;
    }

    public function hasPriceBetween(DateTimeImmutable $from, DateTimeImmutable $to): bool
    {
        $count = $this
            ->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->where('s.timestamp >= :from AND s.timestamp < :to AND s.priceEurMwh IS NOT NULL')
            ->setParameter('from', self::utc($from), Types::DATETIME_IMMUTABLE)
            ->setParameter('to', self::utc($to), Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $count > 0;
    }

    public function deleteBefore(DateTimeImmutable $before): int
    {
        $deleted = $this
            ->createQueryBuilder('s')
            ->delete()
            ->where('s.timestamp < :before')
            ->setParameter('before', self::utc($before), Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->execute();

        return is_int($deleted) ? $deleted : 0;
    }

    /**
     * DATETIME columns have no zone: parameters must be in UTC like the stored values.
     */
    private static function utc(DateTimeImmutable $time): DateTimeImmutable
    {
        return $time->setTimezone(new DateTimeZone('UTC'));
    }
}
