<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\RecordsProvider;
use App\Daily\DailyFigures;
use App\Entity\DailyGeneration;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class RecordsProviderTest extends TestCase
{
    private static function day(
        string $date,
        float $kwh,
        float $peakKw = 0.0,
        int $green = 0,
        bool $corrected = false,
    ): DailyGeneration {
        $row = new DailyGeneration(new DateTimeImmutable($date), new DateTimeImmutable('2026-12-19'));
        $noon = new DateTimeImmutable($date . ' 11:00 UTC')->getTimestamp();
        $row->apply(
            new DailyFigures(
                $kwh,
                $peakKw,
                $peakKw > 0 ? $noon : null,
                $green,
                $green > 0 ? $noon : null,
                $green > 0 ? $noon + ($green * 60) : null,
                $corrected,
            ),
            new DateTimeImmutable('2026-12-19'),
        );

        return $row;
    }

    /**
     * @param list<DailyGeneration> $days
     *
     * @return array<string, mixed>
     */
    private static function records(array $days, string $today = '2026-12-19'): array
    {
        return RecordsProvider::fromDays(
            $days,
            $today,
            [50, 100],
            static fn(DateTimeImmutable $t): string => $t->format(DATE_ATOM),
        );
    }

    public function testEmptyTableHasNoRecords(): void
    {
        $records = self::records([]);

        static::assertNull($records['bestDay']);
        static::assertNull($records['peak']);
        static::assertNull($records['longestGreen']);
        static::assertSame([], $records['months']);
        static::assertSame([], $records['years']);
        static::assertSame(
            [['mwh' => 50, 'firstDay' => null], ['mwh' => 100, 'firstDay' => null]],
            $records['milestones'],
        );
        static::assertSame(['day' => '2026-12-19', 'provisional' => true, 'records' => []], $records['today']);
    }

    public function testFindsRecordsAndTheEarliestDayWinsATie(): void
    {
        $records = self::records([
            self::day('2026-06-20', 120_000.0, 15_000.0, 300, corrected: true),
            self::day('2026-06-21', 120_000.0, 18_000.0, 200),
            self::day('2026-07-01', 60_000.0, 9_000.0, 360),
        ]);

        static::assertSame(['day' => '2026-06-20', 'energyKwh' => 120_000.0, 'corrected' => true], $records['bestDay']);
        static::assertIsArray($records['peak']);
        static::assertSame('2026-06-21', $records['peak']['day']);
        static::assertSame(18_000.0, $records['peak']['kw']);
        static::assertIsArray($records['longestGreen']);
        static::assertSame(['2026-07-01', 360], [$records['longestGreen']['day'], $records['longestGreen']['minutes']]);
    }

    public function testMonthsYearsAndMilestones(): void
    {
        $records = self::records([
            self::day('2025-06-01', 40_000.0),
            self::day('2026-05-01', 55_000.0),
            self::day('2026-05-02', 70_000.0),
            self::day('2026-06-01', 101_000.0),
        ]);

        static::assertSame(
            [
                ['month' => '2025-06', 'bestDay' => '2025-06-01', 'energyKwh' => 40_000.0],
                ['month' => '2026-05', 'bestDay' => '2026-05-02', 'energyKwh' => 70_000.0],
                ['month' => '2026-06', 'bestDay' => '2026-06-01', 'energyKwh' => 101_000.0],
            ],
            $records['months'],
        );
        static::assertSame(
            [
                ['year' => 2025, 'energyKwh' => 40_000.0, 'bestDay' => '2025-06-01'],
                ['year' => 2026, 'energyKwh' => 226_000.0, 'bestDay' => '2026-06-01'],
            ],
            $records['years'],
        );
        static::assertSame(
            [['mwh' => 50, 'firstDay' => '2026-05-01'], ['mwh' => 100, 'firstDay' => '2026-06-01']],
            $records['milestones'],
        );
    }

    public function testMonthsCoverOnlyTheCurrentAndThePreviousYear(): void
    {
        $records = self::records([self::day('2024-06-01', 1.0), self::day('2026-06-01', 2.0)]);

        static::assertSame(['2026-06'], array_column($records['months'], 'month'));
        static::assertSame([2024, 2026], array_column($records['years'], 'year'));
    }

    public function testRecordsSetToday(): void
    {
        $records = self::records([
            self::day('2026-12-18', 20_000.0, 5_000.0, 0),
            self::day('2026-12-19', 25_000.0, 4_000.0, 15),
        ]);

        static::assertSame(['bestDay', 'longestGreen'], $records['today']['records']);
    }

    public function testCo2OfTheCurrentYear(): void
    {
        $records = RecordsProvider::fromDays(
            [self::day('2025-12-31', 5_000.0), self::day('2026-01-01', 10_000.0), self::day('2026-06-01', 15_000.0)],
            '2026-12-19',
            [],
            static fn(DateTimeImmutable $t): string => $t->format(DATE_ATOM),
            400.0,
        );

        static::assertSame(['yearTonnes' => 10.0], $records['co2']);
        static::assertNull(self::records([])['co2']);
    }
}
