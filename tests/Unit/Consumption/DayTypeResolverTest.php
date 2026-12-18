<?php

declare(strict_types=1);

namespace App\Tests\Unit\Consumption;

use App\Consumption\DayType;
use App\Consumption\DayTypeResolver;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DayTypeResolverTest extends TestCase
{
    public function testEasterSunday(): void
    {
        static::assertSame('2026-04-05', DayTypeResolver::easterSunday(2026)->format('Y-m-d'));
        static::assertSame('2027-03-28', DayTypeResolver::easterSunday(2027)->format('Y-m-d'));
        static::assertSame('2025-04-20', DayTypeResolver::easterSunday(2025)->format('Y-m-d'));
    }

    /**
     * @return iterable<string, array{string, DayType}>
     */
    public static function days(): iterable
    {
        yield 'normal workday' => ['2026-12-17', DayType::Workday];
        yield 'normal saturday' => ['2026-12-19', DayType::Saturday];
        yield 'sunday' => ['2026-12-20', DayType::Holiday];
        yield 'new year' => ['2026-01-01', DayType::Holiday];
        yield 'epiphany' => ['2026-01-06', DayType::Holiday];
        yield 'good friday' => ['2026-04-03', DayType::Holiday];
        yield 'easter monday' => ['2026-04-06', DayType::Holiday];
        yield 'labour day' => ['2026-05-01', DayType::Holiday];
        yield 'ascension' => ['2026-05-14', DayType::Holiday];
        yield 'whit monday' => ['2026-05-25', DayType::Holiday];
        yield 'corpus christi' => ['2026-06-04', DayType::Holiday];
        yield 'assumption' => ['2026-08-15', DayType::Holiday];
        yield 'german unity' => ['2026-10-03', DayType::Holiday];
        yield 'all saints' => ['2026-11-01', DayType::Holiday];
        yield 'christmas' => ['2026-12-25', DayType::Holiday];
        yield 'boxing day' => ['2026-12-26', DayType::Holiday];
        yield 'christmas eve on a thursday' => ['2026-12-24', DayType::Saturday];
        yield 'new years eve on a thursday' => ['2026-12-31', DayType::Saturday];
        yield 'christmas eve on a sunday' => ['2023-12-24', DayType::Holiday];
        yield 'corpus christi 2027' => ['2027-05-27', DayType::Holiday];
    }

    #[DataProvider('days')]
    public function testResolve(string $date, DayType $expected): void
    {
        static::assertSame($expected, new DayTypeResolver()->resolve(new DateTimeImmutable($date . ' 13:00')));
    }
}
