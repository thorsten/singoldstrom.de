<?php

declare(strict_types=1);

namespace App\Mastr;

/**
 * Marks a unit of a municipal operator (an organisation, never a natural person) and carries its register name.
 */
final readonly class MunicipalUnit
{
    public function __construct(
        public ?string $name = null,
    ) {}
}
