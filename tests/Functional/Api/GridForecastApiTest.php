<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\GridForecast;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * NOW is 17.12.2026 12:00 local time (11:00 UTC); the local day runs from 16.12. 23:00 UTC to 17.12. 23:00 UTC.
 */
final class GridForecastApiTest extends ApiTestCase
{
    private static function forecast(string $time, ?float $solarMw, ?float $loadMw, string $fetchedAt): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);
        $fetched = new DateTimeImmutable($fetchedAt);
        $row = new GridForecast(new DateTimeImmutable($time), $fetched);
        $row->record($solarMw, $loadMw, $fetched);
        $em->persist($row);
        $em->flush();
    }

    public function testPointsOfTheLocalDayInOrder(): void
    {
        $this->world(withEstimates: false);
        $fetched = '2026-12-17 10:30 UTC';
        self::forecast('2026-12-17 11:00 UTC', 15000.0, 60000.0, $fetched);
        self::forecast('2026-12-16 23:00 UTC', 0.0, 41000.0, $fetched); // 00:00 local: first step of today
        self::forecast('2026-12-16 22:45 UTC', 0.0, 40000.0, $fetched); // 23:45 local yesterday
        self::forecast('2026-12-17 23:00 UTC', 0.0, 42000.0, $fetched); // 00:00 local tomorrow
        self::forecast('2026-12-17 11:15 UTC', 15500.0, null, $fetched);

        $data = $this->get('/api/grid/forecast');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=900, public');
        static::assertSame('2026-12-17', $data['date']);
        static::assertSame('2026-12-17T11:30:00+01:00', $data['fetchedAt']);
        static::assertSame(
            [
                ['time' => '2026-12-17T00:00:00+01:00', 'solarMw' => 0.0, 'loadMw' => 41000.0],
                ['time' => '2026-12-17T12:00:00+01:00', 'solarMw' => 15000.0, 'loadMw' => 60000.0],
                ['time' => '2026-12-17T12:15:00+01:00', 'solarMw' => 15500.0, 'loadMw' => null],
            ],
            $data['points'],
        );
        static::assertSame('Energy-Charts / Fraunhofer ISE (CC BY 4.0)', $data['source']);
    }

    public function testWithoutAnyForecast(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/grid/forecast');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=60, public');
        static::assertSame('2026-12-17', $data['date']);
        static::assertNull($data['fetchedAt']);
        static::assertSame([], $data['points']);
    }

    public function testAForecastFetchedMoreThanADayAgoCountsAsNoData(): void
    {
        $this->world(withEstimates: false);
        self::forecast('2026-12-17 11:00 UTC', 15000.0, 60000.0, '2026-12-16 10:59 UTC');

        $data = $this->get('/api/grid/forecast');

        static::assertNull($data['fetchedAt']);
        static::assertSame([], $data['points']);
        static::assertResponseHeaderSame('Cache-Control', 'max-age=60, public');
    }
}
