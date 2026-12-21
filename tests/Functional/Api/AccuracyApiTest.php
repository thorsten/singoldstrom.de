<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Daily\DailyFigures;
use App\Entity\DailyGeneration;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Now is 17.12.2026 12:00 local time. Test config as in production: 30 days back, the last 2 days are left out, so the
 * window is 16.11. to 15.12.
 */
final class AccuracyApiTest extends ApiTestCase
{
    private static function day(string $date, float $satelliteKwh, ?float $modelKwh, bool $corrected = true): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);
        $now = new DateTimeImmutable(self::NOW);
        $day = new DailyGeneration(new DateTimeImmutable($date), $now);
        $day->apply(new DailyFigures($satelliteKwh, 0.0, null, 0, null, null, $corrected, $modelKwh), $now);
        $em->persist($day);
        $em->flush();
    }

    public function testDaysAndWeightedSummary(): void
    {
        $this->world(withEstimates: false);
        // Fog: the model said twice as much
        self::day('2026-12-13', 1000.0, 2000.0);
        // Model too low
        self::day('2026-12-14', 3000.0, 2700.0);
        // No sun at all: no relative deviation
        self::day('2026-12-15', 0.0, 0.0);

        $data = $this->get('/api/accuracy');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=3600, public');
        static::assertSame(30, $data['windowDays']);
        static::assertSame(
            [
                ['date' => '2026-12-13', 'modelKwh' => 2000.0, 'satelliteKwh' => 1000.0, 'deviation' => 1.0],
                ['date' => '2026-12-14', 'modelKwh' => 2700.0, 'satelliteKwh' => 3000.0, 'deviation' => -0.1],
                ['date' => '2026-12-15', 'modelKwh' => 0.0, 'satelliteKwh' => 0.0, 'deviation' => null],
            ],
            $data['days'],
        );
        static::assertSame(
            [
                'from' => '2026-12-13',
                'to' => '2026-12-15',
                'days' => 3,
                'modelKwh' => 4700.0,
                'satelliteKwh' => 4000.0,
                // (4700 − 4000) ÷ 4000
                'bias' => 0.175,
                // (1000 + 300) ÷ 4000
                'meanAbsoluteDeviation' => 0.325,
                'overestimatedDays' => 1,
            ],
            $data['summary'],
        );
    }

    public function testLeavesOutUnsettledUncorrectedAndOldDays(): void
    {
        $this->world(withEstimates: false);
        // Yesterday and today: the correction is still running
        self::day('2026-12-16', 1000.0, 1500.0);
        self::day('2026-12-17', 1000.0, 1500.0);
        // Never corrected, or corrected before the model values were kept
        self::day('2026-12-12', 1000.0, null, corrected: false);
        self::day('2026-12-11', 1000.0, null);
        // Outside the window
        self::day('2026-11-15', 1000.0, 1500.0);
        // First day of the window
        self::day('2026-11-16', 1000.0, 1200.0);

        $data = $this->get('/api/accuracy');

        static::assertIsArray($data['days']);
        static::assertCount(1, $data['days']);
        static::assertIsArray($data['days'][0]);
        static::assertSame('2026-11-16', $data['days'][0]['date']);
        static::assertIsArray($data['summary']);
        static::assertSame(1, $data['summary']['days']);
        static::assertSame(0.2, $data['summary']['bias']);
    }

    public function testEmptyBeforeTheFirstComparableDay(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/accuracy');

        static::assertSame([], $data['days']);
        static::assertNull($data['summary']);
    }

    public function testNoSummaryWhenTheSatelliteSawNoSunAtAll(): void
    {
        $this->world(withEstimates: false);
        self::day('2026-12-15', 0.0, 10.0);

        $data = $this->get('/api/accuracy');

        static::assertIsArray($data['days']);
        static::assertCount(1, $data['days']);
        static::assertNull($data['summary']);
    }
}
