<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Tests\Feature;

use Aansh\Fonepay\Client\SignatureSigner;
use Aansh\Fonepay\Data\CallbackPayload;
use Aansh\Fonepay\Data\GenerateQrRequest;
use Aansh\Fonepay\Data\PaymentStatus;
use Aansh\Fonepay\Enums\PaymentState;
use Aansh\Fonepay\Exceptions\AuthenticationException;
use Aansh\Fonepay\Exceptions\ConfigurationException;
use Aansh\Fonepay\Exceptions\DuplicateReferenceLabelException;
use Aansh\Fonepay\Exceptions\FonepayException;
use Aansh\Fonepay\Exceptions\InvalidReferenceLabelException;
use Aansh\Fonepay\Exceptions\InvalidTerminalException;
use Aansh\Fonepay\Exceptions\PaymentNotVerifiedException;
use Aansh\Fonepay\Exceptions\TransportException;
use Aansh\Fonepay\Exceptions\ValidationException;
use Aansh\Fonepay\FonepayManager;
use Aansh\Fonepay\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class FonepayClientTest extends TestCase
{
    private function qrRequest(string $reference = 'REF-001', string $amount = '1000.00'): GenerateQrRequest
    {
        return GenerateQrRequest::fromArray([
            'amount' => $amount,
            'reference_label' => $reference,
            'bill_id' => 'BILL-001',
        ]);
    }

    public function test_generate_qr_code_returns_a_dto(): void
    {
        Http::fake([
            '*/login' => Http::response($this->loginPayload()),
            '*/generate-intent-qr' => Http::response($this->qrPayload()),
        ]);

        $qr = $this->manager()->generateQrCode($this->qrRequest());

        $this->assertSame('00020101021243650016COM.FONEPAY.WALLET', $qr->qrString);
        $this->assertSame('PRN-001', $qr->prn);
        $this->assertSame('REF-001', $qr->referenceLabel);
        $this->assertSame('WS-001', $qr->webSocketId);
    }

    public function test_generate_qr_code_signs_exactly_the_sent_body(): void
    {
        Http::fake([
            '*/login' => Http::response($this->loginPayload()),
            '*/generate-intent-qr' => Http::response($this->qrPayload()),
        ]);

        $this->manager()->generateQrCode($this->qrRequest());

        $sent = null;

        Http::assertSent(function (Request $request) use (&$sent): bool {
            if (! str_ends_with($request->url(), '/generate-intent-qr')) {
                return false;
            }

            $sent = $request;

            return true;
        });

        $this->assertNotNull($sent);
        $signature = $sent->header('Signature')[0] ?? '';
        $this->assertNotSame('', $signature);

        $decoded = base64_decode($signature, true);
        $this->assertNotFalse($decoded);

        $publicKey = openssl_pkey_get_public(file_get_contents(__DIR__.'/../Fixtures/public.pem'));
        $this->assertSame(1, openssl_verify($sent->body(), $decoded, $publicKey, OPENSSL_ALGO_SHA256));

        $decodedBody = json_decode($sent->body(), true);
        $this->assertStringContainsString('"amount":1000.00', $sent->body());
        $this->assertSame('TERM-001', $decodedBody['terminalId']);
        $this->assertSame('REF-001', $decodedBody['referenceLabel']);
    }

    public function test_token_is_cached_between_calls(): void
    {
        Http::fake([
            '*/login' => Http::response($this->loginPayload()),
            '*/generate-intent-qr' => Http::response($this->qrPayload()),
        ]);

        $manager = $this->manager();
        $manager->generateQrCode($this->qrRequest('REF-1'));
        $manager->generateQrCode($this->qrRequest('REF-2'));

        Http::assertSentCount(3);
    }

    public function test_duplicate_reference_label_maps_to_a_typed_exception(): void
    {
        Http::fake([
            '*/login' => Http::response($this->loginPayload()),
            '*/generate-intent-qr' => Http::response(['message' => 'Duplicate'], 409),
        ]);

        $this->expectException(DuplicateReferenceLabelException::class);

        $this->manager()->generateQrCode($this->qrRequest());
    }

    public function test_validation_error_maps_to_a_typed_exception(): void
    {
        Http::fake([
            '*/login' => Http::response($this->loginPayload()),
            '*/generate-intent-qr' => Http::response(['message' => 'Invalid amount'], 400),
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Invalid amount');

        $this->manager()->generateQrCode($this->qrRequest());
    }

    public function test_authentication_failure_maps_to_a_typed_exception(): void
    {
        Http::fake([
            '*/login' => Http::response(['message' => 'Bad credentials'], 401),
        ]);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Bad credentials');

        $this->manager()->generateQrCode($this->qrRequest());
    }

    public function test_missing_credentials_fail_before_any_request(): void
    {
        config(['fonepay.connections.default.username' => null]);
        $this->app->forgetInstance(FonepayManager::class);

        Http::fake();

        $this->expectException(ConfigurationException::class);

        $this->manager()->generateQrCode($this->qrRequest());
    }

    public function test_get_banks_returns_dtos_and_caches_the_result(): void
    {
        Http::fake([
            '*/login' => Http::response($this->loginPayload()),
            '*/banks/list' => Http::response([
                'bankDetails' => [
                    ['bankName' => 'Nepal Bank', 'bankCode' => 'NBL', 'bankIcon' => 'nbl.png', 'packageName' => 'nbl.app', 'intentScheme' => 'nbl'],
                    ['bankName' => 'Himalayan Bank', 'bankCode' => 'HBL', 'bankIcon' => 'hbl.png', 'packageName' => 'hbl.app', 'intentScheme' => 'hbl'],
                ],
            ]),
        ]);

        $manager = $this->manager();
        $banks = $manager->getBanks();
        $again = $manager->getBanks();

        $this->assertCount(2, $banks);
        $this->assertSame('Nepal Bank', $banks[0]->name);
        $this->assertSame('HBL', $banks[1]->code);
        $this->assertSame(
            array_map(fn ($bank) => $bank->toArray(), $banks),
            array_map(fn ($bank) => $bank->toArray(), $again),
        );

        // login + one banks request only
        Http::assertSentCount(2);
    }

    public function test_get_payment_status_parses_money_and_state(): void
    {
        Http::fake([
            '*/login' => Http::response($this->loginPayload()),
            '*/thirdPartyDynamicQrGetStatus' => Http::response($this->statusPayload('COMPLETED', '1000.00')),
        ]);

        $status = $this->manager()->getPaymentStatus('REF-001');

        $this->assertSame(PaymentState::Completed, $status->state);
        $this->assertTrue($status->isSuccessful());
        $this->assertSame('1000.00', $status->transactionAmount?->toDecimal());
        $this->assertSame(987654, $status->traceId);
    }

    public function test_status_409_maps_to_invalid_terminal(): void
    {
        Http::fake([
            '*/login' => Http::response($this->loginPayload()),
            '*/thirdPartyDynamicQrGetStatus' => Http::response(['message' => 'Bad terminal'], 409),
        ]);

        $this->expectException(InvalidTerminalException::class);

        $this->manager()->getPaymentStatus('REF-001');
    }

    public function test_status_500_maps_to_invalid_reference(): void
    {
        Http::fake([
            '*/login' => Http::response($this->loginPayload()),
            '*/thirdPartyDynamicQrGetStatus' => Http::response([], 500),
        ]);

        try {
            $this->manager()->getPaymentStatus('REF-001');
            $this->fail('Expected an InvalidReferenceLabelException.');
        } catch (InvalidReferenceLabelException) {
            // 500 is a business error and must not be retried.
            Http::assertSentCount(2); // login + one status attempt
        }
    }

    public function test_transient_status_503_is_retried(): void
    {
        Http::fake([
            '*/login' => Http::response($this->loginPayload()),
            '*/thirdPartyDynamicQrGetStatus' => Http::sequence()
                ->push([], 503)
                ->push($this->statusPayload('COMPLETED', '1000.00')),
        ]);

        $status = $this->manager()->getPaymentStatus('REF-001');

        $this->assertSame(PaymentState::Completed, $status->state);
        Http::assertSentCount(3);
    }

    public function test_qr_generation_is_not_retried_on_503(): void
    {
        Http::fake([
            '*/login' => Http::response($this->loginPayload()),
            '*/generate-intent-qr' => Http::response(['message' => 'Unavailable'], 503),
        ]);

        try {
            $this->manager()->generateQrCode($this->qrRequest());
            $this->fail('Expected a FonepayException.');
        } catch (FonepayException) {
            Http::assertSentCount(2); // login + one QR attempt
        }
    }

    public function test_verify_payment_succeeds_when_state_and_amount_match(): void
    {
        Http::fake([
            '*/login' => Http::response($this->loginPayload()),
            '*/thirdPartyDynamicQrGetStatus' => Http::response($this->statusPayload('COMPLETED', '1000.00')),
        ]);

        $receipt = $this->manager()->verifyPayment('REF-001', '1000.00');

        $this->assertTrue($receipt->isSuccessful());
        $this->assertTrue($receipt->amountMatches);
    }

    public function test_verify_payment_rejects_an_amount_mismatch(): void
    {
        Http::fake([
            '*/login' => Http::response($this->loginPayload()),
            '*/thirdPartyDynamicQrGetStatus' => Http::response($this->statusPayload('COMPLETED', '999.00')),
        ]);

        $this->expectException(PaymentNotVerifiedException::class);

        $this->manager()->verifyPayment('REF-001', '1000.00');
    }

    public function test_verify_payment_rejects_a_non_completed_state(): void
    {
        Http::fake([
            '*/login' => Http::response($this->loginPayload()),
            '*/thirdPartyDynamicQrGetStatus' => Http::response($this->statusPayload('FAILED', '1000.00')),
        ]);

        $this->expectException(PaymentNotVerifiedException::class);

        $this->manager()->verifyPayment('REF-001', '1000.00');
    }

    public function test_connection_failure_maps_to_transport_exception(): void
    {
        Http::fake([
            '*/login' => fn () => throw new ConnectionException('timed out'),
        ]);

        $this->expectException(TransportException::class);

        $this->manager()->generateQrCode($this->qrRequest());
    }

    public function test_batch_status_shares_one_token_and_returns_per_reference_results(): void
    {
        Http::fake([
            '*/login' => Http::response($this->loginPayload()),
            '*/thirdPartyDynamicQrGetStatus' => Http::sequence()
                ->push($this->statusPayload('COMPLETED', '100.00'))
                ->push($this->statusPayload('PENDING', '100.00')),
        ]);

        $results = $this->manager()->getPaymentStatuses(['REF-1', 'REF-2'], 2);

        $this->assertCount(2, $results);
        $this->assertInstanceOf(PaymentStatus::class, $results['REF-1']);
        $this->assertSame(PaymentState::Completed, $results['REF-1']->state);
        $this->assertSame(PaymentState::Pending, $results['REF-2']->state);
    }

    public function test_multiple_connections_resolve_independently(): void
    {
        config([
            'fonepay.connections.second' => array_merge(
                config('fonepay.connections.default'),
                ['username' => 'second_user', 'terminal_id' => 'TERM-002'],
            ),
        ]);

        $manager = $this->manager();

        $this->assertSame('default', $manager->client()->config()->name);
        $this->assertSame('second', $manager->client('second')->config()->name);
        $this->assertSame('TERM-002', $manager->client('second')->config()->terminalId);
        $this->assertSame(['default', 'second'], $manager->connections());
    }

    public function test_generate_or_resume_reuses_a_stored_qr(): void
    {
        Http::fake([
            '*/login' => Http::response($this->loginPayload()),
            '*/generate-intent-qr' => Http::response($this->qrPayload('REF-001')),
        ]);

        $manager = $this->manager();
        $first = $manager->generateOrResume($this->qrRequest());
        $second = $manager->generateOrResume($this->qrRequest());

        $this->assertSame($first->prn, $second->prn);
        Http::assertSentCount(2); // login once + one QR request
    }

    public function test_verify_callback_signature_checks_the_raw_body(): void
    {
        $signer = new SignatureSigner;
        $config = $this->manager()->client()->config();
        $body = '{"referenceLabel":"REF-001","amount":"1000.00"}';
        $signature = $signer->sign($config, $body);

        $payload = CallbackPayload::fromArray([
            'referenceLabel' => 'REF-001',
            'amount' => '1000.00',
            'signature' => $signature,
        ]);

        $client = $this->manager()->client();

        $this->assertTrue($client->verifyCallbackSignature($payload, $body));
        $this->assertFalse($client->verifyCallbackSignature($payload, $body.' '));
        $this->assertFalse($client->verifyCallbackSignature($payload, '{"amount":"1.00"}'));
    }

    public function test_verify_callback_signature_falls_back_to_the_canonical_payload(): void
    {
        $signer = new SignatureSigner;
        $config = $this->manager()->client()->config();

        $payload = CallbackPayload::fromArray([
            'referenceLabel' => 'REF-001',
            'amount' => '1000.00',
        ]);

        $signature = $signer->sign($config, $payload->canonicalBody());

        $payload = CallbackPayload::fromArray(array_merge($payload->raw, ['signature' => $signature]));

        $this->assertTrue($this->manager()->client()->verifyCallbackSignature($payload));
    }

    public function test_verify_callback_signature_requires_a_public_key(): void
    {
        config(['fonepay.connections.default.public_key' => null, 'fonepay.connections.default.public_key_path' => null]);
        $this->app->forgetInstance(FonepayManager::class);

        $payload = CallbackPayload::fromArray([
            'referenceLabel' => 'REF-001',
            'signature' => base64_encode('anything'),
        ]);

        $this->assertFalse($this->manager()->client()->verifyCallbackSignature($payload));
    }
}
