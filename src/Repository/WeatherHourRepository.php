<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\WeatherHour;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Hourly temperatures, read and written through DBAL (one row per hour, UTC).
 *
 * @extends ServiceEntityRepository<WeatherHour>
 */
class WeatherHourRepository extends ServiceEntityRepository
{
    public const string ARCHIVE = 'archive';
    public const string FORECAST = 'forecast';
    private const string FORMAT = 'Y-m-d H:i:s';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WeatherHour::class);
    }

    /**
     * Inserts or updates hours; the forecast never overwrites an archive row.
     *
     * @param array<int, float> $temperatures unix timestamp (start of hour, UTC) => °C
     *
     * @return int rows written
     */
    public function upsert(array $temperatures, string $source, DateTimeImmutable $now): int
    {
        if ([] === $temperatures) {
            return 0;
        }
        $connection = $this->getEntityManager()->getConnection();
        $existing = [];
        foreach ($connection->fetchAllKeyValue('SELECT hour, source FROM weather_hour WHERE hour BETWEEN ? AND ?', [
            gmdate(self::FORMAT, min(array_keys($temperatures))),
            gmdate(self::FORMAT, max(array_keys($temperatures))),
        ]) as $hour => $rowSource) {
            $existing[(string) $hour] = (string) $rowSource;
        }
        $updated = $now->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);

        return $connection->transactional(static function (Connection $connection) use (
            $temperatures,
            $source,
            $existing,
            $updated,
        ): int {
            $written = 0;
            foreach ($temperatures as $timestamp => $celsius) {
                $hour = gmdate(self::FORMAT, $timestamp);
                $current = $existing[$hour] ?? null;
                if (self::FORECAST === $source && self::ARCHIVE === $current) {
                    continue;
                }
                $row = ['temperature_c' => $celsius, 'source' => $source, 'updated_at' => $updated];
                ++$written;
                if (null === $current) {
                    $connection->insert('weather_hour', ['hour' => $hour, ...$row]);
                    continue;
                }
                $connection->update('weather_hour', $row, ['hour' => $hour]);
            }

            return $written;
        });
    }

    /**
     * @return array<int, float> unix timestamp => °C for hours in [from, to)
     */
    public function temperatures(DateTimeImmutable $fromUtc, DateTimeImmutable $toUtc): array
    {
        $utc = new DateTimeZone('UTC');
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllKeyValue('SELECT hour, temperature_c FROM weather_hour WHERE hour >= ? AND hour < ? ORDER BY hour', [
                $fromUtc->setTimezone($utc)->format(self::FORMAT),
                $toUtc->setTimezone($utc)->format(self::FORMAT),
            ]);
        $result = [];
        foreach ($rows as $hour => $celsius) {
            if (!is_numeric($celsius)) {
                continue;
            }
            $result[new DateTimeImmutable((string) $hour, $utc)->getTimestamp()] = (float) $celsius;
        }

        return $result;
    }

    public function earliestHour(): ?DateTimeImmutable
    {
        $value = $this->getEntityManager()->getConnection()->fetchOne('SELECT MIN(hour) FROM weather_hour');

        return is_string($value) ? new DateTimeImmutable($value, new DateTimeZone('UTC')) : null;
    }
}
