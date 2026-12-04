<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Data;

use Aansh\Fonepay\Support\JsonBody;

final readonly class CallbackPayload
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public ?string $referenceLabel,
        public ?string $prn,
        public ?string $status,
        public ?string $amount,
        public ?string $signature,
        public array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            referenceLabel: self::stringOrNull($data['referenceLabel'] ?? $data['prn'] ?? null),
            prn: self::stringOrNull($data['prn'] ?? null),
            status: self::stringOrNull($data['paymentStatus'] ?? $data['status'] ?? null),
            amount: self::stringOrNull($data['amount'] ?? $data['totalTransactionAmount'] ?? null),
            signature: self::stringOrNull($data['signature'] ?? $data['Signature'] ?? null),
            raw: $data,
        );
    }

    public function withoutSignature(): self
    {
        $raw = $this->raw;
        unset($raw['signature'], $raw['Signature']);

        return new self(
            referenceLabel: $this->referenceLabel,
            prn: $this->prn,
            status: $this->status,
            amount: $this->amount,
            signature: null,
            raw: $raw,
        );
    }

    /**
     * Canonical body used for signature verification when the gateway signs
     * the JSON payload without the signature field itself.
     */
    public function canonicalBody(): string
    {
        return JsonBody::encode($this->withoutSignature()->raw);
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
