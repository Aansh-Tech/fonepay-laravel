<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Support;

use Aansh\Fonepay\Contracts\ReferenceStore;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;

final class CacheReferenceStore implements ReferenceStore
{
    public function __construct(
        private readonly CacheFactory $cache,
        private readonly ?string $store = null,
    ) {}

    public function get(string $key): ?array
    {
        $value = $this->repository()->get($key);

        return is_array($value) ? $value : null;
    }

    public function put(string $key, array $value, int $ttl): void
    {
        $this->repository()->put($key, $value, $ttl);
    }

    private function repository(): Repository
    {
        return $this->cache->store($this->store);
    }
}
