<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\ChangesProvider;
use App\Import\UnitChanges;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class ChangesProviderTest extends TestCase
{
    private static function changes(int $pvAdded = 12, int $pvRemoved = 2, int $storageAdded = 0): UnitChanges
    {
        return new UnitChanges(
            comparedTo: new DateTimeImmutable('2026-12-09T23:30:00+00:00'),
            pvAdded: $pvAdded,
            pvAddedKwp: 0.1 + 0.2 + 84.0,
            balconyAdded: 3,
            balconyAddedKwp: 2.44,
            pvRemoved: $pvRemoved,
            pvRemovedKwp: 9.5,
            storageAdded: $storageAdded,
            storageAddedKwh: 7.0,
            storageRemoved: 0,
            storageRemovedKwh: 0.0,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(UnitChanges $changes): array
    {
        return ChangesProvider::present(
            $changes,
            new DateTimeImmutable('2026-12-16T23:30:00+00:00'),
            new DateTimeZone('Europe/Berlin'),
            3,
        );
    }

    public function testShape(): void
    {
        static::assertSame(
            [
                'importedAt' => '2026-12-17',
                'comparedTo' => '2026-12-10',
                'minGroup' => 3,
                'pv' => ['added' => 12, 'addedKwp' => 84.3, 'removed' => 2, 'removedKwp' => null],
                'balcony' => ['added' => 3],
                'storage' => ['added' => 0, 'addedKwh' => null, 'removed' => 0, 'removedKwh' => null],
            ],
            self::present(self::changes()),
        );
    }

    public function testBalconyCapacityIsNeverPublished(): void
    {
        // 4 new units, 3 of them balcony: both groups pass the threshold, but their difference is one single unit
        $data = self::present(self::changes(pvAdded: 4));

        static::assertSame(['added' => 3], $data['balcony']);
    }

    public function testThreshold(): void
    {
        foreach ([0 => null, 1 => null, 2 => null, 3 => 7.0] as $count => $expected) {
            $data = self::present(self::changes(storageAdded: $count));
            static::assertIsArray($data['storage']);
            static::assertSame($expected, $data['storage']['addedKwh'], sprintf('%d storage units', $count));
        }
    }
}
