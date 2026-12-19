<?php

declare(strict_types=1);

namespace App\Calendar;

use App\Grid\BestTimesProvider;
use DateTimeImmutable;
use Symfony\Component\Clock\ClockInterface;

/**
 * iCal feed of the recommended windows of "Beste Zeit für Strom": today and tomorrow (once its prices are out).
 * One event per day with a stable UID, so a moving window updates the event instead of adding one.
 */
final readonly class BestTimesCalendar
{
    public function __construct(
        private BestTimesProvider $bestTimes,
        private ClockInterface $clock,
    ) {}

    public function ics(string $baseUrl): string
    {
        $events = [];
        /** @var array{date: string, pending: bool, window: array{start: string, end: string}|null, hours: list<array{start: string, renewableShare: ?float, priceEurMwh: ?float}>} $day */
        foreach ($this->bestTimes->bestTimes()['days'] as $day) {
            // Today is never "pending": without any grid data its window would rest on PV alone, so skip it
            if ($day['pending'] || null === $day['window'] || !self::hasGridData($day['hours'])) {
                continue;
            }
            $start = new DateTimeImmutable($day['window']['start']);
            $end = new DateTimeImmutable($day['window']['end']);
            $events[] = [
                'uid' => str_replace('-', '', $day['date']) . '-best-time@singoldstrom.de',
                'start' => $start,
                'end' => $end,
                'summary' => 'Gute Zeit für Strom (Singoldstrom)',
                'description' => self::description($day['hours'], $start, $end, $baseUrl),
                'url' => $baseUrl . '/#beste-zeit',
            ];
        }

        return IcsWriter::calendar($events, 'Singoldstrom – grüne Stunden', $this->clock->now());
    }

    /**
     * @param list<array{start: string, renewableShare: ?float, priceEurMwh: ?float}> $hours
     */
    private static function hasGridData(array $hours): bool
    {
        foreach ($hours as $hour) {
            if (null !== $hour['priceEurMwh'] || null !== $hour['renewableShare']) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array{start: string, renewableShare: ?float, priceEurMwh: ?float}> $hours
     */
    private static function description(
        array $hours,
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        string $baseUrl,
    ): string {
        $prices = [];
        $shares = [];
        foreach ($hours as $hour) {
            $at = new DateTimeImmutable($hour['start']);
            if ($at < $start || $at >= $end) {
                continue;
            }
            if (null !== $hour['priceEurMwh']) {
                $prices[] = $hour['priceEurMwh'];
            }
            if (null !== $hour['renewableShare']) {
                $shares[] = $hour['renewableShare'];
            }
        }

        $parts = ['Viel Sonnen- und Ökostrom bzw. günstiger Börsenpreis: gut für E-Auto, Waschmaschine, Spülmaschine.'];
        if ([] !== $shares) {
            $parts[] = sprintf('Erneuerbare im Netz: rund %s %%.', number_format(
                array_sum($shares) / count($shares),
                0,
                ',',
                '.',
            ));
        }
        if ([] !== $prices) {
            $parts[] = sprintf('Börsenpreis: rund %s ct/kWh (ohne Steuern und Netzentgelte).', number_format(
                (array_sum($prices) / count($prices)) / 10,
                1,
                ',',
                '.',
            ));
        }
        $parts[] = 'Details: ' . $baseUrl . '/#beste-zeit';

        return implode("\n", $parts);
    }
}
