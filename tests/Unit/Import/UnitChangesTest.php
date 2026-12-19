<?php

declare(strict_types=1);

namespace App\Tests\Unit\Import;

use App\Import\UnitChanges;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UnitChangesTest extends TestCase
{
    private static function changes(): UnitChanges
    {
        return new UnitChanges(
            comparedTo: new DateTimeImmutable('2026-12-10T03:00:00+00:00'),
            pvAdded: 12,
            pvAddedKwp: 84.2,
            balconyAdded: 5,
            balconyAddedKwp: 4.0,
            pvRemoved: 2,
            pvRemovedKwp: 9.5,
            storageAdded: 7,
            storageAddedKwh: 63.0,
            storageRemoved: 0,
            storageRemovedKwh: 0.0,
        );
    }

    public function testRoundTrip(): void
    {
        $data = self::changes()->toArray();
        static::assertSame('2026-12-10T03:00:00+00:00', $data['comparedTo']);

        // JSON may turn 4.0 into 4: fromArray must accept ints for float fields
        $decoded = json_decode(json_encode($data, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        static::assertIsArray($decoded);
        static::assertEquals(self::changes(), UnitChanges::fromArray($decoded));
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>}>
     */
    public static function brokenData(): iterable
    {
        $valid = self::changes()->toArray();

        yield 'empty' => [[]];
        yield 'missing field' => [array_diff_key($valid, ['pvAdded' => true])];
        yield 'string count' => [['pvAdded' => '12'] + $valid];
        yield 'float count' => [['pvAdded' => 1.5] + $valid];
        yield 'string capacity' => [['pvAddedKwp' => 'viel'] + $valid];
        yield 'bad date' => [['comparedTo' => 'gestern'] + $valid];
        yield 'date not a string' => [['comparedTo' => 20261210] + $valid];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    #[DataProvider('brokenData')]
    public function testRejectsBrokenData(array $data): void
    {
        $this->expectException(InvalidArgumentException::class);
        UnitChanges::fromArray($data);
    }
}
