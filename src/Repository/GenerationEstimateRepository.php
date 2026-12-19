<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\GenerationEstimate;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GenerationEstimate>
 */
class GenerationEstimateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GenerationEstimate::class);
    }

    /**
     * @return list<GenerationEstimate> ordered by time, from inclusive, to exclusive
     */
    public function findBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<GenerationEstimate> */
        return $this
            ->createQueryBuilder('g')
            ->where('g.timestamp >= :from AND g.timestamp < :to')
            ->setParameter('from', self::utc($from), Types::DATETIME_IMMUTABLE)
            ->setParameter('to', self::utc($to), Types::DATETIME_IMMUTABLE)
            ->orderBy('g.timestamp', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<int, GenerationEstimate> indexed by unix timestamp
     */
    public function findIndexedBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $indexed = [];
        foreach ($this->findBetween($from, $to) as $estimate) {
            $indexed[$estimate->timestamp->getTimestamp()] = $estimate;
        }

        return $indexed;
    }

    public function findLatestUntil(DateTimeImmutable $now): ?GenerationEstimate
    {
        /** @var GenerationEstimate|null */
        return $this
            ->createQueryBuilder('g')
            ->where('g.timestamp <= :now')
            ->setParameter('now', self::utc($now), Types::DATETIME_IMMUTABLE)
            ->orderBy('g.timestamp', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findFirstTimestamp(): ?DateTimeImmutable
    {
        $first = $this->findOneBy([], ['timestamp' => 'ASC']);

        return $first?->timestamp;
    }

    /**
     * DATETIME columns have no zone: parameters must be in UTC like the stored values.
     */
    private static function utc(DateTimeImmutable $time): DateTimeImmutable
    {
        return $time->setTimezone(new DateTimeZone('UTC'));
    }
}
