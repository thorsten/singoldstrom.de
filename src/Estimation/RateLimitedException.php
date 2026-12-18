<?php

declare(strict_types=1);

namespace App\Estimation;

use RuntimeException;

/**
 * Open-Meteo answered 429. The limits count per IP; on shared hosting other customers' cronjobs on the same
 * quarter hour can use up the minute limit, so waiting for the next minute usually helps.
 */
final class RateLimitedException extends RuntimeException {}
