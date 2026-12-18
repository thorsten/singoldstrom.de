<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mastr;

use App\Mastr\DownloadProgress;
use PHPUnit\Framework\TestCase;

final class DownloadProgressTest extends TestCase
{
    private const int MB = 1024 * 1024;

    public function testFormatsWithKnownTotal(): void
    {
        $progress = new DownloadProgress(500 * self::MB, 2000 * self::MB, 100.0);

        static::assertSame('500 MB of 2000 MB (25 %), 5.0 MB/s, 100 s', $progress->format());
    }

    public function testFormatsWithoutTotal(): void
    {
        $progress = new DownloadProgress(300 * self::MB, null, 0.0);

        static::assertSame('300 MB, 0.0 MB/s, 0 s', $progress->format());
    }
}
