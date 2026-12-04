<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Client;

use Aansh\Fonepay\Config\ConnectionConfig;
use Aansh\Fonepay\Exceptions\ConfigurationException;
use Aansh\Fonepay\Exceptions\MalformedSignatureException;

/**
 * Signs raw request bodies with the merchant RSA key and verifies callback
 * signatures. The parsed key handle is cached per process and per key source.
 */
final class SignatureSigner
{
    /** @var array<string, \OpenSSLAsymmetricKey> */
    private array $privateKeys = [];

    /** @var array<string, \OpenSSLAsymmetricKey> */
    private array $publicKeys = [];

    public function sign(ConnectionConfig $config, string $body): string
    {
        $key = $this->privateKey($config);

        $signature = '';
        $ok = openssl_sign($body, $signature, $key, OPENSSL_ALGO_SHA256);

        if ($ok !== true) {
            throw new MalformedSignatureException('Unable to sign the Fonepay request body.');
        }

        return base64_encode($signature);
    }

    public function verify(ConnectionConfig $config, string $body, string $signature): bool
    {
        $decoded = base64_decode($signature, true);

        if ($decoded === false || $decoded === '') {
            return false;
        }

        $key = $this->publicKey($config);

        $result = openssl_verify($body, $decoded, $key, OPENSSL_ALGO_SHA256);

        return $result === 1;
    }

    public function hasPublicKey(ConnectionConfig $config): bool
    {
        return $this->publicKeyPem($config) !== null;
    }

    /**
     * Drop the cached key handles for one connection so a rotated key is
     * re-read on the next call.
     */
    public function flush(ConnectionConfig $config): void
    {
        foreach ([$this->privateKeyPem($config), $this->publicKeyPem($config)] as $pem) {
            if ($pem === null) {
                continue;
            }

            $cacheKey = hash('sha256', $pem);
            unset($this->privateKeys[$cacheKey], $this->publicKeys[$cacheKey]);
        }
    }

    private function privateKey(ConnectionConfig $config): \OpenSSLAsymmetricKey
    {
        $pem = $this->privateKeyPem($config);

        if ($pem === null) {
            throw new ConfigurationException(sprintf(
                'Fonepay connection [%s] has no private key configured.',
                $config->name,
            ));
        }

        $cacheKey = hash('sha256', $pem);

        if (isset($this->privateKeys[$cacheKey])) {
            return $this->privateKeys[$cacheKey];
        }

        $key = openssl_pkey_get_private($pem);

        if ($key === false) {
            throw new ConfigurationException(sprintf(
                'Fonepay connection [%s] has an invalid private key.',
                $config->name,
            ));
        }

        return $this->privateKeys[$cacheKey] = $key;
    }

    private function publicKey(ConnectionConfig $config): \OpenSSLAsymmetricKey
    {
        $pem = $this->publicKeyPem($config);

        if ($pem === null) {
            throw new ConfigurationException(sprintf(
                'Fonepay connection [%s] has no public key configured.',
                $config->name,
            ));
        }

        $cacheKey = hash('sha256', $pem);

        if (isset($this->publicKeys[$cacheKey])) {
            return $this->publicKeys[$cacheKey];
        }

        $key = openssl_pkey_get_public($pem);

        if ($key === false) {
            throw new ConfigurationException(sprintf(
                'Fonepay connection [%s] has an invalid public key.',
                $config->name,
            ));
        }

        return $this->publicKeys[$cacheKey] = $key;
    }

    private function privateKeyPem(ConnectionConfig $config): ?string
    {
        if ($config->privateKey !== null) {
            return $config->privateKey;
        }

        if ($config->privateKeyPath !== null) {
            return $this->readPem($config->privateKeyPath, 'private key', $config->name);
        }

        return null;
    }

    private function publicKeyPem(ConnectionConfig $config): ?string
    {
        if ($config->publicKey !== null) {
            return $config->publicKey;
        }

        if ($config->publicKeyPath !== null) {
            return $this->readPem($config->publicKeyPath, 'public key', $config->name);
        }

        return null;
    }

    private function readPem(string $path, string $label, string $connection): string
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new ConfigurationException(sprintf(
                'Fonepay connection [%s] %s file [%s] is missing or unreadable.',
                $connection,
                $label,
                $path,
            ));
        }

        $contents = file_get_contents($path);

        if ($contents === false || trim($contents) === '') {
            throw new ConfigurationException(sprintf(
                'Fonepay connection [%s] %s file [%s] is empty.',
                $connection,
                $label,
                $path,
            ));
        }

        return $contents;
    }
}
