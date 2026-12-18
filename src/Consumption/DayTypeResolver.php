<?php

declare(strict_types=1);

namespace App\Consumption;

use DateTimeImmutable;

/**
 * Maps a local calendar day to the BDEW day type. Sundays and public holidays in Bavaria (Schwabmünchen, so
 * including Mariä Himmelfahrt) count as FT; Saturdays and 24.12./31.12. (unless Sunday) as SA.
 */
final class DayTypeResolver
{
    /** @var array<int, array<string, true>> year => set of Y-m-d */
    private array $holidays = [];

    public function resolve(DateTimeImmutable $localDate): DayType
    {
        $day = $localDate->format('Y-m-d');
        if (
            '7' === $localDate->format('N')
            || array_key_exists($day, $this->holidaysOf((int) $localDate->format('Y')))
        ) {
            return DayType::Holiday;
        }
        if ('6' === $localDate->format('N') || in_array($localDate->format('m-d'), ['12-24', '12-31'], true)) {
            return DayType::Saturday;
        }

        return DayType::Workday;
    }

    /** Gregorian Easter Sunday (anonymous Gregorian algorithm, no ext-calendar needed). */
    public static function easterSunday(int $year): DateTimeImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = ((19 * $a) + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + (2 * $e) + (2 * $i) - $h - $k) % 7;
        $m = intdiv($a + (11 * $h) + (22 * $l), 451);
        $month = intdiv($h + $l - (7 * $m) + 114, 31);
        $day = (($h + $l - (7 * $m) + 114) % 31) + 1;

        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
    }

    /**
     * @return array<string, true>
     */
    private function holidaysOf(int $year): array
    {
        if (array_key_exists($year, $this->holidays)) {
            return $this->holidays[$year];
        }

        $easter = self::easterSunday($year);
        $days = [
            sprintf('%04d-01-01', $year),
            sprintf('%04d-01-06', $year),
            $easter->modify('-2 days')->format('Y-m-d'),
            $easter->modify('+1 day')->format('Y-m-d'),
            sprintf('%04d-05-01', $year),
            $easter->modify('+39 days')->format('Y-m-d'),
            $easter->modify('+50 days')->format('Y-m-d'),
            $easter->modify('+60 days')->format('Y-m-d'),
            sprintf('%04d-08-15', $year),
            sprintf('%04d-10-03', $year),
            sprintf('%04d-11-01', $year),
            sprintf('%04d-12-25', $year),
            sprintf('%04d-12-26', $year),
        ];

        return $this->holidays[$year] = array_fill_keys($days, true);
    }
}
