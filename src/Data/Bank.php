<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Data;

final readonly class Bank
{
    public function __construct(
        public string $name,
        public string $code,
        public string $icon,
        public string $packageName,
        public string $intentScheme,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: (string) ($data['bankName'] ?? ''),
            code: (string) ($data['bankCode'] ?? ''),
            icon: (string) ($data['bankIcon'] ?? ''),
            packageName: (string) ($data['packageName'] ?? ''),
            intentScheme: (string) ($data['intentScheme'] ?? ''),
        );
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'bankName' => $this->name,
            'bankCode' => $this->code,
            'bankIcon' => $this->icon,
            'packageName' => $this->packageName,
            'intentScheme' => $this->intentScheme,
        ];
    }
}
