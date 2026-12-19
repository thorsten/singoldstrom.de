<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\Co2Factor;
use PHPUnit\Framework\TestCase;

final class Co2FactorTest extends TestCase
{
    public function testWithoutFactorEverythingIsNull(): void
    {
        $factor = new Co2Factor(null, null, 'UBA', null);

        static::assertNull($factor->meta());
        static::assertNull($factor->tonnes(1000.0));
    }

    public function testConvertsKwhToTonnes(): void
    {
        $factor = new Co2Factor(400.0, 2024, 'UBA', 'https://example.org');

        static::assertSame(
            ['gramsPerKwh' => 400.0, 'year' => 2024, 'source' => 'UBA', 'url' => 'https://example.org'],
            $factor->meta(),
        );
        static::assertEqualsWithDelta(4.0, $factor->tonnes(10_000.0), 0.0001);
    }

    public function testAFactorWithoutYearCountsAsMissing(): void
    {
        static::assertNull(new Co2Factor(400.0, null, 'UBA', null)->meta());
    }
}
