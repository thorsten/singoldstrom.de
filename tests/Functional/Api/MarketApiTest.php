<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\MarketDay;
use App\Market\MarketDayFigures;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class MarketApiTest extends WebTestCase
{
    use ClockSensitiveTrait;

    /**
     * @return array<string, mixed>
     */
    private static function fetch(KernelBrowser $client): array
    {
        $client->request('GET', '/api/market');
        static::assertResponseIsSuccessful();

        /** @var array<string, mixed> */
        return json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    private static function store(
        string $date,
        float $valueEur,
        int $negativeQuarterHours = 0,
        float $pricedShare = 1.0,
    ): void {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);
        $computedAt = new DateTimeImmutable('2026-12-19 09:15 UTC');
        $day = new MarketDay(new DateTimeImmutable($date, new DateTimeZone('Europe/Berlin')), $computedAt);
        $day->record(
            new MarketDayFigures(10_000.0, $valueEur, $negativeQuarterHours, 1234.56, $pricedShare, 96),
            $computedAt,
        );
        $em->persist($day);
        $em->flush();
    }

    public function testEmpty(): void
    {
        static::mockTime('2026-12-19 10:00:00 UTC');
        $client = static::createClient();

        $data = self::fetch($client);
        static::assertResponseHeaderSame('Cache-Control', 'max-age=300, public');
        static::assertNull($data['today']);
        static::assertSame([], $data['days']);
        static::assertSame([], $data['months']);
        static::assertNull($data['updatedAt']);
        static::assertStringContainsString('SMARD.de', (string) $data['attribution']);
    }

    public function testTodayIsRunningAndPastDaysAreComplete(): void
    {
        static::mockTime('2026-12-19 10:00:00 UTC');
        $client = static::createClient();
        self::store('2026-12-18', 1020.456, 6);
        self::store('2026-12-19', 452.1);

        $data = self::fetch($client);

        static::assertSame(
            [
                'date' => '2026-12-19',
                'complete' => false,
                'energyKwh' => 10000.0,
                'valueEur' => 452.1,
                'negativeHours' => 0.0,
                'negativeEnergyKwh' => 1234.6,
                'pricedShare' => 1.0,
            ],
            $data['today'],
        );
        /** @var list<array<string, mixed>> $days */
        $days = $data['days'];
        static::assertSame('2026-12-18', $days[0]['date']);
        static::assertTrue($days[0]['complete']);
        static::assertSame(1020.46, $days[0]['valueEur']);
        static::assertSame(1.5, $days[0]['negativeHours']);
        static::assertSame('2026-12-19T10:15:00+01:00', $data['updatedAt']);
    }

    public function testDayWithMissingPricesIsIncomplete(): void
    {
        static::mockTime('2026-12-19 10:00:00 UTC');
        $client = static::createClient();
        self::store('2026-12-18', 900.0, pricedShare: 0.9);

        /** @var list<array<string, mixed>> $days */
        $days = self::fetch($client)['days'];
        static::assertFalse($days[0]['complete']);
    }

    public function testDaysCoverTheCurrentMonthAndMonthsTheLastYear(): void
    {
        static::mockTime('2026-12-19 10:00:00 UTC');
        $client = static::createClient();
        self::store('2025-12-31', 1.0); // older than 12 months: left out
        self::store('2026-11-30', 100.0, 4);
        self::store('2026-11-29', 50.0);
        self::store('2026-12-01', 200.0);

        $data = self::fetch($client);

        /** @var list<array<string, mixed>> $days */
        $days = $data['days'];
        static::assertSame(['2026-12-01'], array_column($days, 'date'));
        static::assertSame(
            [
                [
                    'month' => '2026-11',
                    'energyKwh' => 20000.0,
                    'valueEur' => 150.0,
                    'negativeHours' => 1.0,
                    'negativeEnergyKwh' => 2469.1,
                    'days' => 2,
                ],
                [
                    'month' => '2026-12',
                    'energyKwh' => 10000.0,
                    'valueEur' => 200.0,
                    'negativeHours' => 0.0,
                    'negativeEnergyKwh' => 1234.6,
                    'days' => 1,
                ],
            ],
            $data['months'],
        );
    }
}
