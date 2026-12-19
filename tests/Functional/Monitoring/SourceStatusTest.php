<?php

declare(strict_types=1);

namespace App\Tests\Functional\Monitoring;

use App\Entity\ImportRun;
use App\Enum\ImportType;
use App\Monitoring\DataHealth;
use App\Monitoring\SourceStatus;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class SourceStatusTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const string NOW = '2026-12-17 11:00:00 UTC'; // 12:00 local, before the stale hour

    private static function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    private static function saveRun(ImportType $type, string $finishedAt, bool $ok = true, string $message = 'ok'): void
    {
        $at = new DateTimeImmutable($finishedAt);
        $run = new ImportRun($type, $at->modify('-1 minute'));
        $ok ? $run->succeed(1, $at, $message) : $run->fail($message, $at);
        self::em()->persist($run);
        self::em()->flush();
    }

    /**
     * @return array<string, string> key => level
     */
    private static function levels(): array
    {
        $status = static::getContainer()->get(SourceStatus::class);
        static::assertInstanceOf(SourceStatus::class, $status);

        return array_column($status->sources(), 'level', 'key');
    }

    public function testUnknownWithoutAnyRun(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();

        static::assertSame(
            [
                'mastr' => 'unknown',
                'charging' => 'unknown',
                'irradiance' => 'unknown',
                'weather' => 'unknown',
                'prices' => 'unknown',
                'evShare' => 'unknown',
                'referenceYear' => 'unknown',
            ],
            self::levels(),
        );
    }

    public function testLevelsByAge(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::saveRun(ImportType::Mastr, '2026-12-14 02:00 UTC'); // 3 days → green
        self::saveRun(ImportType::Charging, '2026-12-07 03:00 UTC'); // 10 days → yellow
        self::saveRun(ImportType::Irradiance, '2026-12-17 10:20 UTC'); // 40 min → yellow
        self::saveRun(ImportType::EvShare, '2026-06-01 04:00 UTC'); // > 120 days → red
        self::saveRun(ImportType::Weather, '2026-12-17 08:30 UTC'); // 2.5 h → yellow

        static::assertSame(
            [
                'mastr' => 'green',
                'charging' => 'yellow',
                'irradiance' => 'yellow',
                'weather' => 'yellow',
                'prices' => 'unknown',
                'evShare' => 'red',
                'referenceYear' => 'unknown',
            ],
            self::levels(),
        );
    }

    public function testFailedLastRun(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::saveRun(ImportType::Mastr, '2026-12-14 02:00 UTC');
        self::saveRun(ImportType::Mastr, '2026-12-16 02:00 UTC', ok: false);
        self::saveRun(ImportType::Irradiance, '2026-12-17 10:45 UTC');
        self::saveRun(ImportType::Irradiance, '2026-12-17 11:00 UTC', ok: false);

        $levels = self::levels();
        static::assertSame('red', $levels['mastr']);
        // Cron: a failed run with a recent success is a warning, not an outage
        static::assertSame('yellow', $levels['irradiance']);
    }

    public function testNeverLeaksRunMessages(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::saveRun(
            ImportType::Mastr,
            '2026-12-16 02:00 UTC',
            ok: false,
            message: 'PDOException in /var/www/html/src/X.php token=secret https://internal.example',
        );

        $client->request('GET', '/api/status');

        static::assertResponseIsSuccessful();
        static::assertResponseHeaderSame('Cache-Control', 'max-age=60, public');
        $body = (string) $client->getResponse()->getContent();
        foreach (['PDOException', '/var/www', 'secret', 'internal.example', 'message'] as $leak) {
            static::assertStringNotContainsString($leak, $body);
        }
        $data = json_decode($body, true);
        static::assertIsArray($data);
        static::assertFalse($data['sources'][0]['lastRunOk']);
    }

    public function testRedSourcesMatchTheStaleBanner(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::saveRun(ImportType::Mastr, '2026-11-01 02:00 UTC'); // red
        self::saveRun(ImportType::Irradiance, '2026-12-17 10:50 UTC'); // green

        $health = static::getContainer()->get(DataHealth::class);
        static::assertInstanceOf(DataHealth::class, $health);
        $red = array_keys(array_filter(self::levels(), static fn(string $level): bool => 'red' === $level));

        static::assertSame(['mastr'], $red);
        static::assertCount(1, $health->problems());
    }
}
