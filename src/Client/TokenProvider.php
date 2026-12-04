<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Client;

use Aansh\Fonepay\Config\ConnectionConfig;
use Aansh\Fonepay\Data\AccessToken;
use Aansh\Fonepay\Exceptions\AuthenticationException;
use Aansh\Fonepay\Exceptions\MalformedResponseException;
use Aansh\Fonepay\Support\JsonBody;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;

/**
 * Caches the merchant token per connection and prevents concurrent logins.
 * Without this every operation costs two round-trips instead of one.
 */
final class TokenProvider
{
    public function __construct(
        private readonly HttpTransport $transport,
        private readonly ResponseDecoder $decoder,
        private readonly SignatureSigner $signer,
        private readonly CacheFactory $cache,
    ) {}

    public function token(ConnectionConfig $config): AccessToken
    {
        $token = $this->cached($config);

        if ($token !== null) {
            return $token;
        }

        return $this->withLock($config, function () use ($config): AccessToken {
            $token = $this->cached($config);

            if ($token !== null) {
                return $token;
            }

            $token = $this->login($config);

            $ttl = $this->ttl($config, $token);

            if ($ttl > 0) {
                $this->repository($config)->put($this->cacheKey($config), $token->toArrayForCache(), $ttl);
            }

            return $token;
        });
    }

    public function forget(ConnectionConfig $config): void
    {
        $this->repository($config)->forget($this->cacheKey($config));
    }

    private function cached(ConnectionConfig $config): ?AccessToken
    {
        $value = $this->repository($config)->get($this->cacheKey($config));

        if (! is_array($value) || ! isset($value['accessToken']) || ! is_string($value['accessToken']) || $value['accessToken'] === '') {
            return null;
        }

        return AccessToken::fromArray($value);
    }

    private function withLock(ConnectionConfig $config, \Closure $callback): AccessToken
    {
        $repository = $this->repository($config);
        $store = $repository->getStore();

        if (! $store instanceof LockProvider) {
            return $callback();
        }

        /** @var AccessToken $token */
        $token = $store->lock('fonepay:token:'.$config->fingerprint(), 60)
            ->block(30, $callback);

        return $token;
    }

    private function login(ConnectionConfig $config): AccessToken
    {
        $config->requireCredentials();

        $body = JsonBody::encode([
            'username' => $config->username,
            'password' => $config->password,
        ]);

        $response = $this->transport->post(
            config: $config,
            url: $config->url('login'),
            body: $body,
            headers: [
                'Authorization' => 'Basic '.base64_encode($config->username.':'.$config->password),
                'Signature' => $this->signer->sign($config, $body),
            ],
            idempotent: true,
        );

        if ($response->failed()) {
            throw new AuthenticationException(
                'Fonepay authentication failed: '.$this->decoder->message($response, 'check merchant credentials.'),
                $response->status(),
            );
        }

        $payload = $this->decoder->payload($response);
        $token = AccessToken::fromArray($payload);

        if ($token->accessToken === '') {
            throw new MalformedResponseException('Fonepay login response contained no access token.', $response->status());
        }

        return $token;
    }

    private function ttl(ConnectionConfig $config, AccessToken $token): int
    {
        if ($token->expiresIn <= 0) {
            return 0;
        }

        return max(0, $token->expiresIn - $config->tokenTtlMargin);
    }

    private function repository(ConnectionConfig $config): Repository
    {
        return $this->cache->store($config->tokenCacheStore);
    }

    private function cacheKey(ConnectionConfig $config): string
    {
        return 'fonepay:token:'.$config->fingerprint();
    }
}
