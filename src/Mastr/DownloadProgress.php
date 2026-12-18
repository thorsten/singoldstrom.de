<?php

declare(strict_types=1);

namespace App\Mastr;

/**
 * Snapshot of a running download, formatted for the console log.
 */
final readonly class DownloadProgress
{
    private const int MB = 1024 * 1024;

    public function __construct(
        public int $bytes,
        public ?int $totalBytes,
        public float $seconds,
    ) {}

    public function format(): string
    {
        $line = sprintf('%d MB', intdiv($this->bytes, self::MB));
        if (null !== $this->totalBytes && $this->totalBytes > 0) {
            $line .= sprintf(
                ' of %d MB (%d %%)',
                intdiv($this->totalBytes, self::MB),
                intdiv($this->bytes * 100, $this->totalBytes),
            );
        }

        $rate = $this->seconds > 0.0 ? ($this->bytes / self::MB) / $this->seconds : 0.0;

        return sprintf('%s, %.1f MB/s, %d s', $line, $rate, (int) $this->seconds);
    }
}
