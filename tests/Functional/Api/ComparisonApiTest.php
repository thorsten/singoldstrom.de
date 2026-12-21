<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\ComparisonCapacity;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Test config: Schwabmünchen 10,000, Bobingen 20,000, Königsbrunn 30,000, Landkreis Augsburg 250,000 inhabitants.
 */
final class ComparisonApiTest extends ApiTestCase
{
    private static function capacity(string $key, float $kwp, int $units, string $importedAt): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);
        $em->persist(new ComparisonCapacity($key, $kwp, $units, new DateTimeImmutable($importedAt)));
        $em->flush();
    }

    public function testKwpPerInhabitantInTheOrderOfTheConfig(): void
    {
        $this->world(withEstimates: false);
        self::capacity('09772', 400000.0, 30000, '2026-12-17 03:12 UTC');
        self::capacity('09772125', 30000.0, 2500, '2026-12-17 03:12 UTC');
        self::capacity('09772200', 20000.0, 1500, '2026-12-17 03:12 UTC');
        // Not in the config any more: ignored
        self::capacity('09772999', 5.0, 1, '2026-12-17 03:12 UTC');

        $data = $this->get('/api/comparison');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=3600, public');
        static::assertSame(
            [
                [
                    'name' => 'Schwabmünchen',
                    'own' => true,
                    'district' => false,
                    'kwp' => 20000.0,
                    'units' => 1500,
                    'population' => 10000,
                    'kwpPerCapita' => 2.0,
                ],
                [
                    'name' => 'Bobingen',
                    'own' => false,
                    'district' => false,
                    'kwp' => 30000.0,
                    'units' => 2500,
                    'population' => 20000,
                    'kwpPerCapita' => 1.5,
                ],
                // Königsbrunn has no row and is left out
                [
                    'name' => 'Landkreis Augsburg',
                    'own' => false,
                    'district' => true,
                    'kwp' => 400000.0,
                    'units' => 30000,
                    'population' => 250000,
                    'kwpPerCapita' => 1.6,
                ],
            ],
            $data['areas'],
        );
        static::assertSame('2025-12-31', $data['populationDate']);
        static::assertStringContainsString('Bayerisches Landesamt für Statistik', (string) $data['populationSource']);
        static::assertSame('2026-12-17T04:12:00+01:00', $data['importedAt']);
    }

    public function testEmptyBeforeTheFirstImportWithSums(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/comparison');

        static::assertSame([], $data['areas']);
        static::assertNull($data['importedAt']);
        static::assertSame('2025-12-31', $data['populationDate']);
    }

    public function testOnlySumsArePublished(): void
    {
        $this->world(withEstimates: false);
        self::capacity('09772125', 30000.0, 2500, '2026-12-17 03:12 UTC');

        $body = json_encode($this->get('/api/comparison'), JSON_THROW_ON_ERROR);

        static::assertStringNotContainsString('SEE', $body);
        static::assertStringNotContainsString('09772125', $body);
    }
}
