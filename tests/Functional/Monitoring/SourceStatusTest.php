<?php

declare(strict_types=1);

namespace App\Tests\Functional\Monitoring;

use App\Entity\ImportRun;
use App\Enum\ImportType;
use App\Monitoring\DataHealth;
use App\Monitoring\SourceStatus;
use App\Review\ReferenceYearFiles;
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
                'hydro' => 'unknown',
                'prices' => 'unknown',
                'powerMix' => 'unknown',
                'evShare' => 'unknown',
                'referenceYear' => 'green',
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
                'hydro' => 'unknown',
                'prices' => 'unknown',
                'powerMix' => 'unknown',
                'evShare' => 'red',
                'referenceYear' => 'green',
            ],
            self::levels(),
        );
    }

    public function testHydroFollowsItsOwnThresholdsAndNamesUnassignedUnits(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();

        self::saveRun(ImportType::Hydro, '2026-12-17 10:30:00 UTC');
        static::assertSame('green', self::levels()['hydro']);

        // A failed last run with a recent success is a warning, not an outage
        self::saveRun(ImportType::Hydro, '2026-12-17 10:45:00 UTC', false, 'https://gauge.test/secret');
        static::assertSame('yellow', self::levels()['hydro']);

        $status = static::getContainer()->get(SourceStatus::class);
        static::assertInstanceOf(SourceStatus::class, $status);
        $hydro = array_values(array_filter(
            $status->sources(),
            static fn(array $source): bool => 'hydro' === $source['key'],
        ))[0];
        static::assertSame('Abfluss (GKD Bayern)', $hydro['label']);
        // No MaStR import in this test: nothing unassigned
        static::assertNull($hydro['note'] ?? null);
        static::assertStringNotContainsString('secret', (string) json_encode($hydro));
    }

    public function testHydroTurnsRedAfterTwelveHours(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::saveRun(ImportType::Hydro, '2026-12-16 22:59:00 UTC');

        static::assertSame('red', self::levels()['hydro']);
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

    /**
     * @return array<string, mixed>
     */
    private static function referenceYear(): array
    {
        $status = static::getContainer()->get(SourceStatus::class);
        static::assertInstanceOf(SourceStatus::class, $status);
        foreach ($status->sources() as $source) {
            if ('referenceYear' === $source['key']) {
                return $source;
            }
        }
        static::fail('referenceYear missing');
    }

    public function testReferenceYearFollowsTheAvailableFilesNotOnlyTheRuns(): void
    {
        // Fixture files: 2025 and 2024
        foreach ([
            '2026-12-17 11:00 UTC' => 'green', // last year's file is there (checked in)
            '2027-01-05 11:00 UTC' => 'green', // before the 8th the server has not built 2026 yet
            '2027-01-10 11:00 UTC' => 'yellow', // after the 8th 2026 is still missing
            '2027-02-02 11:00 UTC' => 'red', // still missing after January
        ] as $now => $level) {
            static::mockTime($now);
            static::bootKernel();
            $source = self::referenceYear();
            static::assertSame($level, $source['level'], $now);
            static::assertSame('2025-12-31T23:59:59+01:00', $source['dataUntil'], $now);
            static::ensureKernelShutdown();
        }
    }

    public function testReferenceYearWithoutAnyFileIsUnknown(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        static::getContainer()->set(ReferenceYearFiles::class, new ReferenceYearFiles('/nonexistent', '/nonexistent'));

        $source = self::referenceYear();
        static::assertSame('unknown', $source['level']);
        static::assertNull($source['dataUntil']);
    }

    public function testPowerMixByTheAgeOfItsNewestStep(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $em = static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        static::assertInstanceOf(\Doctrine\ORM\EntityManagerInterface::class, $em);
        $at = new \DateTimeImmutable('2026-12-17 10:15 UTC');
        $mix = new \App\Entity\GridMix($at, $at);
        $mix->record(['solar' => 1.0], null, $at);
        $em->persist($mix);
        $em->flush();

        static::assertSame('green', self::levels()['powerMix']);

        static::mockTime('2026-12-17 14:00:00 UTC');
        static::assertSame('red', self::levels()['powerMix']);
    }
}
