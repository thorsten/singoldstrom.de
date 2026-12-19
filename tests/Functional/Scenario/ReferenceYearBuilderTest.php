<?php

declare(strict_types=1);

namespace App\Tests\Functional\Scenario;

use App\Scenario\ArchiveIrradianceClient;
use App\Scenario\ReferenceYearBuilder;
use App\Tests\Functional\EstimationTestCase;
use DateTimeImmutable;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class ReferenceYearBuilderTest extends EstimationTestCase
{
    /**
     * Archive answer for a whole year: the same GTI in every hour (the request's start_date decides the year).
     */
    public static function mockArchive(float $gti): void
    {
        $client = new MockHttpClient(static function (string $method, string $url) use ($gti): JsonMockResponse {
            $query = [];
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $year = (int) substr(is_string($query['start_date'] ?? null) ? $query['start_date'] : '2025', 0, 4);
            $times = [];
            for (
                $hour = new DateTimeImmutable($year . '-01-01T00:00Z');
                (int) $hour->format('Y') === $year;
                $hour = $hour->modify('+1 hour')
            ) {
                $times[] = $hour->format('Y-m-d\TH:i');
            }

            return new JsonMockResponse(['hourly' => [
                'time' => $times,
                'global_tilted_irradiance' => array_fill(0, count($times), $gti),
            ]]);
        });
        static::getContainer()->set(
            ArchiveIrradianceClient::class,
            new ArchiveIrradianceClient($client, 48.1789, 10.7578),
        );
    }

    private static function builder(): ReferenceYearBuilder
    {
        $builder = static::getContainer()->get(ReferenceYearBuilder::class);
        static::assertInstanceOf(ReferenceYearBuilder::class, $builder);

        return $builder;
    }

    public function testBuildsHourlyYieldPerKwpAndConsumption(): void
    {
        static::bootKernel();
        self::importMastrFixture();
        self::mockArchive(500.0);

        $data = self::builder()->build(2025);

        static::assertSame(2025, $data['year']);
        static::assertCount(8760, $data['pvPerKwp']);
        static::assertCount(8760, $data['consumptionKw']);
        // 500 W/m² × PR 0.8 ÷ 1000 = 0.4 kWh per kWp and hour
        static::assertEqualsWithDelta(0.4, $data['pvPerKwp'][0], 0.0001);
        // The last hour ends at midnight of the next year, which the archive request does not cover
        static::assertSame(0.0, $data['pvPerKwp'][8759]);
        static::assertEqualsWithDelta(76_500_000, array_sum($data['consumptionKw']), 76_500);
        static::assertSame(780.8, $data['fleetKwpAtBuild']);
        static::assertStringContainsString('Open-Meteo', $data['source']);
    }

    public function testLeapYearHas8784Hours(): void
    {
        static::bootKernel();
        self::importMastrFixture();
        self::mockArchive(0.0);

        static::assertCount(8784, self::builder()->build(2024)['pvPerKwp']);
    }

    public function testFailsWithoutBuckets(): void
    {
        static::bootKernel();
        self::mockArchive(500.0);

        $this->expectException(RuntimeException::class);
        self::builder()->build(2025);
    }
}
