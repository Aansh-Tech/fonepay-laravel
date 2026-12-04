<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Tests\Feature;

use Aansh\Fonepay\Client\SignatureSigner;
use Aansh\Fonepay\Data\CallbackPayload;
use Aansh\Fonepay\Tests\TestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

class CallbackControllerTest extends TestCase
{
    /**
     * Sign the canonical payload (all fields except the signature), then send
     * it alongside the signature so verification runs end to end.
     *
     * @param  array<string, mixed>  $data
     */
    private function postSignedCallback(array $data, bool $validSignature = true): TestResponse
    {
        $payload = CallbackPayload::fromArray($data);
        $signature = (new SignatureSigner)->sign($this->manager()->client()->config(), $payload->canonicalBody());

        if (! $validSignature) {
            $signature = base64_encode('nope');
        }

        return $this->postJson('/api/fonepay/callback', array_merge($data, ['signature' => $signature]));
    }

    public function test_valid_callback_is_reverified_and_accepted(): void
    {
        Http::fake([
            '*/login' => Http::response($this->loginPayload()),
            '*/thirdPartyDynamicQrGetStatus' => Http::response($this->statusPayload('COMPLETED', '1000.00')),
        ]);

        $response = $this->postSignedCallback([
            'referenceLabel' => 'REF-001',
            'amount' => '1000.00',
            'paymentStatus' => 'COMPLETED',
        ]);

        $response->assertOk()->assertJson([
            'status' => 'completed',
            'referenceLabel' => 'REF-001',
        ]);
    }

    public function test_callback_with_a_tampered_amount_is_rejected(): void
    {
        Http::fake();

        $data = [
            'referenceLabel' => 'REF-001',
            'amount' => '1000.00',
            'paymentStatus' => 'COMPLETED',
        ];

        $payload = CallbackPayload::fromArray($data);
        $signature = (new SignatureSigner)->sign($this->manager()->client()->config(), $payload->canonicalBody());

        $response = $this->postJson('/api/fonepay/callback', array_merge($data, [
            'amount' => '1.00',
            'signature' => $signature,
        ]));

        $response->assertStatus(401);
        Http::assertNothingSent();
    }

    public function test_callback_with_a_bad_signature_is_rejected(): void
    {
        Http::fake();

        $response = $this->postSignedCallback([
            'referenceLabel' => 'REF-001',
            'amount' => '1000.00',
            'paymentStatus' => 'COMPLETED',
        ], validSignature: false);

        $response->assertStatus(401);
        Http::assertNothingSent();
    }

    public function test_callback_claiming_success_is_rejected_when_status_says_failed(): void
    {
        Http::fake([
            '*/login' => Http::response($this->loginPayload()),
            '*/thirdPartyDynamicQrGetStatus' => Http::response($this->statusPayload('FAILED', '1000.00')),
        ]);

        $response = $this->postSignedCallback([
            'referenceLabel' => 'REF-001',
            'amount' => '1000.00',
            'paymentStatus' => 'COMPLETED',
        ]);

        $response->assertStatus(422);
    }

    public function test_callback_without_a_reference_is_invalid(): void
    {
        Http::fake();

        $response = $this->postSignedCallback(['amount' => '1000.00']);

        $response->assertStatus(422);
    }
}
