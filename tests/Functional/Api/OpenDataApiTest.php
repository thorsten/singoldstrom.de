<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

final class OpenDataApiTest extends ApiTestCase
{
    public function testRecordsComeFromTheDailyFigures(): void
    {
        $this->world();

        $data = $this->get('/api/records');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=300, public');
        static::assertIsArray($data['bestDay']);
        static::assertContains($data['bestDay']['day'], ['2026-12-15', '2026-12-16', '2026-12-17']);
        static::assertSame('2026-12-17', $data['today']['day']);
        static::assertCount(3, $data['milestones']);
    }

    public function testRecordsWithoutData(): void
    {
        $this->world(withEstimates: false);

        $data = $this->get('/api/records');

        static::assertNull($data['bestDay']);
        static::assertSame([], $data['years']);
    }

    public function testMetaAndRecordsCarryTheCo2Factor(): void
    {
        $this->world();

        $meta = $this->get('/api/meta');
        static::assertSame(
            [
                'gramsPerKwh' => 400.0,
                'year' => 2024,
                'source' => 'Umweltbundesamt, Entwicklung der spezifischen Treibhausgas-Emissionen des deutschen Strommix',
                'url' => 'https://www.umweltbundesamt.de/publikationen',
            ],
            $meta['co2'],
        );

        $records = $this->get('/api/records');
        static::assertIsArray($records['co2']);
        static::assertGreaterThan(0.0, $records['co2']['yearTonnes']);
    }
}
