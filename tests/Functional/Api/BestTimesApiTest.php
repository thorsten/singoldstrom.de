<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\GridSignal;
use App\Tests\Functional\EstimationTestCase;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class BestTimesApiTest extends EstimationTestCase
{
    /**
     * @return array{
     *     days: list<array{date: string, pending: bool, withoutGridForecast: bool, window: ?array{from: string, to: string, start: string, end: string}, hours: list<array<string, mixed>>}>,
     *     updatedAt: ?string,
     *     attribution: string,
     * }
     */
    private static function fetch(KernelBrowser $client): array
    {
        $client->request('GET', '/api/best-times');
        static::assertResponseIsSuccessful();

        /** @var array{days: list<array{date: string, pending: bool, withoutGridForecast: bool, window: ?array{from: string, to: string, start: string, end: string}, hours: list<array<string, mixed>>}>, updatedAt: ?string, attribution: string} */
        return json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    private static function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    public function testTodayHasAWindowAndTomorrowIsPendingWithoutPrices(): void
    {
        static::mockTime('2026-12-17 08:00:00 UTC'); // 09:00 local
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo();
        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');

        // The fixture covers 17. and 18.12.; remove 18.12. prices to simulate "not yet published"
        self::em()
            ->createQuery('UPDATE ' . GridSignal::class . ' s SET s.priceEurMwh = NULL WHERE s.timestamp >= :from')
            ->setParameter('from', new DateTimeImmutable('2026-12-17 23:00:00'))
            ->execute();

        $data = self::fetch($client);
        static::assertResponseHeaderSame('Cache-Control', 'max-age=300, public');

        [$today, $tomorrow] = $data['days'];
        static::assertSame('2026-12-17', $today['date']);
        static::assertFalse($today['pending']);
        static::assertCount(24, $today['hours']);
        // Best grid hours: 10–14 UTC = 11–15 local; PV peaks around noon
        static::assertSame(
            [
                'from' => '11:00',
                'to' => '14:00',
                'start' => '2026-12-17T11:00:00+01:00',
                'end' => '2026-12-17T14:00:00+01:00',
            ],
            $today['window'],
        );
        static::assertSame('2026-12-17T00:00:00+01:00', $today['hours'][0]['start']);
        static::assertSame(120.0, $today['hours'][0]['priceEurMwh']);
        static::assertSame(40.0, $today['hours'][0]['renewableShare']);

        static::assertSame(
            [
                'date' => '2026-12-18',
                'pending' => true,
                'withoutGridForecast' => false,
                'window' => null,
                'hours' => [],
            ],
            $tomorrow,
        );
        static::assertNotNull($data['updatedAt']);
        static::assertStringContainsString('SMARD.de', $data['attribution']);
    }

    public function testTomorrowWithPricesButNoGridForecastGetsAMarkedRecommendation(): void
    {
        static::mockTime('2026-12-17 13:00:00 UTC'); // 14:00 local, tomorrow's prices are published
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo();
        $client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');

        // Energy-Charts forecasts the renewable share only for the current day
        self::em()
            ->createQuery('UPDATE ' . GridSignal::class . ' s SET s.renewableShare = NULL WHERE s.timestamp >= :from')
            ->setParameter('from', new DateTimeImmutable('2026-12-17 23:00:00'))
            ->execute();

        [$today, $tomorrow] = self::fetch($client)['days'];

        static::assertFalse($today['withoutGridForecast']);
        static::assertFalse($tomorrow['pending']);
        static::assertTrue($tomorrow['withoutGridForecast']);
        static::assertNotNull($tomorrow['window']);
        static::assertNull($tomorrow['hours'][12]['renewableShare']);
        static::assertNotNull($tomorrow['hours'][12]['score']);
    }

    public function testTodayWithoutSignalsHasHoursButNoWindow(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();

        $data = self::fetch($client);

        static::assertCount(24, $data['days'][0]['hours']);
        static::assertNull($data['days'][0]['hours'][12]['score']);
        static::assertNull($data['days'][0]['window']);
        static::assertTrue($data['days'][1]['pending']);
        static::assertNull($data['updatedAt']);
    }

    public function testWindowEndingAtMidnightReads2400(): void
    {
        static::mockTime('2026-12-17 06:00:00 UTC');
        $client = static::createClient();
        $em = self::em();
        $start = new DateTimeImmutable('2026-12-16 23:00:00 UTC'); // 00:00 local
        $fetched = new DateTimeImmutable('2026-12-17 05:00:00 UTC');
        for ($quarter = 0; $quarter < 96; $quarter++) {
            $time = $start->modify(sprintf('+%d minutes', $quarter * 15));
            $late = $quarter >= 84; // 21:00–24:00 local
            $signal = new GridSignal($time, $fetched);
            $signal->recordPrice($late ? 10.0 : 100.0, $fetched);
            $signal->recordRenewableShare($late ? 90.0 : 30.0, $fetched);
            $em->persist($signal);
        }
        $em->flush();

        static::assertSame(
            [
                'from' => '21:00',
                'to' => '24:00',
                'start' => '2026-12-17T21:00:00+01:00',
                'end' => '2026-12-18T00:00:00+01:00',
            ],
            self::fetch($client)['days'][0]['window'],
        );
    }
}
