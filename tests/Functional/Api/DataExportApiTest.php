<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use PHPUnit\Framework\Attributes\DataProvider;

final class DataExportApiTest extends ApiTestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function files(): iterable
    {
        yield 'daily' => [
            'tagesertraege',
            'day,energy_kwh,peak_kw,green_minutes,satellite_corrected',
            'https://creativecommons.org/licenses/by/4.0/',
        ];
        yield 'buildout' => [
            'zubau',
            'year,added_units,cumulative_units,added_kwp,cumulative_kwp,added_storage_kwh,cumulative_storage_kwh',
            'https://www.govdata.de/dl-de/by-2-0',
        ];
        yield 'segments' => [
            'nutzungsbereiche',
            'group,segment,units,kwp,share',
            'https://www.govdata.de/dl-de/by-2-0',
        ];
        yield 'ev share' => [
            'e-auto-anteil',
            'municipality,ags,reported_at,ev_share_percent',
            'https://www.govdata.de/dl-de/by-2-0',
        ];
    }

    #[DataProvider('files')]
    public function testDownload(string $name, string $header, string $license): void
    {
        $this->world();

        $this->client->request('GET', '/api/data/' . $name . '.csv');

        static::assertResponseIsSuccessful();
        static::assertResponseHeaderSame('Content-Type', 'text/csv; charset=utf-8');
        static::assertResponseHeaderSame(
            'Content-Disposition',
            'attachment; filename="singoldstrom-' . $name . '.csv"',
        );
        static::assertResponseHeaderSame('Link', '<' . $license . '>; rel="license"');
        static::assertResponseHeaderSame('Cache-Control', 'max-age=3600, public');
        $body = (string) $this->client->getResponse()->getContent();
        static::assertStringStartsWith($header . "\r\n", $body);
        static::assertStringNotContainsString('SEE9', $body, 'no MaStR unit numbers');
    }

    public function testDailyRowsStopAtToday(): void
    {
        $this->world();

        $this->client->request('GET', '/api/data/tagesertraege.csv');

        $lines = array_values(array_filter(explode("\r\n", (string) $this->client->getResponse()->getContent())));
        static::assertSame(
            ['2026-12-15', '2026-12-16', '2026-12-17'],
            array_map(static fn(string $l): string => substr($l, 0, 10), array_slice($lines, 1)),
        );
    }

    public function testUnknownFileIs404(): void
    {
        $this->world(withEstimates: false);

        $this->client->request('GET', '/api/data/geheim.csv');
        static::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/api/data/..%2Fetc.csv');
        static::assertResponseStatusCodeSame(404);
    }
}
