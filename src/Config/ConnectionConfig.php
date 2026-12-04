<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Config;

use Aansh\Fonepay\Exceptions\ConfigurationException;

final class ConnectionConfig
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $username,
        public readonly ?string $password,
        public readonly ?string $terminalId,
        public readonly string $baseUrl,
        public readonly string $basePath,
        public readonly ?string $privateKey,
        public readonly ?string $privateKeyPath,
        public readonly ?string $publicKey,
        public readonly ?string $publicKeyPath,
        public readonly float $timeout,
        public readonly float $connectTimeout,
        public readonly int $retryTimes,
        public readonly int $retrySleepMs,
        public readonly ?string $tokenCacheStore,
        public readonly int $tokenTtlMargin,
        public readonly int $banksCacheTtl,
        public readonly ?string $referenceCacheStore,
        public readonly int $referenceTtl,
        public readonly string $paymentMode,
        public readonly string $qrType,
        public readonly bool $debug,
    ) {}

    /**
     * @param  array<string, mixed>  $config
     */
    public static function fromArray(string $name, array $config): self
    {
        return new self(
            name: $name,
            username: self::stringOrNull($config['username'] ?? null),
            password: self::stringOrNull($config['password'] ?? null),
            terminalId: self::stringOrNull($config['terminal_id'] ?? null),
            baseUrl: rtrim((string) ($config['base_url'] ?? ''), '/'),
            basePath: trim((string) ($config['base_path'] ?? ''), '/'),
            privateKey: self::stringOrNull($config['private_key'] ?? null),
            privateKeyPath: self::stringOrNull($config['private_key_path'] ?? null),
            publicKey: self::stringOrNull($config['public_key'] ?? null),
            publicKeyPath: self::stringOrNull($config['public_key_path'] ?? null),
            timeout: (float) ($config['timeout'] ?? 10),
            connectTimeout: (float) ($config['connect_timeout'] ?? 3),
            retryTimes: max(1, (int) ($config['retry_times'] ?? 1)),
            retrySleepMs: max(0, (int) ($config['retry_sleep_ms'] ?? 0)),
            tokenCacheStore: self::stringOrNull($config['token_cache_store'] ?? null),
            tokenTtlMargin: max(0, (int) ($config['token_ttl_margin'] ?? 60)),
            banksCacheTtl: max(0, (int) ($config['banks_cache_ttl'] ?? 0)),
            referenceCacheStore: self::stringOrNull($config['reference_cache_store'] ?? null),
            referenceTtl: max(1, (int) ($config['reference_ttl'] ?? 600)),
            paymentMode: (string) ($config['payment_mode'] ?? 'QR'),
            qrType: (string) ($config['qr_type'] ?? 'INTENT_QR'),
            debug: (bool) ($config['debug'] ?? false),
        );
    }

    public function url(string $path = ''): string
    {
        $segments = array_filter([
            $this->baseUrl,
            $this->basePath,
            ltrim($path, '/'),
        ], static fn (string $segment): bool => $segment !== '');

        return implode('/', $segments);
    }

    public function fingerprint(): string
    {
        return hash('sha256', implode('|', [
            $this->name,
            (string) $this->username,
            (string) $this->password,
            (string) $this->terminalId,
            $this->baseUrl,
            $this->basePath,
            (string) $this->privateKey,
            (string) $this->privateKeyPath,
            (string) $this->publicKey,
            (string) $this->publicKeyPath,
        ]));
    }

    public function requireCredentials(): void
    {
        foreach (['username' => $this->username, 'password' => $this->password, 'terminal_id' => $this->terminalId] as $key => $value) {
            if ($value === null || $value === '') {
                throw new ConfigurationException("Fonepay connection [{$this->name}] is missing [{$key}].");
            }
        }

        if ($this->baseUrl === '') {
            throw new ConfigurationException("Fonepay connection [{$this->name}] is missing [base_url].");
        }
    }

    public function requireTerminalId(): string
    {
        if ($this->terminalId === null || $this->terminalId === '') {
            throw new ConfigurationException("Fonepay connection [{$this->name}] is missing [terminal_id].");
        }

        return $this->terminalId;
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
