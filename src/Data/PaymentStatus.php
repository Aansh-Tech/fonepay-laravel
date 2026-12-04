<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Data;

use Aansh\Fonepay\Enums\PaymentState;
use Aansh\Fonepay\Support\Money;

final readonly class PaymentStatus
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $referenceLabel,
        public string $prn,
        public string $merchantCode,
        public string $gatewayStatus,
        public PaymentState $state,
        public ?Money $requestedAmount,
        public ?Money $transactionAmount,
        public string $message,
        public ?int $traceId,
        public array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, array<int, string>>  $stateMap
     */
    public static function fromArray(array $data, array $stateMap = [], ?string $referenceLabel = null): self
    {
        return new self(
            referenceLabel: (string) ($referenceLabel ?? $data['referenceLabel'] ?? $data['prn'] ?? ''),
            prn: (string) ($data['prn'] ?? ''),
            merchantCode: (string) ($data['merchantCode'] ?? ''),
            gatewayStatus: (string) ($data['paymentStatus'] ?? ''),
            state: PaymentState::fromGateway(self::stringOrNull($data['paymentStatus'] ?? null), $stateMap),
            requestedAmount: self::money($data['requestedAmount'] ?? null),
            transactionAmount: self::money($data['totalTransactionAmount'] ?? null),
            message: (string) ($data['paymentMessage'] ?? ''),
            traceId: isset($data['fonepayTraceId']) && is_numeric($data['fonepayTraceId'])
                ? (int) $data['fonepayTraceId']
                : null,
            raw: $data,
        );
    }

    public function isSuccessful(): bool
    {
        return $this->state->isSuccessful();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'referenceLabel' => $this->referenceLabel,
            'prn' => $this->prn,
            'merchantCode' => $this->merchantCode,
            'paymentStatus' => $this->gatewayStatus,
            'state' => $this->state->value,
            'requestedAmount' => $this->requestedAmount?->toDecimal(),
            'totalTransactionAmount' => $this->transactionAmount?->toDecimal(),
            'paymentMessage' => $this->message,
            'fonepayTraceId' => $this->traceId,
        ];
    }

    private static function money(mixed $value): ?Money
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return Money::fromDecimal((string) $value);
        }

        return null;
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
