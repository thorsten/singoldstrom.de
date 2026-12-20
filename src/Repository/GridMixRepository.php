<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\GridMix;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GridMix>
 */
class GridMixRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GridMix::class);
    }

    public function findLatest(): ?GridMix
    {
        /** @var GridMix|null */
        return $this
            ->createQueryBuilder('m')
            ->orderBy('m.timestamp', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findLatestFetchedAt(): ?DateTimeImmutable
    {
        /** @var GridMix|null $latest */
        $latest = $this
            ->createQueryBuilder('m')
            ->orderBy('m.fetchedAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $latest?->fetchedAt;
    }

    /**
     * @return array<int, GridMix> indexed by unix timestamp, from inclusive, to exclusive
     */
    public function findIndexedBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<GridMix> $rows */
        $rows = $this
            ->createQueryBuilder('m')
            ->where('m.timestamp >= :from AND m.timestamp < :to')
            ->setParameter('from', self::utc($from), Types::DATETIME_IMMUTABLE)
            ->setParameter('to', self::utc($to), Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getResult();
        $indexed = [];
        foreach ($rows as $row) {
            $indexed[$row->timestamp->getTimestamp()] = $row;
        }

        return $indexed;
    }

    public function deleteBefore(DateTimeImmutable $before): int
    {
        $deleted = $this
            ->createQueryBuilder('m')
            ->delete()
            ->where('m.timestamp < :before')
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
