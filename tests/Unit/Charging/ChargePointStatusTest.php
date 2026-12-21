<?php

declare(strict_types=1);

namespace App\Tests\Unit\Charging;

use App\Enum\ChargePointStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ChargePointStatusTest extends TestCase
{
    /** @return iterable<string, array{string, ChargePointStatus}> */
    public static function ocpi(): iterable
    {
        yield 'available' => ['AVAILABLE', ChargePointStatus::Available];
        yield 'charging' => ['CHARGING', ChargePointStatus::Occupied];
        yield 'reserved' => ['RESERVED', ChargePointStatus::Occupied];
        yield 'blocked' => ['BLOCKED', ChargePointStatus::Occupied];
        yield 'inoperative' => ['INOPERATIVE', ChargePointStatus::OutOfService];
        yield 'out of order' => ['OUTOFORDER', ChargePointStatus::OutOfService];
        yield 'unknown' => ['UNKNOWN', ChargePointStatus::Unknown];
        yield 'removed' => ['REMOVED', ChargePointStatus::Unknown];
        yield 'planned' => ['PLANNED', ChargePointStatus::Unknown];
        yield 'empty' => ['', ChargePointStatus::Unknown];
        yield 'lower case' => ['available', ChargePointStatus::Available];
    }

    #[DataProvider('ocpi')]
    public function testMapsOcpiStatus(string $ocpi, ChargePointStatus $expected): void
    {
        static::assertSame($expected, ChargePointStatus::fromOcpi($ocpi));
    }

    public function testApiKeys(): void
    {
        static::assertSame('available', ChargePointStatus::Available->key());
        static::assertSame('occupied', ChargePointStatus::Occupied->key());
        static::assertSame('outOfService', ChargePointStatus::OutOfService->key());
        static::assertSame('unknown', ChargePointStatus::Unknown->key());
    }
}
