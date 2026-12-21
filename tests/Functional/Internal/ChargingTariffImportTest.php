<?php

declare(strict_types=1);

namespace App\Tests\Functional\Internal;

use App\Entity\ChargePointTariff;
use App\Entity\ImportRun;
use App\Enum\ImportStatus;
use App\Enum\ImportType;
use App\Repository\ChargePointTariffRepository;
use App\Repository\ImportRunRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ChargingTariffImportTest extends WebTestCase
{
    /**
     * @param list<mixed> $tariffs
     */
    private static function post(KernelBrowser $client, array $tariffs, string $bearer = 'test-import-token'): void
    {
        $client->request(
            'POST',
            '/api/internal/import/charging-tariffs',
            server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $bearer, 'CONTENT_TYPE' => 'application/json'],
            content: json_encode([
                'fetchedAt' => '2026-12-21T03:30:00+00:00',
                'tariffs' => $tariffs,
            ], JSON_THROW_ON_ERROR),
        );
    }

    /** @return array<string, mixed> */
    private static function tariff(string $evseId, float $price = 0.66, ?float $vat = 19.0): array
    {
        return [
            'evseId' => $evseId,
            'energyPrice' => $price,
            'vatPercent' => $vat,
            'taxIncluded' => false,
            'timeFee' => false,
            'updatedAt' => '2026-11-18T13:09:36+00:00',
        ];
    }

    /** @return array<string, ChargePointTariff> */
    private static function stored(): array
    {
        $repository = static::getContainer()->get(ChargePointTariffRepository::class);
        static::assertInstanceOf(ChargePointTariffRepository::class, $repository);

        return $repository->findAllIndexedByEvseId();
    }

    private static function latestRun(): ?ImportRun
    {
        $runs = static::getContainer()->get(ImportRunRepository::class);
        static::assertInstanceOf(ImportRunRepository::class, $runs);

        return $runs->findLatest(ImportType::ChargingTariff);
    }

    public function testStoresTheDelivery(): void
    {
        $client = static::createClient();

        self::post($client, [
            self::tariff('DE*DES*E1'),
            ['timeFee' => true, 'vatPercent' => null, ...self::tariff('DE*PSG*E1', 0.56, null)],
        ]);

        static::assertResponseIsSuccessful();
        static::assertSame(
            ['status' => 'success', 'rowCount' => 2, 'message' => '2 tariffs, 0 skipped'],
            json_decode((string) $client->getResponse()->getContent(), true),
        );
        $stored = self::stored();
        static::assertSame(['DE*DES*E1', 'DE*PSG*E1'], array_keys($stored));
        $first = $stored['DE*DES*E1'];
        static::assertSame([0.66, 19.0, false, false], [
            $first->energyPrice,
            $first->vatPercent,
            $first->taxIncluded,
            $first->timeFee,
        ]);
        static::assertSame('2026-11-18 13:09:36', $first->updatedAt->format('Y-m-d H:i:s'));
        static::assertNull($stored['DE*PSG*E1']->vatPercent);
        static::assertSame(ImportStatus::Success, self::latestRun()?->status);
    }

    public function testNextDeliveryReplacesTheStock(): void
    {
        $client = static::createClient();
        self::post($client, [self::tariff('DE*DES*E1'), self::tariff('DE*DES*E2')]);

        self::post($client, [self::tariff('DE*DES*E2', 0.7), self::tariff('DE*NEW*E1')]);

        static::assertResponseIsSuccessful();
        $stored = self::stored();
        static::assertSame(['DE*DES*E2', 'DE*NEW*E1'], array_keys($stored));
        static::assertSame(0.7, $stored['DE*DES*E2']->energyPrice);
    }

    public function testSkipsUnusableEntriesAndCountsThem(): void
    {
        $client = static::createClient();

        self::post($client, [
            self::tariff('DE*DES*E1'),
            self::tariff('', 0.5),
            self::tariff('DE*ZERO*E1', 0.0),
            self::tariff('DE*HIGH*E1', 5.01),
            ['evseId' => 'DE*NODATE*E1', 'energyPrice' => 0.5],
            'broken',
            // Same point twice: the later entry wins
            self::tariff('DE*DES*E1', 0.5),
        ]);

        static::assertResponseIsSuccessful();
        static::assertSame(
            '1 tariffs, 6 skipped',
            json_decode((string) $client->getResponse()->getContent(), true)['message'],
        );
        static::assertSame(0.5, self::stored()['DE*DES*E1']->energyPrice);
    }

    public function testDeliveryWithoutUsableEntryKeepsTheStock(): void
    {
        $client = static::createClient();
        self::post($client, [self::tariff('DE*DES*E1')]);

        self::post($client, [self::tariff('DE*ZERO*E1', 0.0)]);

        static::assertResponseStatusCodeSame(422);
        static::assertSame(['DE*DES*E1'], array_keys(self::stored()));
        static::assertSame(ImportStatus::Failed, self::latestRun()?->status);

        self::post($client, []);
        static::assertResponseStatusCodeSame(422);
        static::assertSame(['DE*DES*E1'], array_keys(self::stored()));
    }

    public function testRejectsABodyWithoutTariffList(): void
    {
        $client = static::createClient();
        $server = ['HTTP_AUTHORIZATION' => 'Bearer test-import-token', 'CONTENT_TYPE' => 'application/json'];

        $client->request('POST', '/api/internal/import/charging-tariffs', server: $server, content: 'nope');
        static::assertResponseStatusCodeSame(400);

        $client->request('POST', '/api/internal/import/charging-tariffs', server: $server, content: '{"tariffs": 3}');
        static::assertResponseStatusCodeSame(422);
    }

    public function testNeedsTheToken(): void
    {
        $client = static::createClient();

        self::post($client, [self::tariff('DE*DES*E1')], 'wrong');

        static::assertGreaterThanOrEqual(401, $client->getResponse()->getStatusCode());
        static::assertLessThan(404, $client->getResponse()->getStatusCode());
        static::assertSame([], self::stored());
    }
}
