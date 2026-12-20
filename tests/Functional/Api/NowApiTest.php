<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\GridSignal;
use App\Enum\TrafficLight;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * GET /api/now: the most important current values, flat, for Home Assistant, the widget and the kiosk.
 */
final class NowApiTest extends ApiTestCase
{
    private const array KEYS = [
        'timestamp',
        'pvKw',
        'todayKwh',
        'todayForecastKwh',
        'installedKwp',
        'selfSufficiencyNow',
        'selfSufficiencyToday',
        'priceCtKwh',
        'trafficLight',
        'attribution',
    ];

    public function testNowIsFlatAndNullable(): void
    {
        static::mockTime(self::NOW);
        $this->client = static::createClient();
        $now = $this->get('/api/now');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=300, public');
        static::assertSame(self::KEYS, array_keys($now));
        static::assertSame('2026-12-17T12:00:00+01:00', $now['timestamp']);
        foreach (array_slice(self::KEYS, 1, -1) as $key) {
            static::assertNull($now[$key], $key);
        }
        static::assertIsString($now['attribution']);
    }

    public function testNowCarriesTheCurrentValues(): void
    {
        static::mockTime('2026-12-17 11:07:00 UTC'); // 12:07 local
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::importMastrFixture();
        self::mockOpenMeteo();
        $this->client->request('GET', '/api/internal/cron/irradiance?token=test-cron-token');
        static::assertResponseIsSuccessful();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);
        $signal = $em->getRepository(GridSignal::class)->findOneBy([
            'timestamp' => new DateTimeImmutable('2026-12-17 11:00:00'),
        ]);
        static::assertInstanceOf(GridSignal::class, $signal);
        static::assertNotNull($signal->priceEurMwh);

        $summary = $this->get('/api/summary');
        $now = $this->get('/api/now');
        static::assertIsArray($summary['live']);
        static::assertIsArray($summary['consumption']);
        static::assertIsArray($summary['pv']);

        static::assertSame($summary['live']['timestamp'], $now['timestamp']);
        static::assertSame($summary['live']['currentKw'], $now['pvKw']);
        static::assertGreaterThan(0.0, $now['pvKw']);
        static::assertSame($summary['live']['todayKwhSoFar'], $now['todayKwh']);
        static::assertSame($summary['live']['todayKwhForecast'], $now['todayForecastKwh']);
        static::assertSame(780.8, $now['installedKwp']);
        static::assertSame($summary['consumption']['shareNow'], $now['selfSufficiencyNow']);
        static::assertSame($summary['consumption']['shareToday'], $now['selfSufficiencyToday']);
        // Quarter hour 12:00–12:15 local time; €/MWh become ct/kWh
        static::assertSame(round($signal->priceEurMwh / 10, 1), $now['priceCtKwh']);
        static::assertSame(
            null === $signal->trafficLight ? null : TrafficLight::fromSignal($signal->trafficLight)?->value,
            $now['trafficLight'],
        );
        static::assertStringContainsString('Schätzung', (string) $now['attribution']);
        static::assertStringContainsString('SMARD.de', (string) $now['attribution']);
    }
}
