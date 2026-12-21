<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\DailyGeneration;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DailyGeneration>
 */
class DailyGenerationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DailyGeneration::class);
    }

    public function findOneByDay(DateTimeImmutable $localDay): ?DailyGeneration
    {
        return $this->findOneBy(['day' => self::date($localDay)]);
    }

    /**
     * @return list<DailyGeneration> ordered by day, up to and including the given local day
     */
    public function findUntil(DateTimeImmutable $localDay): array
    {
        /** @var list<DailyGeneration> */
        return $this
            ->createQueryBuilder('d')
            ->where('d.day <= :day')
            ->setParameter('day', self::date($localDay), Types::DATE_IMMUTABLE)
            ->orderBy('d.day', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Days with a satellite correction whose model energy is known, both ends inclusive.
     *
     * @return list<DailyGeneration> ordered by day
     */
    public function findComparableBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<DailyGeneration> */
        return $this
            ->createQueryBuilder('d')
            ->where('d.day >= :from AND d.day <= :to AND d.corrected = true AND d.modelEnergyKwh IS NOT NULL')
            ->setParameter('from', self::date($from), Types::DATE_IMMUTABLE)
            ->setParameter('to', self::date($to), Types::DATE_IMMUTABLE)
            ->orderBy('d.day', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** DATE columns have no zone: compare the local calendar date */
    private static function date(DateTimeImmutable $localDay): DateTimeImmutable
    {
        return new DateTimeImmutable($localDay->format('Y-m-d'));
    }
}
