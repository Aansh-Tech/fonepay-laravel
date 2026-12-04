<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Client;

use Aansh\Fonepay\Config\ConnectionConfig;
use Aansh\Fonepay\Exceptions\TransportException;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Owns HTTP concerns: one configured client per call, explicit timeouts and a
 * retry loop that only runs for idempotent operations on 429/502/503/504 or
 * connection failures. QR generation is never retried, because a retry can
 * create a second payment intent, and 500 is a business error (unknown
 * reference), not a transient fault.
 */
final class HttpTransport
{
    /**
     * @param  Closure(): Factory  $factoryFactory
     */
    public function __construct(
        private readonly Closure $factoryFactory,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @param  array<string, string>  $headers
     */
    public function post(ConnectionConfig $config, string $url, string $body, array $headers, bool $idempotent): Response
    {
        return $this->send($config, 'POST', $url, $body, $headers, $idempotent);
    }

    /**
     * @param  array<string, string>  $headers
     */
    public function get(ConnectionConfig $config, string $url, array $headers, bool $idempotent = true): Response
    {
        return $this->send($config, 'GET', $url, null, $headers, $idempotent);
    }

    public function factory(): Factory
    {
        return ($this->factoryFactory)();
    }

    /**
     * @param  array<string, string>  $headers
     */
    public function pending(ConnectionConfig $config, array $headers, ?string $body = null): PendingRequest
    {
        $pending = $this->factory()
            ->withHeaders($headers)
            ->timeout($config->timeout)
            ->connectTimeout($config->connectTimeout);

        if ($body !== null) {
            $pending->withBody($body, 'application/json');
        }

        return $pending;
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function send(
        ConnectionConfig $config,
        string $method,
        string $url,
        ?string $body,
        array $headers,
        bool $idempotent,
    ): Response {
        $attempts = $idempotent ? max(1, $config->retryTimes) : 1;
        $startedAt = microtime(true);

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $response = $this->dispatch($config, $method, $url, $body, $headers);
            } catch (ConnectionException $exception) {
                if ($attempt >= $attempts) {
                    throw new TransportException(
                        'Unable to reach Fonepay: '.$exception->getMessage(),
                        0,
                        $exception,
                    );
                }

                $this->backoff($config);

                continue;
            } catch (Throwable $exception) {
                throw new TransportException('Fonepay transport failed: '.$exception->getMessage(), 0, $exception);
            }

            if ($idempotent && $attempt < $attempts && $this->shouldRetry($response)) {
                $this->backoff($config);

                continue;
            }

            $this->log($config, $method, $url, $response, $startedAt, $attempt);

            return $response;
        }

        throw new TransportException('Fonepay request failed.');
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function dispatch(
        ConnectionConfig $config,
        string $method,
        string $url,
        ?string $body,
        array $headers,
    ): Response {
        $pending = $this->pending($config, $headers, $body);

        return $method === 'GET' ? $pending->get($url) : $pending->send($method, $url);
    }

    private function shouldRetry(Response $response): bool
    {
        return $response->status() === 429
            || in_array($response->status(), [502, 503, 504], true);
    }

    private function backoff(ConnectionConfig $config): void
    {
        if ($config->retrySleepMs > 0) {
            usleep($config->retrySleepMs * 1000);
        }
    }

    private function log(
        ConnectionConfig $config,
        string $method,
        string $url,
        Response $response,
        float $startedAt,
        int $attempt,
    ): void {
        if (! $config->debug) {
            return;
        }

        $this->logger->info('fonepay.request', [
            'connection' => $config->name,
            'method' => $method,
            'url' => $url,
            'status' => $response->status(),
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'attempt' => $attempt,
        ]);
    }
}
