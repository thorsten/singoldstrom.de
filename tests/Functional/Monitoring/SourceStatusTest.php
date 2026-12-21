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
use PHPUnit\Framework\Attributes\DataProvider;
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
                'chargingLive' => 'unknown',
                'chargingTariff' => 'unknown',
                'irradiance' => 'unknown',
                'weather' => 'unknown',
                'prices' => 'unknown',
                'powerMix' => 'unknown',
                'gridForecast' => 'unknown',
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
        self::saveRun(ImportType::ChargingLive, '2026-12-17 10:15 UTC'); // 45 min → yellow
        self::saveRun(ImportType::ChargingTariff, '2026-12-06 03:30 UTC'); // 11 days → yellow
        self::saveRun(ImportType::EvShare, '2026-06-01 04:00 UTC'); // > 120 days → red
        self::saveRun(ImportType::Weather, '2026-12-17 08:30 UTC'); // 2.5 h → yellow

        static::assertSame(
            [
                'mastr' => 'green',
                'charging' => 'yellow',
                'chargingLive' => 'yellow',
                'chargingTariff' => 'yellow',
                'irradiance' => 'yellow',
                'weather' => 'yellow',
                'prices' => 'unknown',
                'powerMix' => 'unknown',
                'gridForecast' => 'unknown',
                'evShare' => 'red',
                'referenceYear' => 'green',
            ],
            self::levels(),
        );
    }

    /**
     * @return iterable<string, array{list<array{string, bool}>, string}>
     */
    public static function chargingLiveRuns(): iterable
    {
        yield '20 minutes' => [[['2026-12-17 10:40 UTC', true]], 'green'];
        yield '45 minutes' => [[['2026-12-17 10:15 UTC', true]], 'yellow'];
        yield '3 hours' => [[['2026-12-17 08:00 UTC', true]], 'red'];
        yield 'failed after a recent success' => [
            [
                ['2026-12-17 10:40 UTC', true],
                ['2026-12-17 10:50 UTC', false],
            ],
            'yellow',
        ];
    }

    /**
     * @param list<array{string, bool}> $runs
     */
    #[DataProvider('chargingLiveRuns')]
    public function testChargingLiveByTheAgeOfItsLastSuccess(array $runs, string $expected): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        foreach ($runs as [$at, $ok]) {
            self::saveRun(ImportType::ChargingLive, $at, $ok);
        }

        static::assertSame($expected, self::levels()['chargingLive']);
        static::assertSame('Ladesäulen-Status (MobiData BW)', self::source('chargingLive')['label']);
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
        return self::source('referenceYear');
    }

    /**
     * @return array<string, mixed>
     */
    private static function source(string $key): array
    {
        $status = static::getContainer()->get(SourceStatus::class);
        static::assertInstanceOf(SourceStatus::class, $status);
        foreach ($status->sources() as $source) {
            if ($key === $source['key']) {
                return $source;
            }
        }
        static::fail($key . ' missing');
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

    public function testGridForecastByTheAgeOfItsLastFetch(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $em = static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        static::assertInstanceOf(\Doctrine\ORM\EntityManagerInterface::class, $em);
        $fetched = new \DateTimeImmutable('2026-12-17 10:15 UTC');
        $row = new \App\Entity\GridForecast(new \DateTimeImmutable('2026-12-17 22:45 UTC'), $fetched);
        $row->record(0.0, 40000.0, $fetched);
        $em->persist($row);
        $em->flush();

        static::assertSame('green', self::levels()['gridForecast']);
        $source = self::source('gridForecast');
        static::assertSame('Prognose Deutschland (Energy-Charts)', $source['label']);
        static::assertSame('2026-12-17T23:45:00+01:00', $source['dataUntil']);

        // Fetched more than 24 hours ago
        static::mockTime('2026-12-18 10:16:00 UTC');
        static::assertSame('red', self::levels()['gridForecast']);
    }

    /**
     * One series may fail for good while the other keeps the fetch time fresh.
     */
    #[\PHPUnit\Framework\Attributes\TestWith([12000.0, null], 'load missing')]
    #[\PHPUnit\Framework\Attributes\TestWith([null, 40000.0], 'solar missing')]
    public function testGridForecastTurnsYellowWhenOneSeriesIsMissingToday(?float $solarMw, ?float $loadMw): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        $em = static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        static::assertInstanceOf(\Doctrine\ORM\EntityManagerInterface::class, $em);
        $fetched = new \DateTimeImmutable('2026-12-17 10:15 UTC');
        // Yesterday both series were there: that does not count for today
        $old = new \App\Entity\GridForecast(new \DateTimeImmutable('2026-12-16 11:00 UTC'), $fetched);
        $old->record(9000.0, 50000.0, $fetched);
        $em->persist($old);
        $row = new \App\Entity\GridForecast(new \DateTimeImmutable('2026-12-17 11:00 UTC'), $fetched);
        $row->record($solarMw, $loadMw, $fetched);
        $em->persist($row);
        $em->flush();

        static::assertSame('yellow', self::levels()['gridForecast']);
    }

    public function testChargingTariffsAreNamedAndTurnRedAfterTwoMissedWeeks(): void
    {
        static::mockTime(self::NOW);
        static::bootKernel();
        self::saveRun(ImportType::ChargingTariff, '2026-12-01 03:30 UTC'); // 16 days

        static::assertSame('red', self::levels()['chargingTariff']);
        static::assertSame('Ladetarife (MobiData BW)', self::source('chargingTariff')['label']);
    }
}
