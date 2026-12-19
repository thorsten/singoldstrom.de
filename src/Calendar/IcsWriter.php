<?php

declare(strict_types=1);

namespace App\Calendar;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Minimal iCalendar writer (RFC 5545): CRLF, lines folded at 75 octets without splitting UTF-8 sequences,
 * text values escaped. Times in UTC.
 */
final class IcsWriter
{
    private const int MAX_OCTETS = 75;

    /**
     * @param list<array{uid: string, start: DateTimeImmutable, end: DateTimeImmutable, summary: string, description: string, url: string}> $events
     */
    public static function calendar(array $events, string $name, DateTimeImmutable $stamp): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Singoldstrom//Beste Zeit fuer Strom//DE',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . self::text($name),
            'REFRESH-INTERVAL;VALUE=DURATION:PT1H',
            'X-PUBLISHED-TTL:PT1H',
        ];
        foreach ($events as $event) {
            array_push(
                $lines,
                'BEGIN:VEVENT',
                'UID:' . $event['uid'],
                'DTSTAMP:' . self::utc($stamp),
                'DTSTART:' . self::utc($event['start']),
                'DTEND:' . self::utc($event['end']),
                'SUMMARY:' . self::text($event['summary']),
                'DESCRIPTION:' . self::text($event['description']),
                'URL:' . $event['url'],
                'TRANSP:TRANSPARENT',
                'END:VEVENT',
            );
        }
        $lines[] = 'END:VCALENDAR';

        return implode('', array_map(static fn(string $line): string => self::fold($line) . "\r\n", $lines));
    }

    private static function utc(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    }

    private static function text(string $value): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], $value);
    }

    /** Continuation lines start with a space, which counts towards their 75 octets */
    private static function fold(string $line): string
    {
        $folded = '';
        $current = '';
        $limit = self::MAX_OCTETS;
        foreach (mb_str_split($line) as $char) {
            if ((strlen($current) + strlen($char)) > $limit) {
                $folded .= $current . "\r\n ";
                $current = '';
                $limit = self::MAX_OCTETS - 1;
            }
            $current .= $char;
        }

        return $folded . $current;
    }
}
