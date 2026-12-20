<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\RiverFlow;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Discharge per gauge, read and written through DBAL (UTC).
 *
 * @extends ServiceEntityRepository<RiverFlow>
 */
class RiverFlowRepository extends ServiceEntityRepository
{
    private const string FORMAT = 'Y-m-d H:i:s';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RiverFlow::class);
    }

    /**
     * Inserts or overwrites values: raw values may be corrected later.
     *
     * @param array<int, float> $flows unix timestamp (UTC) => m³/s
     *
     * @return int rows written
     */
    public function upsert(string $gauge, array $flows): int
    {
        if ([] === $flows) {
            return 0;
        }
        $connection = $this->getEntityManager()->getConnection();
        $existing = array_fill_keys(
            array_map(
                static fn(mixed $value): string => (string) $value,
                $connection->fetchFirstColumn('SELECT measured_at FROM river_flow WHERE gauge = ? AND measured_at BETWEEN ? AND ?', [
                    $gauge,
                    gmdate(self::FORMAT, min(array_keys($flows))),
                    gmdate(self::FORMAT, max(array_keys($flows))),
                ]),
            ),
            true,
        );

        return $connection->transactional(static function (Connection $connection) use (
            $gauge,
            $flows,
            $existing,
        ): int {
            foreach ($flows as $timestamp => $flow) {
                $at = gmdate(self::FORMAT, $timestamp);
                if (array_key_exists($at, $existing)) {
                    $connection->update('river_flow', ['flow_m3s' => $flow], ['gauge' => $gauge, 'measured_at' => $at]);
                    continue;
                }
                $connection->insert('river_flow', ['gauge' => $gauge, 'measured_at' => $at, 'flow_m3s' => $flow]);
            }

            return count($flows);
        });
    }

    /**
     * @return array{at: DateTimeImmutable, flowM3s: float}|null
     */
    public function latest(string $gauge): ?array
    {
        $row = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAssociative('SELECT measured_at, flow_m3s FROM river_flow WHERE gauge = ? ORDER BY measured_at DESC LIMIT 1', [
                $gauge,
            ]);
        if (false === $row || !is_numeric($row['flow_m3s'])) {
            return null;
        }

        return [
            'at' => new DateTimeImmutable((string) $row['measured_at'], new DateTimeZone('UTC')),
            'flowM3s' => (float) $row['flow_m3s'],
        ];
    }

    /**
     * @return array<int, float> unix timestamp => m³/s for [from, to), ascending
     */
    public function between(string $gauge, DateTimeImmutable $fromUtc, DateTimeImmutable $toUtc): array
    {
        $utc = new DateTimeZone('UTC');
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllKeyValue(
                'SELECT measured_at, flow_m3s FROM river_flow WHERE gauge = ? AND measured_at >= ? AND measured_at < ? ORDER BY measured_at',
                [
                    $gauge,
                    $fromUtc->setTimezone($utc)->format(self::FORMAT),
                    $toUtc->setTimezone($utc)->format(self::FORMAT),
                ],
            );
        $result = [];
        foreach ($rows as $at => $flow) {
            if (!is_numeric($flow)) {
                continue;
            }
            $result[new DateTimeImmutable((string) $at, $utc)->getTimestamp()] = (float) $flow;
        }

        return $result;
    }

    public function purgeBefore(DateTimeImmutable $before): int
    {
        return (int) $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement('DELETE FROM river_flow WHERE measured_at < ?', [
                $before->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT),
            ]);
    }
}
