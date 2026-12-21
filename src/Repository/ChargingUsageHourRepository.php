<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ChargingUsageHour;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ChargingUsageHour> */
final class ChargingUsageHourRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChargingUsageHour::class);
    }

    /** @return ?string the last condensed day as Y-m-d */
    public function latestDay(): ?string
    {
        $day = $this->createQueryBuilder('u')->select('MAX(u.day)')->getQuery()->getSingleScalarResult();

        return is_string($day) ? substr($day, 0, 10) : null;
    }

    public function deleteDay(DateTimeImmutable $day): int
    {
        return (int) $this
            ->createQueryBuilder('u')
            ->delete()
            ->where('u.day = :day')
            ->setParameter('day', $day, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->execute();
    }

    /**
     * @return list<ChargingUsageHour> both days included
     */
    public function findBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<ChargingUsageHour> */
        return $this
            ->createQueryBuilder('u')
            ->where('u.day >= :from')
            ->andWhere('u.day <= :to')
            ->setParameter('from', $from, Types::DATE_IMMUTABLE)
            ->setParameter('to', $to, Types::DATE_IMMUTABLE)
            ->orderBy('u.day', 'ASC')
            ->addOrderBy('u.stationExternalId', 'ASC')
            ->addOrderBy('u.hour', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
