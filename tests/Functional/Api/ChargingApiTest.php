<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Charging\Live\LiveChargePoint;
use App\Charging\Tariff\TariffRecord;
use App\Entity\ChargePointLive;
use App\Entity\ChargePointTariff;
use App\Entity\ImportRun;
use App\Enum\ChargePointStatus;
use App\Enum\ImportType;
use App\Import\ChargingImporter;
use App\Map\TileProxy;
use App\Repository\ImportRunRepository;
use App\Tests\Functional\EstimationTestCase;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ChargingApiTest extends EstimationTestCase
{
    private static function importCharging(): void
    {
        $importer = static::getContainer()->get(ChargingImporter::class);
        static::assertInstanceOf(ChargingImporter::class, $importer);
        $importer->import(json_decode(
            (string) file_get_contents(__DIR__ . '/../../Fixtures/charging/charging-schwabmuenchen.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        ));
    }

    public function testGeoJson(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        self::importCharging();

        $client->request('GET', '/api/charging-stations');
        static::assertResponseIsSuccessful();
        static::assertResponseHeaderSame('Content-Type', 'application/geo+json');
        $data = json_decode((string) $client->getResponse()->getContent(), true);

        static::assertSame('FeatureCollection', $data['type']);
        static::assertCount(4, $data['features']);
        $first = $data['features'][0];
        // Ordered by power: the fast charger comes first
        static::assertSame('900002', $first['id']);
        static::assertSame([10.7651, 48.1895], $first['geometry']['coordinates']);
        static::assertSame('fast', $first['properties']['type']);
        static::assertSame(['DC Kupplung Combo', 'DC CHAdeMO'], $first['properties']['connectors']);
    }

    public function testSummaryAndBuildoutContainCharging(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importMastrFixture();
        self::importCharging();

        $client->request('GET', '/api/summary');
        $charging = json_decode((string) $client->getResponse()->getContent(), true)['charging'];
        static::assertSame(4, $charging['stationCount']);
        static::assertSame(9, $charging['chargePointCount']);
        static::assertSame(4, $charging['fastChargePointCount']);
        static::assertSame(677.0, $charging['totalPowerKw']);
        static::assertSame(0, $charging['addedChargePointsThisYear']);

        $client->request('GET', '/api/buildout');
        $years = array_column(json_decode((string) $client->getResponse()->getContent(), true)['years'], null, 'year');
        static::assertSame(22.0, $years[2019]['addedChargingKw']);
        static::assertSame(77.0, $years[2022]['cumulativeChargingKw']);
        static::assertSame(677.0, $years[2026]['cumulativeChargingKw']);
        static::assertSame(9, $years[2026]['cumulativeChargePoints']);
        static::assertSame(4, $years[2024]['addedChargePoints']);
    }

    public function testTileEndpoint(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $dir = sys_get_temp_dir() . '/tiles-' . uniqid();
        static::getContainer()->set(
            TileProxy::class,
            new TileProxy(
                new MockHttpClient(new MockResponse('PNG')),
                'https://tiles.example/{z}/{x}/{y}.png',
                'Test',
                $dir,
                48.1789,
                10.7578,
                8.0,
            ),
        );
        [$x, $y] = TileProxy::tile(48.1789, 10.7578, 15);

        $client->request('GET', sprintf('/tiles/15/%d/%d.png', $x, $y));
        static::assertResponseIsSuccessful();
        static::assertResponseHeaderSame('Content-Type', 'image/png');
        static::assertStringContainsString(
            'max-age=604800',
            (string) $client->getResponse()->headers->get('Cache-Control'),
        );

        $client->request('GET', '/tiles/15/1/1.png');
        static::assertResponseStatusCodeSame(404);
    }

    public function testTileEndpointReportsUpstreamFailure(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        static::getContainer()->set(TileProxy::class, new TileProxy(new MockHttpClient(new MockResponse('', [
            'http_code' => 500,
        ])), 'https://tiles.example/{z}/{x}/{y}.png', 'Test', sys_get_temp_dir() . '/tiles-' . uniqid(), 48.1789, 10.7578, 8.0));
        [$x, $y] = TileProxy::tile(48.1789, 10.7578, 15);

        $client->request('GET', sprintf('/tiles/15/%d/%d.png', $x, $y));
        static::assertResponseStatusCodeSame(502);
    }

    private static function live(
        string $evseId,
        string $locationId,
        float $lat,
        float $lon,
        ChargePointStatus $status,
        ?string $stationId,
        string $fetchedAt = '2026-12-17 10:55:00',
        string $street = 'Lindenweg 7',
        ?float $powerKw = 11.0,
        string $operator = 'eCarUp AG',
    ): void {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);
        $row = new ChargePointLive($evseId, new DateTimeImmutable($fetchedAt));
        $row->record(
            new LiveChargePoint(
                $evseId,
                'datex2_ecomovement',
                $locationId,
                $operator,
                $street,
                $lat,
                $lon,
                $powerKw,
                $status,
                new DateTimeImmutable('2026-12-17 09:00:00'),
            ),
            $stationId,
            new DateTimeImmutable($fetchedAt),
        );
        $em->persist($row);
        $em->flush();
    }

    private static function successfulLiveRun(string $at): void
    {
        $runs = static::getContainer()->get(ImportRunRepository::class);
        static::assertInstanceOf(ImportRunRepository::class, $runs);
        $run = new ImportRun(ImportType::ChargingLive, new DateTimeImmutable($at));
        $run->succeed(3, new DateTimeImmutable($at));
        $runs->save($run);
    }

    public function testLiveBlockOnRegisterStations(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importCharging();
        self::live('E1', 'L1', 48.1792, 10.7581, ChargePointStatus::Available, '900001');
        self::live('E2', 'L1', 48.1792, 10.7581, ChargePointStatus::Occupied, '900001');
        // Not fetched for more than 24 hours: counts as unknown
        self::live('E3', 'L1', 48.1792, 10.7581, ChargePointStatus::Available, '900001', '2026-12-16 09:00:00');
        self::successfulLiveRun('2026-12-17 10:55:00');

        $client->request('GET', '/api/charging-stations');
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        $byId = array_column($data['features'], null, 'id');

        $live = $byId['900001']['properties']['live'];
        static::assertSame('register', $byId['900001']['properties']['origin']);
        static::assertSame([1, 1, 0, 1], [
            $live['available'],
            $live['occupied'],
            $live['outOfService'],
            $live['unknown'],
        ]);
        static::assertSame('unknown', $live['points'][2]['status']);
        static::assertNull($live['points'][2]['since']);
        static::assertSame('2026-12-16T10:00:00+01:00', $live['fetchedAt']);
        static::assertNull($byId['900002']['properties']['live']);
        static::assertSame(['name' => 'MobiData BW', 'fetchedAt' => '2026-12-17T11:55:00+01:00'], $data['liveSource']);
        static::assertResponseHeaderSame('Cache-Control', 'max-age=300, public');
    }

    public function testLiveOnlyStationIsRoundedAndHasNoHouseNumber(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importCharging();
        self::live(
            'E4',
            'L2',
            48.185123,
            10.770456,
            ChargePointStatus::Available,
            null,
            street: 'Lindenweg 7a',
            powerKw: 50.0,
        );
        self::live('E5', 'L2', 48.185123, 10.770456, ChargePointStatus::OutOfService, null, street: 'Lindenweg 7a');

        $client->request('GET', '/api/charging-stations');
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        $byId = array_column($data['features'], null, 'id');

        $feature = $byId['live-L2'];
        static::assertSame([10.77, 48.185], $feature['geometry']['coordinates']);
        static::assertSame('live', $feature['properties']['origin']);
        static::assertSame('Lindenweg', $feature['properties']['street']);
        static::assertSame('', $feature['properties']['postalCode']);
        static::assertSame(2, $feature['properties']['chargePoints']);
        static::assertSame(50.0, $feature['properties']['powerKw']);
        static::assertSame('fast', $feature['properties']['type']);
        static::assertNull($data['liveSource']['fetchedAt']);
    }

    public function testTotalsCountEveryChargePointOnce(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importCharging();
        // Three live points at a station the register lists with two: the station counts with three
        self::live('E1', 'L1', 48.1792, 10.7581, ChargePointStatus::Available, '900001');
        self::live('E2', 'L1', 48.1792, 10.7581, ChargePointStatus::Occupied, '900001');
        // Not fetched for more than 24 hours: unknown, not available
        self::live('E3', 'L1', 48.1792, 10.7581, ChargePointStatus::Available, '900001', '2026-12-16 09:00:00');
        self::live('E4', 'L2', 48.185123, 10.770456, ChargePointStatus::Available, null);
        self::live('E5', 'L2', 48.185123, 10.770456, ChargePointStatus::OutOfService, null);

        $client->request('GET', '/api/charging-stations');
        $data = json_decode((string) $client->getResponse()->getContent(), true);

        static::assertSame(
            [
                'chargePoints' => 12,
                'available' => 2,
                'occupied' => 1,
                'outOfService' => 1,
                'unknown' => 1,
                'withoutLive' => 7,
            ],
            $data['totals'],
        );
    }

    public function testTotalsWithoutLiveData(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        self::importCharging();

        $client->request('GET', '/api/charging-stations');
        $data = json_decode((string) $client->getResponse()->getContent(), true);

        static::assertSame(
            [
                'chargePoints' => 9,
                'available' => 0,
                'occupied' => 0,
                'outOfService' => 0,
                'unknown' => 0,
                'withoutLive' => 9,
            ],
            $data['totals'],
        );
    }

    public function testSummaryCountsTheRegisterOnly(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        self::importCharging();
        $client->request('GET', '/api/summary');
        $before = $client->getResponse()->getContent();
        self::live('E4', 'L2', 48.185123, 10.770456, ChargePointStatus::Available, null);
        $client->request('GET', '/api/summary');

        static::assertSame($before, $client->getResponse()->getContent());
    }

    public function testLiveOnlyOperatorWithoutLegalFormIsNotNamed(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        self::live('E6', 'L3', 48.18, 10.76, ChargePointStatus::Available, null, operator: 'Max Mustermann');
        self::live('E7', 'L4', 48.19, 10.77, ChargePointStatus::Available, null, operator: 'DE*EWE');
        self::live(
            'E8',
            'L5',
            48.17,
            10.75,
            ChargePointStatus::Available,
            null,
            operator: 'BayWa Mobility Solutions GmbH',
        );

        $client->request('GET', '/api/charging-stations');
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        $byId = array_column($data['features'], null, 'id');

        // Could be a private person behind a sharing platform: only names with a legal form are shown
        static::assertSame('Betreiber laut MobiData BW', $byId['live-L3']['properties']['operator']);
        static::assertSame('Betreiber laut MobiData BW', $byId['live-L4']['properties']['operator']);
        static::assertSame('BayWa Mobility Solutions GmbH', $byId['live-L5']['properties']['operator']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function streets(): iterable
    {
        yield 'number first' => ['12 Lindenweg', 'Lindenweg'];
        yield 'number last' => ['Lindenweg 7a', 'Lindenweg'];
        yield 'number range' => ['Lindenweg 7-9', 'Lindenweg'];
        yield 'number with comma' => ['Lindenweg, 7', 'Lindenweg'];
        yield 'addition after the number' => ['Lindenweg 12, Tiefgarage', 'Lindenweg'];
        yield 'word after the number' => ['Lindenweg 7 Hinterhaus', 'Lindenweg'];
        yield 'number with two slashes' => ['Lindenweg 12/1/2', 'Lindenweg'];
        yield 'several numbers' => ['Lindenweg 7-9-11', 'Lindenweg'];
        yield 'bracket after the number' => ['Lindenweg 7 (Hof)', 'Lindenweg'];
        yield 'postal code and town' => ['Lindenweg 7, 86830 Schwabmünchen', 'Lindenweg'];
        yield 'number without space' => ['Lindenweg7', 'Lindenweg'];
        yield 'fraction' => ['Lindenweg 7 1/2', 'Lindenweg'];
        yield 'only a number' => ['86830', ''];
        yield 'number inside the name' => ['Straße des 17. Juni 5', 'Straße des 17. Juni'];
        yield 'no number' => ['Am Römergut', 'Am Römergut'];
    }

    #[DataProvider('streets')]
    public function testLiveOnlyStationLosesHouseNumbersOnBothEnds(string $street, string $expected): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importCharging();
        self::live('E4', 'L2', 48.185123, 10.770456, ChargePointStatus::Available, null, street: $street);

        $client->request('GET', '/api/charging-stations');
        $data = json_decode((string) $client->getResponse()->getContent(), true);

        static::assertSame($expected, array_column($data['features'], null, 'id')['live-L2']['properties']['street']);
    }

    private static function tariff(string $evseId, string $updatedAt, float $price = 0.66, ?float $vat = 19.0): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);
        $em->persist(
            new ChargePointTariff(
                new TariffRecord($evseId, $price, $vat, false, null === $vat, new DateTimeImmutable($updatedAt)),
                new DateTimeImmutable('2026-12-13 03:30:00'),
            ),
        );
        $em->flush();
    }

    public function testAdHocPricePerChargePoint(): void
    {
        static::mockTime(self::NOW);
        $client = static::createClient();
        $client->disableReboot();
        self::importCharging();
        self::live('E1', 'L1', 48.1792, 10.7581, ChargePointStatus::Available, '900001');
        self::live('E2', 'L1', 48.1792, 10.7581, ChargePointStatus::Occupied, '900001');
        self::live('E3', 'L1', 48.1792, 10.7581, ChargePointStatus::Occupied, '900001');
        self::live('E4', 'L1', 48.1792, 10.7581, ChargePointStatus::Occupied, '900001');
        self::live('E5', 'L2', 48.185123, 10.770456, ChargePointStatus::Available, null);
        // 23:30 UTC is already the 19th in local time
        self::tariff('E1', '2026-11-18 23:30:00');
        self::tariff('E2', '2025-12-18 00:00:00', 0.56, null);
        // Older than twelve months on 17.12.2026
        self::tariff('E3', '2025-12-16 00:00:00');
        self::tariff('E5', '2026-11-18 12:00:00');
        self::tariff('UNKNOWN', '2026-11-18 12:00:00');

        $client->request('GET', '/api/charging-stations');
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        $byId = array_column($data['features'], null, 'id');

        $points = $byId['900001']['properties']['live']['points'];
        static::assertSame(
            [
                'energy' => 0.66,
                'vatPercent' => 19.0,
                'taxIncluded' => false,
                'timeFee' => false,
                'updatedAt' => '2026-11-19',
            ],
            $points[0]['price'],
        );
        static::assertSame(
            [
                'energy' => 0.56,
                'vatPercent' => null,
                'taxIncluded' => false,
                'timeFee' => true,
                'updatedAt' => '2025-12-18',
            ],
            $points[1]['price'],
        );
        static::assertNull($points[2]['price']);
        static::assertNull($points[3]['price']);
        // Behind a location known only from the live data can be a private wallbox
        static::assertNull($byId['live-L2']['properties']['live']['points'][0]['price']);
    }
}
