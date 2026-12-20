<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\HydroUnit;
use Doctrine\ORM\EntityManagerInterface;

final class ReviewApiTest extends ApiTestCase
{
    public function testListsOnlyCompleteYears(): void
    {
        $this->world(withEstimates: false);

        static::assertSame(['years' => [2025, 2024]], $this->get('/api/review'));
        static::assertResponseHeaderSame('Cache-Control', 'max-age=3600, public');
    }

    public function testReviewOfAYear(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/review/2025');

        static::assertSame(2025, $data['year']);
        static::assertCount(12, $data['months']);
        static::assertSame('2025-01', $data['months'][0]['month']);
        static::assertSame('2025-12', $data['months'][11]['month']);
        static::assertIsArray($data['months']);
        static::assertIsFloat($data['energyMwh']);
        $sum = 0.0;
        foreach ($data['months'] as $month) {
            static::assertIsArray($month);
            static::assertIsFloat($month['energyMwh']);
            $sum += $month['energyMwh'];
        }
        static::assertEqualsWithDelta($data['energyMwh'], $sum, 0.6);
        static::assertSame(2024, $data['previousYear']['year']);
        static::assertGreaterThan($data['previousYear']['energyMwh'], $data['energyMwh']);
        // Same hours every day and a constant fleet: the shortest month is the weakest, a 31-day month the best
        static::assertSame('2025-02', $data['worstMonth']['month']);
        static::assertSame('2025-01', $data['bestMonth']['month']);
        static::assertIsArray($data['buildout']);
        static::assertSame(['added' => 0, 'addedKwp' => null], $data['buildout']['balcony']);
        static::assertSame(2024, $data['co2']['factorYear']);
        static::assertEqualsWithDelta($sum * 0.4, $data['co2']['tonnes'], 1.0);
        // Both hydropower units of the fixture were operating on 31.12.2025: 161 kW × 4,132 h
        static::assertSame(
            ['units' => 2, 'capacityKw' => 161.0, 'annualMwh' => 665.0, 'fullLoadHours' => 4132],
            $data['hydro'],
        );
        // From the published 665 MWh × 400 g/kWh (test config), so both figures on the page fit together
        static::assertSame(266.0, $data['co2']['hydroTonnes']);
        static::assertNull($data['evShare']);
        static::assertSame('Open-Meteo Archiv, Schätzung ohne Satellitenkorrektur', $data['source']);
    }

    public function testReviewWithoutHydropower(): void
    {
        $this->world(withEstimates: false);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->createQuery('DELETE FROM ' . HydroUnit::class)->execute();

        $data = $this->get('/api/review/2025');

        static::assertNull($data['hydro']);
        static::assertNull($data['co2']['hydroTonnes']);
        static::assertIsFloat($data['co2']['tonnes']);
    }

    public function testYearWithoutPreviousYear(): void
    {
        $this->world(withEstimates: false);

        static::assertNull($this->get('/api/review/2024')['previousYear']);
    }

    public function testUnknownOrIncompleteYearIs404(): void
    {
        $this->world(withEstimates: false);

        foreach (['/api/review/2023', '/api/review/2019'] as $url) {
            $this->client->request('GET', $url);
            static::assertResponseStatusCodeSame(404);
        }
    }
}
