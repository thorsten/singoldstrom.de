<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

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
        static::assertNull($data['evShare']);
        static::assertSame('Open-Meteo Archiv, Schätzung ohne Satellitenkorrektur', $data['source']);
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
