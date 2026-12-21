<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\ComparisonProvider;
use App\Api\LocalTime;
use App\Entity\ComparisonCapacity;
use App\Mastr\ComparisonAreas;
use App\Repository\ComparisonCapacityRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class ComparisonProviderTest extends TestCase
{
    /**
     * @param list<array{key: string, name: string, population: int, own?: bool}> $areas
     * @param list<ComparisonCapacity> $rows
     */
    private static function provider(array $areas, array $rows): ComparisonProvider
    {
        $repository = self::createStub(ComparisonCapacityRepository::class);
        $repository->method('findAll')->willReturn($rows);

        return new ComparisonProvider(
            $repository,
            new ComparisonAreas($areas),
            new LocalTime(new MockClock('2026-12-17 11:00:00 UTC'), 'Europe/Berlin'),
            '2025-12-31',
            'Quelle',
        );
    }

    private static function row(
        string $key,
        float $kwp,
        string $importedAt = '2026-12-17 03:00 UTC',
    ): ComparisonCapacity {
        return new ComparisonCapacity($key, $kwp, 10, new DateTimeImmutable($importedAt));
    }

    public function testAnAreaWithoutInhabitantsIsLeftOutInsteadOfDividingByZero(): void
    {
        $data = self::provider([
            ['key' => '09772200', 'name' => 'A', 'population' => 0, 'own' => true],
            ['key' => '09772125', 'name' => 'B', 'population' => -5],
            ['key' => '09772163', 'name' => 'C', 'population' => 3],
        ], [self::row('09772200', 100.0), self::row('09772125', 100.0), self::row('09772163', 10.0)])
            ->comparison();

        static::assertSame(['C'], array_column($data['areas'], 'name'));
        static::assertSame(3.33, $data['areas'][0]['kwpPerCapita']);
    }

    public function testTheNewestImportDateIsNamed(): void
    {
        $data = self::provider([
            ['key' => '09772200', 'name' => 'A', 'population' => 10],
            ['key' => '09772', 'name' => 'B', 'population' => 10],
        ], [self::row('09772200', 1.0, '2026-12-10 03:00 UTC'), self::row('09772', 1.0, '2026-12-17 03:00 UTC')])
            ->comparison();

        static::assertSame('2026-12-17T04:00:00+01:00', $data['importedAt']);
        static::assertSame([false, true], array_column($data['areas'], 'district'));
        static::assertSame('Quelle', $data['populationSource']);
    }

    public function testWithoutAreasInTheConfig(): void
    {
        $data = self::provider([], [self::row('09772200', 1.0)])->comparison();

        static::assertSame([], $data['areas']);
        static::assertNull($data['importedAt']);
    }
}
