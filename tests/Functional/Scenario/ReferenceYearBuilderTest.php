<?php

declare(strict_types=1);

namespace App\Tests\Functional\Scenario;

use App\Scenario\ArchiveIrradianceClient;
use App\Scenario\ArchiveWindClient;
use App\Scenario\ReferenceYearBuilder;
use App\Tests\Functional\EstimationTestCase;
use DateTimeImmutable;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class ReferenceYearBuilderTest extends EstimationTestCase
{
    /**
     * Archive answer for a whole year: the same GTI and the same wind speed in every hour (the request's start_date
     * decides the year). A wind speed of null makes the wind request fail.
     *
     * @param list<int> $windGaps indexes of hours without a wind value
     */
    public static function mockArchive(float $gti, ?float $wind = 6.0, array $windGaps = []): void
    {
        $client = new MockHttpClient(static function (string $method, string $url) use (
            $gti,
            $wind,
            $windGaps,
        ): JsonMockResponse {
            $query = [];
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $isWind = 'wind_speed_100m' === ($query['hourly'] ?? null);
            if ($isWind && null === $wind) {
                return new JsonMockResponse(['error' => true, 'reason' => 'Wind is out today'], ['http_code' => 400]);
            }
            $year = (int) substr(is_string($query['start_date'] ?? null) ? $query['start_date'] : '2025', 0, 4);
            $times = [];
            for (
                $hour = new DateTimeImmutable($year . '-01-01T00:00Z');
                (int) $hour->format('Y') === $year;
                $hour = $hour->modify('+1 hour')
            ) {
                $times[] = $hour->format('Y-m-d\TH:i');
            }

            if ($isWind) {
                $speeds = array_fill(0, count($times), $wind);
                foreach ($windGaps as $gap) {
                    $speeds[$gap] = null;
                }

                return new JsonMockResponse(['hourly' => ['time' => $times, 'wind_speed_100m' => $speeds]]);
            }

            return new JsonMockResponse(['hourly' => [
                'time' => $times,
                'global_tilted_irradiance' => array_fill(0, count($times), $gti),
            ]]);
        });
        static::getContainer()->set(ArchiveWindClient::class, new ArchiveWindClient($client, 48.1789, 10.7578));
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

    public function testBuildsHourlyWindYieldPerKw(): void
    {
        static::bootKernel();
        self::importMastrFixture();
        self::mockArchive(500.0, wind: 6.0);

        $data = self::builder()->build(2025);

        static::assertArrayNotHasKey('windError', $data);
        static::assertArrayHasKey('windPerKw', $data);
        static::assertArrayHasKey('wind', $data);
        static::assertCount(8760, $data['windPerKw'] ?? []);
        // 6 m/s at 100 m are 6.59 m/s at 160 m: (6.59³ − 3³) ÷ (11³ − 3³) × 0.85
        static::assertEqualsWithDelta(0.16904, $data['windPerKw'][0], 0.0001);
        static::assertSame($data['windPerKw'][0], $data['windPerKw'][5000]);
        // The last hour ends at midnight of the next year, which the archive request does not cover
        static::assertSame(0.0, $data['windPerKw'][8759]);
        static::assertSame(1, $data['wind']['missingHours']);
        static::assertSame(round(array_sum($data['windPerKw'] ?? [])), $data['wind']['fullLoadHours']);
        static::assertSame(5500.0, $data['wind']['turbineKw']);
        static::assertSame(160.0, $data['wind']['hubHeightM']);
        static::assertSame(0.2, $data['wind']['shearExponent']);
        static::assertSame(0.85, $data['wind']['lossFactor']);
        static::assertStringContainsString('wind_speed_100m', $data['source']);
    }

    public function testAnHourNeedsTheWindAtItsStartAndItsEnd(): void
    {
        static::bootKernel();
        self::importMastrFixture();
        // No value at 03:00: the hours ending at 03:00 and at 04:00 cannot be averaged
        self::mockArchive(500.0, wind: 6.0, windGaps: [3]);

        $data = self::builder()->build(2025);

        static::assertArrayHasKey('windPerKw', $data);
        static::assertArrayHasKey('wind', $data);
        static::assertGreaterThan(0.0, $data['windPerKw'][1]);
        static::assertSame(0.0, $data['windPerKw'][2]);
        static::assertSame(0.0, $data['windPerKw'][3]);
        static::assertGreaterThan(0.0, $data['windPerKw'][4]);
        static::assertSame(3, $data['wind']['missingHours']);
    }

    public function testBuildsWithoutWindWhenTheWindRequestFails(): void
    {
        static::bootKernel();
        self::importMastrFixture();
        self::mockArchive(500.0, wind: null);

        $data = self::builder()->build(2025);

        static::assertCount(8760, $data['pvPerKwp']);
        static::assertArrayNotHasKey('windPerKw', $data);
        static::assertArrayNotHasKey('wind', $data);
        static::assertArrayHasKey('windError', $data);
        static::assertStringContainsString('Wind is out today', $data['windError'] ?? '');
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
