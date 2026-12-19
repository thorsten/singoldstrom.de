<?php

declare(strict_types=1);

namespace App\Tests\Functional\Internal;

use App\Entity\ImportRun;
use App\Entity\PvUnit;
use App\Entity\StorageUnit;
use App\Enum\ImportStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class MastrImportTest extends WebTestCase
{
    private const string FIXTURE = __DIR__ . '/../../Fixtures/mastr/mastr-schwabmuenchen.json';

    /**
     * @return array<string, mixed>
     */
    private static function payload(): array
    {
        /** @var array<string, mixed> */
        return json_decode((string) file_get_contents(self::FIXTURE), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<array-key, mixed>|string $payload
     */
    private static function post(KernelBrowser $client, array|string $payload, string $query = ''): void
    {
        $client->request(
            'POST',
            '/api/internal/import/mastr' . $query,
            server: ['HTTP_AUTHORIZATION' => 'Bearer test-import-token', 'CONTENT_TYPE' => 'application/json'],
            content: is_string($payload) ? $payload : json_encode($payload, JSON_THROW_ON_ERROR),
        );
    }

    private static function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    public function testImportCreatesUnitsAndImportRun(): void
    {
        $client = static::createClient();
        self::post($client, self::payload());

        static::assertResponseIsSuccessful();
        static::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        static::assertSame('success', $data['status']);
        static::assertSame(10, $data['rowCount']);

        $em = self::em();
        static::assertSame(7, $em->getRepository(PvUnit::class)->count());
        static::assertSame(3, $em->getRepository(StorageUnit::class)->count());
        $municipal = $em->getRepository(PvUnit::class)->findBy(['municipal' => true]);
        static::assertCount(1, $municipal);
        static::assertSame('PV Grundschule', $municipal[0]->municipalName);
        $run = $em->getRepository(ImportRun::class)->findOneBy([]);
        static::assertInstanceOf(ImportRun::class, $run);
        static::assertSame(ImportStatus::Success, $run->status);
    }

    public function testReimportUpdatesAndRemovesUnits(): void
    {
        $client = static::createClient();
        self::post($client, self::payload());

        $payload = self::payload();
        static::assertIsArray($payload['pvUnits']);
        array_pop($payload['pvUnits']);
        $payload['pvUnits'][0]['grossKwp'] = 10.5;
        self::post($client, $payload);
        static::assertResponseIsSuccessful();

        $em = self::em();
        $em->clear();
        static::assertSame(6, $em->getRepository(PvUnit::class)->count());
        $unit = $em->getRepository(PvUnit::class)->findOneBy(['mastrNumber' => 'SEE900000000001']);
        static::assertInstanceOf(PvUnit::class, $unit);
        static::assertSame(10.5, $unit->grossKwp);
    }

    public function testPlausibilityCheckRejectsLargeDeviation(): void
    {
        $client = static::createClient();
        self::post($client, self::payload());

        // Remove the 749.5 kWp ground-mounted unit → capacity drops by > 90 %
        $payload = self::payload();
        static::assertIsArray($payload['pvUnits']);
        $payload['pvUnits'] = array_values(array_filter(
            $payload['pvUnits'],
            static fn(array $unit): bool => 'SEE900000000003' !== $unit['mastrNumber'],
        ));
        self::post($client, $payload);

        static::assertResponseStatusCodeSame(422);
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        static::assertSame('failed', $data['status']);
        static::assertStringContainsString('Plausibility check failed', $data['message']);
        static::assertSame(7, self::em()->getRepository(PvUnit::class)->count());

        self::post($client, $payload, '?force=1');
        static::assertResponseIsSuccessful();
    }

    public function testRejectsInvalidPayloads(): void
    {
        $client = static::createClient();

        self::post($client, 'kein json');
        static::assertResponseStatusCodeSame(400);

        self::post($client, ['pvUnits' => []]);
        static::assertResponseStatusCodeSame(422);

        self::post($client, ['pvUnits' => [['grossKwp' => 5]]]);
        static::assertResponseStatusCodeSame(422);
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        static::assertStringContainsString('mastrNumber', $data['message']);
    }

    public function testRequiresToken(): void
    {
        $client = static::createClient();
        $client->request('POST', '/api/internal/import/mastr', content: '{}');

        static::assertResponseStatusCodeSame(401);
    }

    /**
     * @return list<ImportRun>
     */
    private static function runs(): array
    {
        $em = self::em();
        $em->clear();

        return $em->getRepository(ImportRun::class)->findBy([], ['id' => 'ASC']);
    }

    /**
     * Second snapshot: …05 planned → operating (20.0), new balcony …10 (0.6), …06 disappears (6.2),
     * storage …101 decommissioned (9.6), new storage …104 (5.0)
     *
     * @return array<string, mixed>
     */
    private static function changedPayload(): array
    {
        $payload = self::payload();
        static::assertIsArray($payload['pvUnits']);
        static::assertIsArray($payload['storageUnits']);
        $pv = [];
        foreach ($payload['pvUnits'] as $unit) {
            static::assertIsArray($unit);
            if ('SEE900000000006' === $unit['mastrNumber']) {
                continue;
            }
            if ('SEE900000000005' === $unit['mastrNumber']) {
                $unit['status'] = 'operating';
            }
            $pv[] = $unit;
        }
        $pv[] = [
            'mastrNumber' => 'SEE900000000010',
            'grossKwp' => 0.6,
            'status' => 'operating',
            'location' => 'balcony',
        ];
        $storage = [];
        foreach ($payload['storageUnits'] as $unit) {
            static::assertIsArray($unit);
            if ('SEE900000000101' === $unit['mastrNumber']) {
                $unit['status'] = 'decommissioned';
            }
            $storage[] = $unit;
        }
        $storage[] = ['mastrNumber' => 'SEE900000000104', 'usableKwh' => 5.0, 'status' => 'operating'];
        $payload['pvUnits'] = $pv;
        $payload['storageUnits'] = $storage;

        return $payload;
    }

    public function testFirstImportHasNoChanges(): void
    {
        $client = static::createClient();
        self::post($client, self::payload());

        static::assertNull(self::runs()[0]->changes());
    }

    public function testSecondImportCountsChanges(): void
    {
        $client = static::createClient();
        self::post($client, self::payload());
        self::post($client, self::changedPayload());
        static::assertResponseIsSuccessful();

        [$first, $second] = self::runs();
        $changes = $second->changes();
        static::assertNotNull($changes);
        static::assertSame($first->startedAt->getTimestamp(), $changes->comparedTo->getTimestamp());
        static::assertSame(2, $changes->pvAdded);
        static::assertEqualsWithDelta(20.6, $changes->pvAddedKwp, 0.0001);
        static::assertSame(1, $changes->balconyAdded);
        static::assertEqualsWithDelta(0.6, $changes->balconyAddedKwp, 0.0001);
        static::assertSame(1, $changes->pvRemoved);
        static::assertEqualsWithDelta(6.2, $changes->pvRemovedKwp, 0.0001);
        static::assertSame(1, $changes->storageAdded);
        static::assertEqualsWithDelta(5.0, $changes->storageAddedKwh, 0.0001);
        static::assertSame(1, $changes->storageRemoved);
        static::assertEqualsWithDelta(9.6, $changes->storageRemovedKwh, 0.0001);
    }

    public function testFailedRunHasNoChangesAndIsSkippedAsBaseline(): void
    {
        $client = static::createClient();
        self::post($client, self::payload());

        // Drop the 749.5 kWp unit → plausibility check fails
        $rejected = self::payload();
        static::assertIsArray($rejected['pvUnits']);
        $rejected['pvUnits'] = array_values(array_filter(
            $rejected['pvUnits'],
            static fn(array $unit): bool => 'SEE900000000003' !== $unit['mastrNumber'],
        ));
        self::post($client, $rejected);
        static::assertResponseStatusCodeSame(422);

        self::post($client, self::changedPayload());
        static::assertResponseIsSuccessful();

        [$first, $failed, $third] = self::runs();
        static::assertNull($failed->changes());
        $changes = $third->changes();
        static::assertNotNull($changes);
        static::assertSame($first->startedAt->getTimestamp(), $changes->comparedTo->getTimestamp());
        static::assertSame(2, $changes->pvAdded);
    }
}
