<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Consumption\ConsumptionEstimator;
use App\Entity\GenerationEstimate;
use App\Entity\GridMix;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * NOW is 17.12.2026 11:00 UTC; a power mix row counts as current for three hours.
 */
final class SolarShareApiTest extends ApiTestCase
{
    private static function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    private static function shareMix(string $time, float $solarMw, ?float $loadMw): void
    {
        $at = new DateTimeImmutable($time);
        $mix = new GridMix($at, $at);
        $mix->record(['solar' => $solarMw, 'wind' => 20000.0], $loadMw, $at);
        self::em()->persist($mix);
        self::em()->flush();
    }

    private static function estimate(string $time, float $kw): void
    {
        $at = new DateTimeImmutable($time);
        self::em()->persist(new GenerationEstimate($at, $kw, 0.0, 'test', $at));
        self::em()->flush();
    }

    private static function consumptionKw(string $time): float
    {
        $estimator = static::getContainer()->get(ConsumptionEstimator::class);
        static::assertInstanceOf(ConsumptionEstimator::class, $estimator);

        return $estimator->kw(new DateTimeImmutable($time));
    }

    public function testSolarShareOfCityAndGermanyForTheSameQuarterHour(): void
    {
        $this->world(withEstimates: false);
        // Energy-Charts stamps the start of the step, the estimate its end: 10:15–10:30 UTC
        self::shareMix('2026-12-17 10:15 UTC', 12000.0, 50000.0);
        self::estimate('2026-12-17 10:30 UTC', 3800.0);
        // The newer estimate belongs to another quarter hour and must not be used
        self::estimate('2026-12-17 10:45 UTC', 9999.0);

        $data = $this->get('/api/solar-share');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=300, public');
        static::assertSame('2026-12-17T11:15:00+01:00', $data['timestamp']);
        static::assertSame(['share' => 0.24], $data['germany']);
        static::assertIsArray($data['city']);
        static::assertEqualsWithDelta(
            3800.0 / self::consumptionKw('2026-12-17 10:30 UTC'),
            $data['city']['share'],
            0.0006,
        );
        static::assertSame('Energy-Charts / Fraunhofer ISE (CC BY 4.0), eigene Schätzung', $data['source']);
    }

    public function testSolarShareAboveTheConsumptionIsNotCapped(): void
    {
        $this->world(withEstimates: false);
        self::shareMix('2026-12-17 10:15 UTC', 60000.0, 50000.0);
        self::estimate('2026-12-17 10:30 UTC', 50000.0);

        $data = $this->get('/api/solar-share');

        static::assertSame(['share' => 1.2], $data['germany']);
        static::assertIsArray($data['city']);
        static::assertGreaterThan(1.0, $data['city']['share']);
    }

    public function testSolarShareAtNightIsZeroNotMissing(): void
    {
        $this->world(withEstimates: false);
        self::shareMix('2026-12-17 10:15 UTC', 0.0, 50000.0);
        self::estimate('2026-12-17 10:30 UTC', 0.0);

        $data = $this->get('/api/solar-share');

        static::assertSame(['share' => 0.0], $data['germany']);
        static::assertSame(['share' => 0.0], $data['city']);
    }

    /**
     * @return iterable<string, array{?string, ?float, ?string}> mix time, load, estimate time
     */
    public static function noSolarShare(): iterable
    {
        yield 'no mix row' => [null, null, '2026-12-17 10:30 UTC'];
        // NOW is 11:00 UTC, the limit is three hours
        yield 'mix row too old' => ['2026-12-17 07:45 UTC', 50000.0, '2026-12-17 08:00 UTC'];
        yield 'no load' => ['2026-12-17 10:15 UTC', null, '2026-12-17 10:30 UTC'];
        yield 'load of zero' => ['2026-12-17 10:15 UTC', 0.0, '2026-12-17 10:30 UTC'];
        yield 'no estimate at all' => ['2026-12-17 10:15 UTC', 50000.0, null];
        yield 'estimate of another quarter hour only' => ['2026-12-17 10:15 UTC', 50000.0, '2026-12-17 10:15 UTC'];
    }

    #[DataProvider('noSolarShare')]
    public function testSolarShareWithoutUsableData(?string $mixTime, ?float $loadMw, ?string $estimateTime): void
    {
        $this->world(withEstimates: false);
        if (null !== $mixTime) {
            self::shareMix($mixTime, 12000.0, $loadMw);
        }
        if (null !== $estimateTime) {
            self::estimate($estimateTime, 3800.0);
        }

        $data = $this->get('/api/solar-share');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=60, public');
        static::assertNull($data['timestamp']);
        static::assertNull($data['city']);
        static::assertNull($data['germany']);
        static::assertIsString($data['source']);
    }
}
