<?php

declare(strict_types=1);

namespace App\Tests\Unit\Hydro;

use App\Hydro\HndClient;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

final class HndClientTest extends TestCase
{
    private static function client(string $html, int $status = 200): HndClient
    {
        return new HndClient(new MockHttpClient(new MockResponse($html, ['http_code' => $status])), 'Europe/Berlin');
    }

    private static function table(string $rows): string
    {
        return (
            '<table  class="tblsort"><thead><tr><th>Datum</th><th>Abfluss m³/s</th></tr></thead><tbody>'
            . $rows
            . '</tbody></table>'
        );
    }

    private static function row(string $date, string $value): string
    {
        return '<tr  class="row"><td >' . $date . '</td><td  class="center">' . $value . '</td></tr>';
    }

    public function testReadsTheRealPageAndConvertsLocalTimeToUtc(): void
    {
        $html = (string) file_get_contents(__DIR__ . '/../../Fixtures/hnd/tuerkheim.html');

        $flows = self::client($html)->fetch('https://hnd.test/tuerkheim');

        static::assertCount(8, $flows);
        // 20.12.2026 11:30 local (CET) is 10:30 UTC
        static::assertSame(8.33, $flows[new DateTimeImmutable('2026-12-20 10:30 UTC')->getTimestamp()]);
        static::assertSame(7.95, $flows[new DateTimeImmutable('2026-12-20 08:45 UTC')->getTimestamp()]);
    }

    public function testSkipsRowsWithoutANumberAndReadsThousandsDots(): void
    {
        $flows = self::client(self::table(
            self::row('20.12.2026 11:30', '--')
                . self::row('20.12.2026 11:15', '')
                . self::row('20.12.2026 11:00', '–')
                . self::row('20.12.2026 10:45', '1.234,5')
                . self::row('20.12.2026 10:30', '0,862')
                . self::row('32.13.2026 10:15', '1,0'),
        ))
            ->fetch('https://hnd.test/x');

        static::assertSame(
            [
                new DateTimeImmutable('2026-12-20 09:45 UTC')->getTimestamp() => 1234.5,
                new DateTimeImmutable('2026-12-20 09:30 UTC')->getTimestamp() => 0.862,
            ],
            $flows,
        );
    }

    public function testSummerTimeIsTwoHoursAheadOfUtc(): void
    {
        $flows = self::client(self::table(self::row('01.07.2026 12:00', '5,0')))->fetch('https://hnd.test/x');

        static::assertSame([new DateTimeImmutable('2026-07-01 10:00 UTC')->getTimestamp() => 5.0], $flows);
    }

    public function testTheDoubledHourInOctoberCollapsesToOneInstantPerClockTime(): void
    {
        // 25.10.2026: 02:00–02:45 local exist twice; the page cannot tell them apart
        $flows = self::client(self::table(
            self::row('25.10.2026 02:30', '4,0') . self::row('25.10.2026 02:30', '3,0')
                . self::row('25.10.2026 01:45', '2,0'),
        ))
            ->fetch('https://hnd.test/x');

        static::assertCount(2, $flows);
    }

    public function testPageWithoutTableThrows(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no discharge table');

        self::client('<html><body><p>Wartung</p></body></html>')->fetch('https://hnd.test/x');
    }

    public function testWaterLevelTableThrows(): void
    {
        $html = str_replace('Abfluss m³/s', 'Wasserstand cm', self::table(self::row('20.12.2026 11:30', '123')));

        try {
            self::client($html)->fetch('https://hnd.test/x');
            static::fail('A water level table must be rejected');
        } catch (RuntimeException $e) {
            static::assertSame('HND page has no discharge table', $e->getMessage());
        }
    }

    public function testRequestHasIdleTimeoutAndTotalDurationCap(): void
    {
        $response = new MockResponse(self::table(self::row('20.12.2026 11:30', '5,0')));

        new HndClient(new MockHttpClient($response), 'Europe/Berlin')->fetch('https://hnd.test/x');

        $options = $response->getRequestOptions();
        static::assertEquals(30, $options['timeout']);
        static::assertEquals(45, $options['max_duration']);
    }

    public function testTableWithoutAnyValidRowThrows(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no valid row');

        self::client(self::table(self::row('20.12.2026 11:30', '--')))->fetch('https://hnd.test/x');
    }

    public function testHttpErrorThrows(): void
    {
        $this->expectException(ExceptionInterface::class);

        self::client('nope', 503)->fetch('https://hnd.test/x');
    }
}
