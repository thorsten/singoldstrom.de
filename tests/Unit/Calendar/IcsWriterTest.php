<?php

declare(strict_types=1);

namespace App\Tests\Unit\Calendar;

use App\Calendar\IcsWriter;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class IcsWriterTest extends TestCase
{
    private static function ics(string $description = 'Kurz'): string
    {
        return IcsWriter::calendar(
            [[
                'uid' => '20261217-best-time@singoldstrom.de',
                'start' => new DateTimeImmutable('2026-12-17T11:00:00+01:00'),
                'end' => new DateTimeImmutable('2026-12-17T14:00:00+01:00'),
                'summary' => 'Gute Zeit für Strom (Singoldstrom)',
                'description' => $description,
                'url' => 'https://singoldstrom.de/#beste-zeit',
            ]],
            'Singoldstrom – grüne Stunden',
            new DateTimeImmutable('2026-12-17T10:00:00Z'),
        );
    }

    public function testWritesAValidCalendarWithCrlf(): void
    {
        $ics = self::ics();

        static::assertStringStartsWith("BEGIN:VCALENDAR\r\nVERSION:2.0\r\n", $ics);
        static::assertStringEndsWith("END:VCALENDAR\r\n", $ics);
        static::assertStringContainsString("DTSTART:20261217T100000Z\r\n", $ics);
        static::assertStringContainsString("DTEND:20261217T130000Z\r\n", $ics);
        static::assertStringContainsString("DTSTAMP:20261217T100000Z\r\n", $ics);
        static::assertStringContainsString("UID:20261217-best-time@singoldstrom.de\r\n", $ics);
        static::assertStringContainsString("TRANSP:TRANSPARENT\r\n", $ics);
        static::assertStringContainsString("REFRESH-INTERVAL;VALUE=DURATION:PT1H\r\n", $ics);
        static::assertSame(0, preg_match("/(?<!\r)\n/", $ics), 'bare LF');
    }

    public function testEscapesTextValues(): void
    {
        $ics = self::ics("Preis 8,5 ct; Anteil 80 %\nmehr\\");

        static::assertStringContainsString('DESCRIPTION:Preis 8\\,5 ct\\; Anteil 80 %\\nmehr\\\\', $ics);
    }

    public function testFoldsLongLinesWithoutSplittingUtf8(): void
    {
        $ics = self::ics(str_repeat('ä', 60));

        foreach (explode("\r\n", $ics) as $line) {
            static::assertLessThanOrEqual(75, strlen($line), $line);
            static::assertTrue(mb_check_encoding($line, 'UTF-8'), 'split UTF-8 sequence');
        }
        // Unfolding restores the value
        static::assertStringContainsString('DESCRIPTION:' . str_repeat('ä', 60), str_replace("\r\n ", '', $ics));
    }

    public function testEmptyCalendarIsStillValid(): void
    {
        $ics = IcsWriter::calendar([], 'X', new DateTimeImmutable('2026-12-17T10:00:00Z'));

        static::assertStringNotContainsString('BEGIN:VEVENT', $ics);
        static::assertStringEndsWith("END:VCALENDAR\r\n", $ics);
    }
}
