<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Support;

use Aansh\Fonepay\Exceptions\MalformedResponseException;

/**
 * Deterministic JSON encoder used for signed request bodies. It serialises
 * Money as an unquoted decimal and guarantees the signed bytes and the sent
 * bytes are produced by the same code path.
 */
final class JsonBody
{
    public static function encode(mixed $value): string
    {
        return self::encodeValue($value);
    }

    private static function encodeValue(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }

        if ($value instanceof Money) {
            return $value->toDecimal();
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            if (! is_finite($value)) {
                throw new MalformedResponseException('Cannot encode a non-finite number.');
            }

            return rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
        }

        if (is_string($value)) {
            return self::encodeString($value);
        }

        if ($value instanceof \Stringable) {
            return self::encodeString((string) $value);
        }

        if ($value instanceof \JsonSerializable) {
            return self::encodeValue($value->jsonSerialize());
        }

        if (is_array($value)) {
            return self::encodeArray($value);
        }

        throw new MalformedResponseException('Cannot encode a value of type ['.get_debug_type($value).'].');
    }

    /**
     * @param  array<array-key, mixed>  $value
     */
    private static function encodeArray(array $value): string
    {
        if ($value === []) {
            return '[]';
        }

        if (array_is_list($value)) {
            $items = array_map(self::encodeValue(...), $value);

            return '['.implode(',', $items).']';
        }

        $pairs = [];

        foreach ($value as $key => $item) {
            $pairs[] = self::encodeString((string) $key).':'.self::encodeValue($item);
        }

        return '{'.implode(',', $pairs).'}';
    }

    private static function encodeString(string $value): string
    {
        try {
            return (string) json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (\JsonException $exception) {
            throw new MalformedResponseException('Unable to encode the Fonepay request body.', 0, $exception);
        }
    }
}
