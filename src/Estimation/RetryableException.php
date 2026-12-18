<?php

declare(strict_types=1);

namespace App\Estimation;

use RuntimeException;

/**
 * Open-Meteo answered 429 (rate limit) or 503 (overloaded); the HTTP status is the exception code.
 * Both happen on the full quarter hour: the limits count per IP, and on shared hosting other customers' cronjobs
 * hit the same minute; the service itself is busiest at that time too. Waiting for the next minute usually helps.
 */
final class RetryableException extends RuntimeException {}
