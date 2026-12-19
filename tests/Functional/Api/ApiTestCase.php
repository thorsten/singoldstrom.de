<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Estimation\IrradianceUpdater;
use App\Tests\Functional\EstimationTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Shared fixture world for the public API tests.
 */
abstract class ApiTestCase extends EstimationTestCase
{
    protected KernelBrowser $client;

    /**
     * Fixture world: 17.12.2026 12:00 local time, MaStR fixture imported, estimates for 15.–18.12.
     */
    protected function world(bool $withEstimates = true): void
    {
        static::mockTime(self::NOW);
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::importMastrFixture();
        if ($withEstimates) {
            self::mockOpenMeteo();
            $updater = static::getContainer()->get(IrradianceUpdater::class);
            static::assertInstanceOf(IrradianceUpdater::class, $updater);
            $updater->update();
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function get(string $url): array
    {
        $this->client->request('GET', $url);
        static::assertResponseIsSuccessful();

        /** @var array<string, mixed> */
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
