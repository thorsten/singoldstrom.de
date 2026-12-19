<?php

declare(strict_types=1);

namespace App\Tests\Unit\Review;

use App\Review\ReferenceYearFiles;
use PHPUnit\Framework\TestCase;

final class ReferenceYearFilesTest extends TestCase
{
    public function testOnlyCompleteFilesWithMatchingYearCount(): void
    {
        $files = new ReferenceYearFiles(__DIR__ . '/../../Fixtures/review');

        static::assertSame([2025, 2024], $files->years());
        static::assertCount(8760, $files->pvPerKwp(2025) ?? []);
        static::assertCount(8784, $files->pvPerKwp(2024) ?? []);
        static::assertNull($files->pvPerKwp(2023));
        static::assertNull($files->pvPerKwp(2022));
    }

    public function testMissingDirectory(): void
    {
        static::assertSame([], new ReferenceYearFiles('/nonexistent')->years());
    }
}
