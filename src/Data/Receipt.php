<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Data;

use Aansh\Fonepay\Enums\PaymentState;
use Aansh\Fonepay\Support\Money;

/**
 * Proof that a callback was confirmed against the gateway status API.
 * Constructing a Receipt means the server re-checked Fonepay, not that a
 * request payload claimed success.
 */
final readonly class Receipt
{
    public function __construct(
        public string $referenceLabel,
        public PaymentState $state,
        public Money $expectedAmount,
        public ?Money $paidAmount,
        public PaymentStatus $status,
        public bool $amountMatches,
        public \DateTimeImmutable $verifiedAt,
    ) {}

    public function isSuccessful(): bool
    {
        return $this->state->isSuccessful() && $this->amountMatches;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'referenceLabel' => $this->referenceLabel,
            'state' => $this->state->value,
            'expectedAmount' => $this->expectedAmount->toDecimal(),
            'paidAmount' => $this->paidAmount?->toDecimal(),
            'amountMatches' => $this->amountMatches,
            'verifiedAt' => $this->verifiedAt->format(DATE_ATOM),
            'status' => $this->status->toArray(),
        ];
    }
}
