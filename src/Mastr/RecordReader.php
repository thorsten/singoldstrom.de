<?php

declare(strict_types=1);

namespace App\Mastr;

use BackedEnum;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Typed access to untrusted import arrays (JSON payloads).
 */
final readonly class RecordReader
{
    /**
     * @param array<array-key, mixed> $data
     */
    public function __construct(
        private array $data,
    ) {}

    /**
     * @throws InvalidRecordException
     */
    public function requiredString(string $key): string
    {
        $value = $this->string($key);
        if (null === $value) {
            throw new InvalidRecordException(sprintf('Field "%s" is required.', $key));
        }

        return $value;
    }

    public function string(string $key): ?string
    {
        if (!array_key_exists($key, $this->data)) {
            return null;
        }
        $value = match (true) {
            is_string($this->data[$key]) => trim($this->data[$key]),
            is_int($this->data[$key]), is_float($this->data[$key]) => (string) $this->data[$key],
            default => '',
        };

        return '' === $value ? null : $value;
    }

    /** Only a real JSON true counts; anything else (missing, "yes", 1) is false */
    public function bool(string $key): bool
    {
        return true === ($this->data[$key] ?? false);
    }

    public function float(string $key): ?float
    {
        if (!array_key_exists($key, $this->data)) {
            return null;
        }
        return is_numeric($this->data[$key]) ? (float) $this->data[$key] : null;
    }

    public function int(string $key): ?int
    {
        $value = $this->float($key);

        return null === $value ? null : (int) round($value);
    }

    /**
     * @throws InvalidRecordException
     */
    public function date(string $key): ?DateTimeImmutable
    {
        $value = $this->string($key);
        if (null === $value) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10), new DateTimeZone('UTC'));
        if (false === $date) {
            throw new InvalidRecordException(sprintf('Field "%s" is not a date: %s', $key, $value));
        }

        return $date;
    }

    /**
     * @template T of BackedEnum
     *
     * @param class-string<T> $enum
     * @param T $default
     *
     * @return T
     */
    public function enum(string $key, string $enum, BackedEnum $default): BackedEnum
    {
        $value = $this->string($key);
        if (null === $value) {
            return $default;
        }

        /** @var T|null $case */
        $case = call_user_func([$enum, 'tryFrom'], $value);

        return $case ?? $default;
    }
}
