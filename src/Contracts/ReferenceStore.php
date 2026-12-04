<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Contracts;

interface ReferenceStore
{
    /**
     * @return array<string, mixed>|null
     */
    public function get(string $key): ?array;

    /**
     * @param  array<string, mixed>  $value
     */
    public function put(string $key, array $value, int $ttl): void;
}
