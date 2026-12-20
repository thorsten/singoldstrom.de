<?php

declare(strict_types=1);

namespace App\Grid;

use RuntimeException;

/**
 * No grid frequency reading that is fresh enough to show.
 */
final class FrequencyUnavailableException extends RuntimeException {}
