<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\GridForecast;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GridForecast>
 */
class GridForecastRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GridForecast::class);
    }

    public function findLatest(): ?GridForecast
    {
        /** @var GridForecast|null */
        return $this
            ->createQueryBuilder('m')
            ->orderBy('m.timestamp', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<GridForecast> ordered by time, from inclusive, to exclusive
     */
    public function findBetweenOrdered(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<GridForecast> */
        return $this
            ->createQueryBuilder('m')
            ->where('m.timestamp >= :from AND m.timestamp < :to')
            ->setParameter('from', self::utc($from), Types::DATETIME_IMMUTABLE)
            ->setParameter('to', self::utc($to), Types::DATETIME_IMMUTABLE)
            ->orderBy('m.timestamp', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Whether any step of the range carries a solar value and whether any carries a load value.
     *
     * @return array{solar: bool, load: bool}
     */
    public function seriesBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $rows = $this->findBetweenOrdered($from, $to);

        return [
            'solar' => array_any($rows, static fn(GridForecast $row): bool => null !== $row->solarMw),
            'load' => array_any($rows, static fn(GridForecast $row): bool => null !== $row->loadMw),
        ];
    }

    public function findLatestFetchedAt(): ?DateTimeImmutable
    {
        /** @var GridForecast|null $latest */
        $latest = $this
            ->createQueryBuilder('m')
            ->orderBy('m.fetchedAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $latest?->fetchedAt;
    }

    /**
     * @return array<int, GridForecast> indexed by unix timestamp, from inclusive, to exclusive
     */
    public function findIndexedBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<GridForecast> $rows */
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
