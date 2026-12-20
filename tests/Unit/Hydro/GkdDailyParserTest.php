<?php

declare(strict_types=1);

namespace App\Tests\Unit\Hydro;

use App\Hydro\GkdDailyParser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class GkdDailyParserTest extends TestCase
{
    public function testReadsTheMeanColumnWithGermanDatesAndDecimals(): void
    {
        $csv =
            "Quelle:;Bayerisches Landesamt für Umwelt\n"
            . "Messstellen-Name:;Türkheim\n"
            . "\n"
            . "Datum;Mittelwert;Maximum;Minimum;Prüfstatus\n"
            . "01.01.2025;12,3;15,0;10,1;Geprüft\n"
            . "02.01.2025;1.234,5;;;Rohdaten\n"
            . "03.01.2025;;;;Rohdaten\n"
            . "04.01.2025;--;;;Rohdaten\n";

        static::assertSame(['2025-01-01' => 12.3, '2025-01-02' => 1234.5], new GkdDailyParser()->parse($csv));
    }

    public function testFallsBackToTheSecondColumnWithoutAHeaderAndAcceptsIsoDates(): void
    {
        static::assertSame(['2025-01-01' => 3.5], new GkdDailyParser()->parse("2025-01-01;3.5;x\r\n"));
    }

    public function testThrowsWithoutAnyDataRow(): void
    {
        $this->expectException(RuntimeException::class);

        new GkdDailyParser()->parse("Quelle:;LfU\nDatum;Mittelwert\n");
    }

    public function testReadsTheRealDownload(): void
    {
        $file = __DIR__ . '/../../Fixtures/gkd/tuerkheim-tageswerte.csv';
        if (!is_file($file)) {
            static::markTestSkipped('The operator has not provided the GKD download yet.');
        }
        $daily = new GkdDailyParser()->parse((string) mb_convert_encoding(
            (string) file_get_contents($file),
            'UTF-8',
            'ISO-8859-1',
        ));

        // Two full years and a part of the third
        static::assertGreaterThan(730, count($daily));
        foreach ($daily as $date => $flow) {
            static::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $date);
            // Türkheim: lowest flow on record 1.32, highest 390 m³/s
            static::assertGreaterThan(0.5, $flow);
            static::assertLessThan(500.0, $flow);
        }
    }
}
