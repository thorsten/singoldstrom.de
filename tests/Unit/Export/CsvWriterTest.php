<?php

declare(strict_types=1);

namespace App\Tests\Unit\Export;

use App\Export\CsvWriter;
use PHPUnit\Framework\TestCase;

final class CsvWriterTest extends TestCase
{
    public function testWritesRfc4180(): void
    {
        $csv = CsvWriter::write(['name', 'value', 'flag', 'empty'], [
            ['Augsburg, Stadt', 1.5, true,  null],
            ['Sag "Hallo"',     2,   false, ''],
            ["Zeile\nzwei",     0.0, false, 'ä'],
        ]);

        static::assertSame(
            "name,value,flag,empty\r\n"
            . "\"Augsburg, Stadt\",1.5,1,\r\n"
            . "\"Sag \"\"Hallo\"\"\",2,0,\r\n"
            . "\"Zeile\nzwei\",0,0,ä\r\n",
            $csv,
        );
    }

    public function testFloatsUseADecimalPointAndNoExponent(): void
    {
        static::assertSame("x\r\n24100000.25\r\n", CsvWriter::write(['x'], [[24_100_000.25]]));
    }
}
