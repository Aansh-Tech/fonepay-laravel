<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Data;

final readonly class AccessToken
{
    public function __construct(
        public string $username,
        public string $accessToken,
        public string $refreshToken,
        public string $tokenType,
        public int $expiresIn,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            username: (string) ($data['username'] ?? ''),
            accessToken: (string) ($data['accessToken'] ?? ''),
            refreshToken: (string) ($data['refreshToken'] ?? ''),
            tokenType: (string) ($data['tokenType'] ?? 'Bearer'),
            expiresIn: (int) ($data['expiresIn'] ?? 0),
        );
    }

    /**
     * @return array<string, string|int>
     */
    public function toArrayForCache(): array
    {
        return [
            'username' => $this->username,
            'accessToken' => $this->accessToken,
            'refreshToken' => $this->refreshToken,
            'tokenType' => $this->tokenType,
            'expiresIn' => $this->expiresIn,
        ];
    }
}
