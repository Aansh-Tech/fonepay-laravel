<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Support;

use Aansh\Fonepay\Exceptions\ConfigurationException;
use Stringable;

/**
 * Generates and validates Fonepay reference labels. A label is the idempotency
 * key for one payment attempt, so it must be unique per merchant.
 */
final class ReferenceLabel implements Stringable
{
    public const MAX_LENGTH = 64;

    private function __construct(private readonly string $value) {}

    public static function make(string $prefix = 'FNP', ?string $suffix = null): self
    {
        $prefix = self::sanitize($prefix);
        $unique = $suffix ?? bin2hex(random_bytes(12));

        $value = $prefix === '' ? $unique : $prefix.'-'.$unique;

        return self::fromString($value);
    }

    public static function fromString(string $value): self
    {
        $value = trim($value);

        if ($value === '') {
            throw new ConfigurationException('Reference label must not be empty.');
        }

        if (strlen($value) > self::MAX_LENGTH) {
            throw new ConfigurationException(sprintf(
                'Reference label [%s] exceeds %d characters.',
                $value,
                self::MAX_LENGTH,
            ));
        }

        if (! preg_match('/^[A-Za-z0-9._:-]+$/', $value)) {
            throw new ConfigurationException(sprintf(
                'Reference label [%s] contains unsupported characters.',
                $value,
            ));
        }

        return new self($value);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    private static function sanitize(string $value): string
    {
        return preg_replace('/[^A-Za-z0-9]+/', '', $value) ?? '';
    }
}
