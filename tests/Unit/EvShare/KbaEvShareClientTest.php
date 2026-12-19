<?php

declare(strict_types=1);

namespace App\Tests\Unit\EvShare;

use App\EvShare\KbaEvShareClient;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class KbaEvShareClientTest extends TestCase
{
    private const string FIXTURE = __DIR__ . '/../../Fixtures/kba/ev-share.json';

    public function testParsesPublishedRowsAndQueriesAllAgs(): void
    {
        $url = '';
        $http = new MockHttpClient(static function (string $method, string $requested) use (&$url): MockResponse {
            $url = urldecode($requested);

            return new MockResponse((string) file_get_contents(self::FIXTURE));
        });

        $rows = new KbaEvShareClient($http, 'https://example.test/query')->fetch(['09772200', '09772125']);

        static::assertStringStartsWith('https://example.test/query?', $url);
        static::assertStringContainsString("AGS IN ('09772200','09772125')", $url);
        static::assertStringContainsString('f=json', $url);
        static::assertStringContainsString('returnGeometry=false', $url);
        static::assertSame(
            [
                ['ags' => '09772200', 'municipality' => 'Schwabmünchen', 'period' => '2023-01', 'share' => 3.7],
                ['ags' => '09772200', 'municipality' => 'Schwabmünchen', 'period' => '2026-10', 'share' => 8.2],
                ['ags' => '09772125', 'municipality' => 'Bobingen', 'period' => '2026-07', 'share' => 7.1],
            ],
            $rows,
        );
    }

    public function testErrorObjectWithHttp200Throws(): void
    {
        $http = new MockHttpClient(new JsonMockResponse(['error' => ['code' => 400, 'message' => 'Invalid query']]));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid query');
        new KbaEvShareClient($http, 'https://example.test/query')->fetch(['09772200']);
    }

    public function testHttpErrorThrows(): void
    {
        $http = new MockHttpClient(new MockResponse('down', ['http_code' => 503]));

        $this->expectException(RuntimeException::class);
        new KbaEvShareClient($http, 'https://example.test/query')->fetch(['09772200']);
    }

    public function testRejectsInvalidAgs(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new KbaEvShareClient(new MockHttpClient(), 'https://example.test/query')->fetch(["0977' OR 1=1"]);
    }

    public function testBrokenRowsAreSkipped(): void
    {
        $http = new MockHttpClient(new JsonMockResponse([
            'features' => [
                ['attributes' => [
                    'AGS' => '09772200',
                    'Gemeinde' => 'X',
                    'Berichtszeitpunkt' => '2026-10',
                    'Pkw_Elektro_Anteil' => 1.0,
                ]],
                ['attributes' => [
                    'AGS' => '09772200',
                    'Gemeinde' => 'X',
                    'Berichtszeitpunkt' => '2026.10',
                    'Pkw_Elektro_Anteil' => 'n/a',
                ]],
                'garbage',
            ],
        ]));

        static::assertSame([], new KbaEvShareClient($http, 'https://example.test/query')->fetch(['09772200']));
    }
}
