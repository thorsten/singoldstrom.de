<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\ChargingUsageHour;
use App\Import\ChargingImporter;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Fixture world: 17.12.2026 12:00 local time, so the window ends on 16.12.2026. Register stations 900001 (normal),
 * 900002 (fast), 900003 (normal).
 */
final class ChargingUsageApiTest extends ApiTestCase
{
    private function boot(): void
    {
        static::mockTime(self::NOW);
        $this->client = static::createClient();
        $this->client->disableReboot();
        $importer = static::getContainer()->get(ChargingImporter::class);
        static::assertInstanceOf(ChargingImporter::class, $importer);
        $importer->import(json_decode(
            (string) file_get_contents(__DIR__ . '/../../Fixtures/charging/charging-schwabmuenchen.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        ));
    }

    /**
     * @param int $days so many days up to and including $last
     */
    private static function seed(
        string $station,
        int $hour,
        int $available,
        int $occupied,
        int $outOfService = 0,
        int $days = 14,
        string $last = '2026-12-16',
    ): void {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);
        for ($back = 0; $back < $days; $back++) {
            $day = new DateTimeImmutable($last)->modify(sprintf('-%d days', $back));
            $em->persist(new ChargingUsageHour($station, $day, $hour, $available, $occupied, $outOfService));
        }
        $em->flush();
    }

    public function testWithoutDataNothingIsPublished(): void
    {
        $this->boot();

        $this->client->request('GET', '/api/charging-usage');

        static::assertResponseIsSuccessful();
        static::assertResponseHeaderSame('Cache-Control', 'max-age=300, public');
        static::assertSame(
            '{"ready":false,"readyFrom":null,"from":null,"to":null,"days":0,"minDays":14,"groups":{},"stations":{}}',
            $this->client->getResponse()->getContent(),
        );
    }

    public function testBelowTheThresholdOnlyTheDateIsPublished(): void
    {
        $this->boot();
        self::seed('900002', 17, 1800, 1800, days: 5);

        $this->client->request('GET', '/api/charging-usage');

        static::assertSame(
            '{"ready":false,"readyFrom":"2026-12-26","from":null,"to":null,"days":5,"minDays":14,"groups":{},"stations":{}}',
            $this->client->getResponse()->getContent(),
        );
    }

    public function testAveragesPerGroupAndStation(): void
    {
        $this->boot();
        self::seed('900002', 17, 1800, 1800);
        self::seed('900002', 3, 3600, 0);
        self::seed('900001', 10, 3600, 0);
        self::seed('900001', 11, 0, 0, 3600, days: 1);

        $data = $this->get('/api/charging-usage');

        static::assertTrue($data['ready']);
        static::assertNull($data['readyFrom']);
        static::assertSame(['2026-12-03', '2026-12-16', 14, 14], [
            $data['from'],
            $data['to'],
            $data['days'],
            $data['minDays'],
        ]);
        $fast = $data['groups']['fast'];
        static::assertSame(0.25, $fast['occupancy']);
        static::assertSame(1.0, $fast['availability']);
        static::assertCount(24, $fast['hours']);
        static::assertSame(0.5, $fast['hours'][17]);
        static::assertSame(0.0, $fast['hours'][3]);
        static::assertNull($fast['hours'][0]);
        static::assertSame(0.0, $data['groups']['normal']['occupancy']);
        static::assertSame(0.933, $data['groups']['normal']['availability']);
        static::assertSame(
            ['occupancy' => 0.25, 'availability' => 1.0, 'busiestHour' => 17],
            $data['stations']['900002'],
        );
        static::assertSame(
            ['occupancy' => 0.0, 'availability' => 0.933, 'busiestHour' => null],
            $data['stations']['900001'],
        );
    }

    public function testStationBelowTheThresholdCountsOnlyInItsGroup(): void
    {
        $this->boot();
        self::seed('900001', 10, 3600, 0);
        self::seed('900003', 10, 0, 3600, days: 5);

        $data = $this->get('/api/charging-usage');

        static::assertSame(['900001'], array_map(strval(...), array_keys($data['stations'])));
        // 5 occupied hours against 14 free ones
        static::assertSame(0.263, $data['groups']['normal']['occupancy']);
        static::assertArrayNotHasKey('fast', $data['groups']);
    }

    public function testGroupBelowTheThresholdIsLeftOut(): void
    {
        $this->boot();
        self::seed('900001', 10, 3600, 0);
        // The only fast station has five days: its figures would be the group's figures
        self::seed('900002', 10, 0, 3600, days: 5);

        $data = $this->get('/api/charging-usage');

        static::assertTrue($data['ready']);
        static::assertSame(['normal'], array_keys($data['groups']));
        static::assertSame(['900001'], array_map(strval(...), array_keys($data['stations'])));
    }

    public function testRowsOutsideTheWindowAndOfUnknownStationsAreIgnored(): void
    {
        $this->boot();
        self::seed('900001', 10, 3600, 0);
        self::seed('900001', 10, 0, 3600, days: 3, last: '2026-09-17');
        self::seed('GONE', 10, 0, 3600);

        $data = $this->get('/api/charging-usage');

        static::assertSame(14, $data['days']);
        static::assertSame('2026-12-03', $data['from']);
        static::assertSame(0.0, $data['groups']['normal']['occupancy']);
        static::assertSame(['900001'], array_map(strval(...), array_keys($data['stations'])));
    }

    public function testFirstDayOfTheWindowStillCounts(): void
    {
        $this->boot();
        self::seed('900001', 10, 3600, 0, days: 14, last: '2026-10-01');

        $data = $this->get('/api/charging-usage');

        // Window: 18.09.–16.12.2026 (90 days)
        static::assertSame('2026-09-18', $data['from']);
        static::assertSame(14, $data['days']);
    }
}
