<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Daily\DailyFigures;
use App\Entity\DailyGeneration;
use App\Entity\MarketDay;
use App\Market\MarketDayFigures;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Now is 17.12.2026, 12:00 local time: the 16th is the last finished day.
 */
final class MonthApiTest extends ApiTestCase
{
    private static function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    /**
     * Days from..to of one month with $kwh each; the day $bestDay gets ten times as much and the peak.
     */
    private static function days(string $month, int $from, int $to, float $kwh, int $bestDay = 0): void
    {
        $now = new DateTimeImmutable(self::NOW);
        for ($number = $from; $number <= $to; ++$number) {
            $date = sprintf('%s-%02d', $month, $number);
            $day = new DailyGeneration(new DateTimeImmutable($date), $now);
            $best = $number === $bestDay;
            $day->apply(
                new DailyFigures(
                    $best ? $kwh * 10 : $kwh,
                    $best ? 900.0 : 100.0,
                    new DateTimeImmutable($date . ' 11:30 UTC')->getTimestamp(),
                    0,
                    null,
                    null,
                    false,
                ),
                $now,
            );
            self::em()->persist($day);
        }
        self::em()->flush();
    }

    private static function marketDay(string $date, float $valueEur, int $negativeQuarterHours): void
    {
        $computedAt = new DateTimeImmutable(self::NOW);
        $day = new MarketDay(new DateTimeImmutable($date, new DateTimeZone('Europe/Berlin')), $computedAt);
        $day->record(new MarketDayFigures(1000.0, $valueEur, $negativeQuarterHours, 250.0, 1.0, 96), $computedAt);
        self::em()->persist($day);
        self::em()->flush();
    }

    public function testListsMonthsNewestFirstAndLeavesOutToday(): void
    {
        $this->world(withEstimates: false);
        self::days('2026-11', 1, 30, 1000.0);
        self::days('2026-12', 1, 17, 500.0);

        $data = $this->get('/api/months');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=3600, public');
        static::assertSame(
            [
                'months' => [
                    [
                        'month' => '2026-12',
                        'days' => 16,
                        'daysInMonth' => 31,
                        'complete' => false,
                        'energyKwh' => 8000.0,
                    ],
                    [
                        'month' => '2026-11',
                        'days' => 30,
                        'daysInMonth' => 30,
                        'complete' => true,
                        'energyKwh' => 30_000.0,
                    ],
                ],
            ],
            $data,
        );
    }

    public function testWithoutDaysThereAreNoMonths(): void
    {
        $this->world(withEstimates: false);

        static::assertSame(['months' => []], $this->get('/api/months'));
        $this->client->request('GET', '/api/months/2026-11');
        static::assertResponseStatusCodeSame(404);
        static::assertStringContainsString('2026-11', (string) $this->client->getResponse()->getContent());
    }

    public function testReportOfACompleteMonth(): void
    {
        $this->world(withEstimates: false);
        self::days('2026-11', 1, 30, 1000.0, bestDay: 12);
        self::days('2026-12', 1, 5, 500.0);
        self::marketDay('2026-10-31', 99.0, 8);
        self::marketDay('2026-11-03', 40.5, 4);
        self::marketDay('2026-11-04', 20.25, 6);
        self::marketDay('2026-12-01', 99.0, 8);

        $data = $this->get('/api/months/2026-11');

        static::assertSame('2026-11', $data['month']);
        static::assertTrue($data['complete']);
        static::assertSame(39_000.0, $data['energyKwh']);
        static::assertNull($data['previous']);
        static::assertSame('2026-12', $data['next']);
        static::assertSame(['day' => '2026-11-12', 'energyKwh' => 10_000.0], $data['bestDay']);
        static::assertSame(['kw' => 900.0, 'at' => '2026-11-12T12:30:00+01:00'], $data['peak']);
        // Same month of the year before, from the reference year of the year review
        static::assertSame('2025-11', $data['lastYear']['month']);
        static::assertGreaterThan(0.0, $data['lastYear']['energyKwh']);
        static::assertSame('Open-Meteo Archiv, Schätzung ohne Satellitenkorrektur', $data['lastYear']['source']);
        static::assertSame(
            [
                'addedUnits' => 0,
                'addedKwp' => null,
                'addedBalconyUnits' => 0,
                'addedStorageUnits' => 0,
                'addedStorageKwh' => null,
                'minGroup' => 3,
            ],
            $data['buildout'],
        );
        // Only the stored days of November
        static::assertSame(2, $data['market']['days']);
        static::assertSame(60.75, $data['market']['valueEur']);
        static::assertSame(2.5, $data['market']['negativeHours']);
        static::assertSame(500.0, $data['market']['negativeEnergyKwh']);
        static::assertStringContainsString('SMARD', $data['market']['attribution']);
        // 39 MWh × 400 g/kWh (test config)
        static::assertSame(['tonnes' => 15.6, 'factorYear' => 2024], $data['co2']);
    }

    public function testBuildoutCountsUnitsCommissionedInTheMonthAndHidesSmallGroups(): void
    {
        $this->world(withEstimates: false);
        // Fixture: one balcony unit commissioned on 01.06.2024, one 15 kWh storage unit on 01.08.2023,
        // one 6.2 kWp unit on 20.03.2023
        self::days('2023-03', 1, 2, 10.0);
        self::days('2023-08', 1, 2, 10.0);
        self::days('2024-06', 1, 2, 10.0);

        $march = $this->get('/api/months/2023-03');
        static::assertSame(1, $march['buildout']['addedUnits']);
        // A single unit: its capacity stays hidden
        static::assertNull($march['buildout']['addedKwp']);
        static::assertFalse($march['complete']);
        // No reference year 2022, no market days
        static::assertNull($march['lastYear']);
        static::assertNull($march['market']);
        static::assertSame('2023-08', $march['next']);

        $august = $this->get('/api/months/2023-08');
        static::assertSame(1, $august['buildout']['addedStorageUnits']);
        static::assertNull($august['buildout']['addedStorageKwh']);
        static::assertSame('2023-03', $august['previous']);

        $june = $this->get('/api/months/2024-06');
        static::assertSame(1, $june['buildout']['addedBalconyUnits']);
        static::assertSame(0, $june['buildout']['addedUnits']);
    }

    public function testRejectsAnAddressThatIsNoMonth(): void
    {
        $this->world(withEstimates: false);

        $this->client->request('GET', '/api/months/2026-13');
        static::assertResponseStatusCodeSame(404);
    }
}
