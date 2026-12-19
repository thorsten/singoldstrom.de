<?php

declare(strict_types=1);

namespace App\Mastr;

/**
 * Operator of a unit as far as it may be stored: only whether it is an organisation (no natural person, no personal
 * reference) and, only then, its company name. Unknown operators count as natural persons.
 */
final readonly class Operator
{
    public ?string $name;

    public function __construct(
        public bool $organisation = false,
        ?string $name = null,
    ) {
        // The register sometimes writes the full-width ampersand (U+FF06)
        $name = null === $name ? '' : mb_substr(trim(str_replace('＆', '&', $name)), 0, 200);
        $this->name = $organisation && '' !== $name ? $name : null;
    }

    public static function fromReader(RecordReader $reader): self
    {
        return new self($reader->bool('operatorOrganisation'), $reader->string('operatorName'));
    }

    /**
     * @return array{operatorOrganisation: bool, operatorName: ?string}
     */
    public function toArray(): array
    {
        return ['operatorOrganisation' => $this->organisation, 'operatorName' => $this->name];
    }
}
