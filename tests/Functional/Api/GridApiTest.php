<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\GridSignal;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

final class GridApiTest extends ApiTestCase
{
    private static function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    private static function price(string $time, float $eurMwh): void
    {
        $at = new DateTimeImmutable($time);
        $signal = new GridSignal($at, $at);
        $signal->recordPrice($eurMwh, $at);
        self::em()->persist($signal);
    }

    public function testPriceHistoryOfTheLast30Days(): void
    {
        $this->world(withEstimates: false);
        // NOW is 17.12.2026 12:00 local
        self::price('2026-12-16 23:00 UTC', 100.0); // 17.12. 00:00 local
        self::price('2026-12-17 11:00 UTC', -42.0); // 17.12. 12:00 local
        self::price('2026-12-16 12:00 UTC', 310.0); // 16.12. 13:00 local
        self::price('2026-11-10 12:00 UTC', 999.0); // outside the window
        self::em()->flush();

        $data = $this->get('/api/grid/prices');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=900, public');
        static::assertSame('ct/kWh', $data['unit']);
        static::assertSame('2026-11-18', $data['from']);
        static::assertSame('2026-12-17', $data['to']);
        static::assertSame(-4.2, $data['min']);
        static::assertSame(31.0, $data['max']);
        static::assertIsArray($data['days']);
        static::assertCount(30, $data['days']);
        $today = $data['days'][0];
        static::assertIsArray($today);
        static::assertSame('2026-12-17', $today['date']);
        static::assertIsArray($today['slots']);
        static::assertCount(96, $today['slots']);
        static::assertSame(10.0, $today['slots'][0]);
        static::assertSame(-4.2, $today['slots'][48]);
        static::assertNull($today['slots'][1]);
        static::assertSame(2.9, $today['average']);
        $yesterday = $data['days'][1];
        static::assertIsArray($yesterday);
        static::assertIsArray($yesterday['slots']);
        static::assertSame(31.0, $yesterday['slots'][52]);
        $empty = $data['days'][29];
        static::assertIsArray($empty);
        static::assertSame('2026-11-18', $empty['date']);
        static::assertNull($empty['average']);
        static::assertStringContainsString('SMARD.de', (string) $data['attribution']);
    }

    public function testPriceHistoryWithoutAnyPrice(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/grid/prices');

        static::assertNull($data['min']);
        static::assertNull($data['max']);
        static::assertIsArray($data['days']);
        static::assertCount(30, $data['days']);
    }
}
