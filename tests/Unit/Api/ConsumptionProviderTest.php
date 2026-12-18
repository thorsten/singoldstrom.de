<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\ConsumptionProvider;
use PHPUnit\Framework\TestCase;

final class ConsumptionProviderTest extends TestCase
{
    public function testSharesAreNotCapped(): void
    {
        $shares = ConsumptionProvider::shares(15_000.0, 10_000.0, [
            ['pvKw' => 2000.0, 'consumptionKw' => 8000.0],
            ['pvKw' => 15_000.0, 'consumptionKw' => 10_000.0],
        ]);

        static::assertSame(1.5, $shares['shareNow']);
        static::assertEqualsWithDelta(17_000 / 18_000, $shares['shareToday'], 0.0001);
    }

    public function testNightGivesZeroNotNull(): void
    {
        $shares = ConsumptionProvider::shares(0.0, 9000.0, [['pvKw' => 0.0, 'consumptionKw' => 9000.0]]);

        static::assertSame(0.0, $shares['shareNow']);
        static::assertSame(0.0, $shares['shareToday']);
    }

    public function testWithoutEstimatesBothAreNull(): void
    {
        static::assertSame(['shareNow' => null, 'shareToday' => null], ConsumptionProvider::shares(null, 9000.0, []));
    }
}
