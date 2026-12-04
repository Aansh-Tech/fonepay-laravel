<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Data;

use Aansh\Fonepay\Support\Money;
use Aansh\Fonepay\Support\ReferenceLabel;

final readonly class GenerateQrRequest
{
    public function __construct(
        public Money $amount,
        public ReferenceLabel $referenceLabel,
        public string $billId,
        public ?string $terminalId = null,
        public ?string $paymentMode = null,
        public ?string $qrType = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $reference = $data['reference_label'] ?? $data['referenceLabel'] ?? $data['reference'] ?? null;
        $billId = $data['bill_id'] ?? $data['billId'] ?? null;

        return new self(
            amount: $data['amount'] instanceof Money
                ? $data['amount']
                : Money::fromDecimal($data['amount'] ?? 0),
            referenceLabel: $reference instanceof ReferenceLabel
                ? $reference
                : ReferenceLabel::fromString((string) $reference),
            billId: (string) ($billId ?? ''),
            terminalId: isset($data['terminal_id']) ? (string) $data['terminal_id'] : (isset($data['terminalId']) ? (string) $data['terminalId'] : null),
            paymentMode: isset($data['payment_mode']) ? (string) $data['payment_mode'] : (isset($data['paymentMode']) ? (string) $data['paymentMode'] : null),
            qrType: isset($data['qr_type']) ? (string) $data['qr_type'] : (isset($data['qrType']) ? (string) $data['qrType'] : null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'amount' => $this->amount,
            'billId' => $this->billId,
            'terminalId' => $this->terminalId,
            'paymentMode' => $this->paymentMode,
            'referenceLabel' => $this->referenceLabel->value(),
            'qrType' => $this->qrType,
        ];
    }
}
