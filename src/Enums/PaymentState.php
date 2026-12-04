<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Enums;

enum PaymentState: string
{
    case Completed = 'completed';
    case Pending = 'pending';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Unknown = 'unknown';

    /**
     * @param  array<string, array<int, string>>  $map
     */
    public static function fromGateway(?string $status, array $map = []): self
    {
        if ($status === null || trim($status) === '') {
            return self::Unknown;
        }

        $needle = strtoupper(trim($status));

        foreach ($map as $state => $values) {
            foreach ((array) $values as $value) {
                if (strtoupper(trim((string) $value)) === $needle) {
                    return self::tryFrom((string) $state) ?? self::Unknown;
                }
            }
        }

        return self::tryFrom(strtolower($needle)) ?? self::Unknown;
    }

    public function isSuccessful(): bool
    {
        return $this === self::Completed;
    }

    public function isFinal(): bool
    {
        return $this === self::Completed || $this === self::Failed || $this === self::Cancelled;
    }
}
