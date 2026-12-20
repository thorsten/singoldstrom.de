<?php

declare(strict_types=1);

namespace App\Grid;

use RuntimeException;

/**
 * Energy-Charts answered HTTP 429.
 */
final class RateLimitedException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $retryAfterSeconds,
    ) {
        parent::__construct($message);
    }
}
