<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Http;

use Aansh\Fonepay\Data\CallbackPayload;
use Aansh\Fonepay\Exceptions\FonepayException;
use Aansh\Fonepay\Facades\Fonepay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Opt-in callback endpoint. It never trusts the body: the signature is checked
 * when a public key is configured, and the payment is always re-verified via
 * the status API before a success response is returned.
 */
final class FonepayCallbackController
{
    public function __invoke(Request $request): JsonResponse
    {
        $payload = CallbackPayload::fromArray($request->all());
        $client = Fonepay::client();

        if (config('fonepay.callback.verify', true) && ! $client->verifyCallbackSignature($payload)) {
            Log::warning('Fonepay callback signature rejected.', [
                'reference' => $payload->referenceLabel,
            ]);

            return new JsonResponse(['status' => 'rejected'], 401);
        }

        if ($payload->referenceLabel === null || $payload->amount === null) {
            return new JsonResponse(['status' => 'invalid'], 422);
        }

        try {
            $receipt = $client->verifyPayment($payload->referenceLabel, $payload->amount, $payload);
        } catch (FonepayException $exception) {
            Log::warning('Fonepay callback verification failed.', [
                'reference' => $payload->referenceLabel,
                'message' => $exception->getMessage(),
            ]);

            return new JsonResponse([
                'status' => 'failed',
                'message' => $exception->getMessage(),
            ], 422);
        }

        return new JsonResponse([
            'status' => $receipt->state->value,
            'referenceLabel' => $receipt->referenceLabel,
        ]);
    }
}
