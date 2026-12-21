<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ChargePointTariff;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ChargePointTariff> */
final class ChargePointTariffRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChargePointTariff::class);
    }

    /** @return array<string, ChargePointTariff> */
    public function findAllIndexedByEvseId(): array
    {
        $rows = [];
        foreach ($this->findBy([], ['evseId' => 'ASC']) as $row) {
            $rows[$row->evseId] = $row;
        }

        return $rows;
    }

    public function deleteAll(): int
    {
        return (int) $this->createQueryBuilder('t')->delete()->getQuery()->execute();
    }
}
