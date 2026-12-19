<?php

declare(strict_types=1);

namespace App\Tests\Unit\Review;

use App\Review\ReferenceYearFiles;
use PHPUnit\Framework\TestCase;

final class ReferenceYearFilesTest extends TestCase
{
    public function testOnlyCompleteFilesWithMatchingYearCount(): void
    {
        $files = new ReferenceYearFiles(__DIR__ . '/../../Fixtures/review', '/nonexistent');

        static::assertSame([2025, 2024], $files->years());
        static::assertCount(8760, $files->pvPerKwp(2025) ?? []);
        static::assertCount(8784, $files->pvPerKwp(2024) ?? []);
        static::assertNull($files->pvPerKwp(2023));
        static::assertNull($files->pvPerKwp(2022));
    }

    public function testMissingDirectory(): void
    {
        static::assertSame([], new ReferenceYearFiles('/nonexistent', '/nonexistent')->years());
    }

    public function testAlsoReadsGeneratedFilesButPrefersCheckedInOnes(): void
    {
        $generated = sys_get_temp_dir() . '/singold-review-' . bin2hex(random_bytes(4));
        mkdir($generated);
        $source = json_decode((string) file_get_contents(__DIR__ . '/../../Fixtures/review/reference-2025.json'), true);
        static::assertIsArray($source);
        // 2022 has 8760 hours like 2025; a generated 2025 file with other values must not win over the checked-in one
        file_put_contents($generated . '/reference-2022.json', json_encode([...$source, 'year' => 2022]));
        file_put_contents($generated . '/reference-2025.json', json_encode([
            ...$source,
            'pvPerKwp' => array_fill(0, 8760, 9.0),
        ]));

        try {
            $files = new ReferenceYearFiles(__DIR__ . '/../../Fixtures/review', $generated);

            static::assertSame([2025, 2024, 2022], $files->years());
            static::assertSame(0.0, ($files->pvPerKwp(2025) ?? [])[0]);
            static::assertCount(8760, $files->pvPerKwp(2022) ?? []);
        } finally {
            $leftovers = glob($generated . '/*');
            array_map(unlink(...), false === $leftovers ? [] : $leftovers);
            rmdir($generated);
        }
    }
}
