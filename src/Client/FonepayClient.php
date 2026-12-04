<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Client;

use Aansh\Fonepay\Config\ConnectionConfig;
use Aansh\Fonepay\Contracts\ReferenceStore;
use Aansh\Fonepay\Data\Bank;
use Aansh\Fonepay\Data\CallbackPayload;
use Aansh\Fonepay\Data\GenerateQrRequest;
use Aansh\Fonepay\Data\PaymentStatus;
use Aansh\Fonepay\Data\QrCode;
use Aansh\Fonepay\Data\Receipt;
use Aansh\Fonepay\Events\CallbackReceived;
use Aansh\Fonepay\Events\PaymentVerified;
use Aansh\Fonepay\Events\QrGenerated;
use Aansh\Fonepay\Exceptions\DuplicateReferenceLabelException;
use Aansh\Fonepay\Exceptions\FonepayException;
use Aansh\Fonepay\Exceptions\InvalidReferenceLabelException;
use Aansh\Fonepay\Exceptions\InvalidTerminalException;
use Aansh\Fonepay\Exceptions\MalformedResponseException;
use Aansh\Fonepay\Exceptions\PaymentNotVerifiedException;
use Aansh\Fonepay\Exceptions\ValidationException;
use Aansh\Fonepay\Support\JsonBody;
use Aansh\Fonepay\Support\Money;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Client\Response;

/**
 * One instance per connection. Stateless apart from the injected collaborators,
 * so it may be resolved, cloned or pooled freely.
 */
final class FonepayClient
{
    /**
     * @param  array<string, array<int, string>>  $stateMap
     */
    public function __construct(
        private readonly ConnectionConfig $config,
        private readonly HttpTransport $transport,
        private readonly TokenProvider $tokens,
        private readonly SignatureSigner $signer,
        private readonly ResponseDecoder $decoder,
        private readonly ReferenceStore $references,
        private readonly CacheFactory $cache,
        private readonly Dispatcher $events,
        private readonly array $stateMap = [],
    ) {}

    public function config(): ConnectionConfig
    {
        return $this->config;
    }

    public function forget(): void
    {
        $this->tokens->forget($this->config);
        $this->signer->flush($this->config);
    }

    public function generateQrCode(GenerateQrRequest $request): QrCode
    {
        $config = $this->config;
        $config->requireCredentials();

        $payload = [
            'amount' => $request->amount,
            'billId' => $request->billId,
            'terminalId' => $request->terminalId ?? $config->requireTerminalId(),
            'paymentMode' => $request->paymentMode ?? $config->paymentMode,
            'referenceLabel' => $request->referenceLabel->value(),
            'qrType' => $request->qrType ?? $config->qrType,
        ];

        $body = JsonBody::encode($payload);
        $token = $this->tokens->token($config);

        $response = $this->transport->post(
            config: $config,
            url: $config->url('generate-intent-qr'),
            body: $body,
            headers: $this->authHeaders($config, $token->accessToken, $body),
            idempotent: false,
        );

        if ($response->status() === 409) {
            throw new DuplicateReferenceLabelException(
                $this->decoder->message($response, 'Fonepay rejected a duplicate reference label.'),
                $response->status(),
            );
        }

        if ($response->status() === 400 || $response->status() === 422) {
            throw new ValidationException($this->decoder->message($response, 'Fonepay rejected the QR request.'), $response->status());
        }

        $this->assertSuccessful($response);

        $qr = QrCode::fromArray($this->decoder->payload($response), $request->referenceLabel->value());

        $this->remember($config, $request->referenceLabel->value(), [
            'prn' => $qr->prn,
            'bill_id' => $request->billId,
            'amount' => $request->amount->toDecimal(),
            'created_at' => time(),
            'qr' => $qr->toArray(),
        ]);

        if ($this->hasListeners(QrGenerated::class)) {
            $this->events->dispatch(new QrGenerated($request, $qr, $config->name));
        }

        return $qr;
    }

    /**
     * Intent-revealing alias for generateQrCode().
     */
    public function createQr(GenerateQrRequest $request): QrCode
    {
        return $this->generateQrCode($request);
    }

    /**
     * Return the cached QR for a reference label, or generate a new one.
     * Fonepay has no endpoint that returns an existing QR, so a repeated
     * reference can only be resumed from the local store; otherwise the
     * gateway's duplicate error is surfaced to the caller.
     */
    public function generateOrResume(GenerateQrRequest $request): QrCode
    {
        $existing = $this->references->get($this->referenceKey($this->config, $request->referenceLabel->value()));

        if ($existing !== null && isset($existing['qr']) && is_array($existing['qr'])) {
            return QrCode::fromArray($existing['qr'], $request->referenceLabel->value());
        }

        return $this->generateQrCode($request);
    }

    /**
     * @return list<Bank>
     */
    public function getBanks(): array
    {
        $config = $this->config;

        $cached = $config->banksCacheTtl > 0
            ? $this->repository($config)->get($this->banksKey($config))
            : null;

        if (is_array($cached)) {
            return array_values(array_map(static fn (array $bank): Bank => Bank::fromArray($bank), $cached));
        }

        $body = JsonBody::encode([]);
        $token = $this->tokens->token($config);

        $response = $this->transport->get(
            config: $config,
            url: $config->url('banks/list'),
            headers: array_merge($this->authHeaders($config, $token->accessToken, $body), [
                'paymentMode' => 'INTENT',
            ]),
        );

        $this->assertSuccessful($response);

        $payload = $this->decoder->payload($response);
        $rows = $payload['bankDetails'] ?? [];

        if (! is_array($rows)) {
            throw new MalformedResponseException('Fonepay bank list response is malformed.', $response->status());
        }

        $banks = [];

        foreach ($rows as $row) {
            if (is_array($row)) {
                $banks[] = Bank::fromArray($row);
            }
        }

        if ($config->banksCacheTtl > 0) {
            $this->repository($config)->put(
                $this->banksKey($config),
                array_map(static fn (Bank $bank): array => $bank->toArray(), $banks),
                $config->banksCacheTtl,
            );
        }

        return $banks;
    }

    public function getPaymentStatus(string $referenceLabel): PaymentStatus
    {
        $config = $this->config;
        $config->requireCredentials();

        $body = JsonBody::encode([
            'terminalId' => $config->requireTerminalId(),
            'referenceLabel' => $referenceLabel,
        ]);

        $token = $this->tokens->token($config);

        $response = $this->transport->post(
            config: $config,
            url: $config->url('thirdPartyDynamicQrGetStatus'),
            body: $body,
            headers: $this->authHeaders($config, $token->accessToken, $body),
            idempotent: true,
        );

        if ($response->status() === 409) {
            throw new InvalidTerminalException($this->decoder->message($response, 'Fonepay rejected the terminal id.'), $response->status());
        }

        if ($response->status() === 500) {
            throw new InvalidReferenceLabelException(
                $this->decoder->message($response, 'Fonepay does not know this reference label.'),
                $response->status(),
            );
        }

        $this->assertSuccessful($response);

        return PaymentStatus::fromArray($this->decoder->payload($response), $this->stateMap, $referenceLabel);
    }

    /**
     * Poll several reference labels concurrently, sharing one token.
     *
     * @param  list<string>  $referenceLabels
     * @return array<string, PaymentStatus|\Throwable>
     */
    public function getPaymentStatuses(array $referenceLabels, int $concurrency = 5): array
    {
        if ($referenceLabels === []) {
            return [];
        }

        $config = $this->config;
        $config->requireCredentials();

        $token = $this->tokens->token($config);
        $terminalId = $config->requireTerminalId();
        $url = $config->url('thirdPartyDynamicQrGetStatus');

        /** @var array<string, string> $bodies */
        $bodies = [];

        foreach ($referenceLabels as $referenceLabel) {
            $bodies[$referenceLabel] = JsonBody::encode([
                'terminalId' => $terminalId,
                'referenceLabel' => $referenceLabel,
            ]);
        }

        $headers = [];

        foreach ($bodies as $referenceLabel => $body) {
            $headers[$referenceLabel] = $this->authHeaders($config, $token->accessToken, $body);
        }

        $responses = $this->transport->pending($config, [])->pool(function ($pool) use ($bodies, $headers, $url): void {
            foreach ($bodies as $referenceLabel => $body) {
                $pool->as($referenceLabel)
                    ->withHeaders($headers[$referenceLabel])
                    ->timeout($this->config->timeout)
                    ->connectTimeout($this->config->connectTimeout)
                    ->withBody($body, 'application/json')
                    ->post($url);
            }
        }, max(1, $concurrency));

        $results = [];

        foreach ($responses as $referenceLabel => $response) {
            $referenceLabel = (string) $referenceLabel;

            if ($response instanceof \Throwable) {
                $results[$referenceLabel] = new FonepayException(
                    'Fonepay status request failed: '.$response->getMessage(),
                    0,
                    $response,
                );

                continue;
            }

            if (! $response instanceof Response) {
                $results[$referenceLabel] = new MalformedResponseException('Fonepay status request returned an unexpected result.');

                continue;
            }

            $results[$referenceLabel] = $this->mapStatusResponse($response, $referenceLabel);
        }

        return $results;
    }

    /**
     * Confirm a payment server-side. The callback payload is treated as a hint
     * only: the state and amount always come from the status API.
     */
    public function verifyPayment(
        string $referenceLabel,
        Money|string|int|float $expectedAmount,
        ?CallbackPayload $callback = null,
    ): Receipt {
        if ($callback !== null && $this->hasListeners(CallbackReceived::class)) {
            $this->events->dispatch(new CallbackReceived($callback, $this->config->name));
        }

        $status = $this->getPaymentStatus($referenceLabel);
        $expected = $expectedAmount instanceof Money
            ? $expectedAmount
            : Money::fromDecimal($expectedAmount);

        $paid = $status->transactionAmount ?? $status->requestedAmount;
        $amountMatches = $paid !== null && $paid->equals($expected);

        $receipt = new Receipt(
            referenceLabel: $referenceLabel,
            state: $status->state,
            expectedAmount: $expected,
            paidAmount: $paid,
            status: $status,
            amountMatches: $amountMatches,
            verifiedAt: new \DateTimeImmutable,
        );

        if (! $receipt->isSuccessful()) {
            throw new PaymentNotVerifiedException(sprintf(
                'Payment [%s] is not verified: state [%s], amount matches [%s].',
                $referenceLabel,
                $status->state->value,
                $amountMatches ? 'yes' : 'no',
            ));
        }

        if ($this->hasListeners(PaymentVerified::class)) {
            $this->events->dispatch(new PaymentVerified($receipt, $this->config->name));
        }

        return $receipt;
    }

    public function verifyCallbackSignature(CallbackPayload $payload, ?string $rawBody = null): bool
    {
        if (! $this->signer->hasPublicKey($this->config)) {
            return false;
        }

        $signature = $payload->signature;

        if ($signature === null || $signature === '') {
            return false;
        }

        // Verify the verbatim HTTP body when the caller has it, otherwise the
        // canonical payload. Exactly one body is checked so the signed bytes
        // and the parsed fields can never disagree.
        $body = $rawBody !== null && $rawBody !== ''
            ? $rawBody
            : $payload->canonicalBody();

        return $this->signer->verify($this->config, $body, $signature);
    }

    private function mapStatusResponse(Response $response, string $referenceLabel): PaymentStatus|\Throwable
    {
        if ($response->status() === 409) {
            return new InvalidTerminalException($this->decoder->message($response, 'Fonepay rejected the terminal id.'), $response->status());
        }

        if ($response->status() === 500) {
            return new InvalidReferenceLabelException(
                $this->decoder->message($response, 'Fonepay does not know this reference label.'),
                $response->status(),
            );
        }

        if ($response->failed()) {
            return new FonepayException($this->decoder->message($response), $response->status());
        }

        try {
            return PaymentStatus::fromArray($this->decoder->payload($response), $this->stateMap, $referenceLabel);
        } catch (\Throwable $exception) {
            return $exception;
        }
    }

    /**
     * @return array<string, string>
     */
    private function authHeaders(ConnectionConfig $config, string $accessToken, string $body): array
    {
        return [
            'Authorization' => $accessToken,
            'Signature' => $this->signer->sign($config, $body),
            'Accept' => 'application/json',
        ];
    }

    private function assertSuccessful(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        throw new FonepayException(
            $this->decoder->message($response),
            $response->status(),
        );
    }

    private function hasListeners(string $event): bool
    {
        return $this->events->hasListeners($event);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function remember(ConnectionConfig $config, string $referenceLabel, array $value): void
    {
        $this->references->put(
            $this->referenceKey($config, $referenceLabel),
            $value,
            $config->referenceTtl,
        );
    }

    private function referenceKey(ConnectionConfig $config, string $referenceLabel): string
    {
        return 'fonepay:ref:'.$config->fingerprint().':'.hash('sha256', $referenceLabel);
    }

    private function banksKey(ConnectionConfig $config): string
    {
        return 'fonepay:banks:'.$config->fingerprint();
    }

    private function repository(ConnectionConfig $config): Repository
    {
        return $this->cache->store($config->referenceCacheStore);
    }
}
