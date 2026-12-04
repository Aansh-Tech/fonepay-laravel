<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Client;

use Aansh\Fonepay\Exceptions\MalformedResponseException;
use Illuminate\Http\Client\Response;

final class ResponseDecoder
{
    /**
     * @return array<string, mixed>
     */
    public function payload(Response $response): array
    {
        try {
            $json = $response->json();
        } catch (\Throwable $exception) {
            throw new MalformedResponseException(
                'Fonepay returned a body that is not valid JSON.',
                $response->status(),
                $exception,
            );
        }

        if (! is_array($json)) {
            throw new MalformedResponseException(
                'Fonepay returned an unexpected response shape.',
                $response->status(),
            );
        }

        /** @var array<string, mixed> $json */
        return $json;
    }

    public function message(Response $response, string $fallback = 'Fonepay request failed.'): string
    {
        try {
            $json = $response->json();
        } catch (\Throwable) {
            $json = null;
        }

        if (is_array($json)) {
            foreach (['message', 'error', 'paymentMessage', 'errorMessage'] as $key) {
                if (! array_key_exists($key, $json)) {
                    continue;
                }

                $value = $json[$key];

                if (is_string($value) && trim($value) !== '') {
                    return trim($value);
                }

                if (is_array($value)) {
                    return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                }
            }

            if (isset($json['status']) && is_string($json['status']) && trim($json['status']) !== '') {
                return trim($json['status']);
            }
        }

        $reason = trim((string) $response->reason());

        return $reason !== '' ? $reason : $fallback;
    }
}
