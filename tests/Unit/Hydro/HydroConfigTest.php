<?php

declare(strict_types=1);

namespace App\Tests\Unit\Hydro;

use App\Hydro\HydroConfig;
use PHPUnit\Framework\TestCase;

final class HydroConfigTest extends TestCase
{
    public function testAssumptions(): void
    {
        $config = new HydroConfig(4132, 'Quelle');

        static::assertSame(['fullLoadHours' => 4132, 'source' => 'Quelle'], $config->assumptions());
    }
}
