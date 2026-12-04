<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Database;

use Aansh\Fonepay\Contracts\ConnectionProvider;
use Aansh\Fonepay\Database\Models\FonepayConnection;
use Aansh\Fonepay\Exceptions\ConfigurationException;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class DatabaseConnectionProvider implements ConnectionProvider
{
    /** @var array<string, true> */
    private array $resolvedNames = [];

    public function __construct(private readonly CacheFactory $cache) {}

    public function find(string $name): ?array
    {
        $this->assertDatabaseAvailable();
        $this->resolvedNames[$name] = true;

        $store = $this->cache->store();
        $index = $store->get($this->cacheKeyIndex(), []);
        $index = is_array($index) ? $index : [];
        $index[] = $name;
        $store->put(
            $this->cacheKeyIndex(),
            array_values(array_unique($index)),
            max(0, (int) config('fonepay.database.cache_ttl', 60)),
        );

        $config = $store->remember(
            $this->cacheKey($name),
            max(0, (int) config('fonepay.database.cache_ttl', 60)),
            static function () use ($name): ?array {
                $connection = FonepayConnection::query()
                    ->where('name', $name)
                    ->first();

                if (! $connection instanceof FonepayConnection) {
                    return null;
                }

                if (! $connection->is_active) {
                    throw new ConfigurationException("Fonepay connection [{$name}] is inactive.");
                }

                return $connection->connectionConfig();
            },
        );

        return is_array($config) ? $config : null;
    }

    public function all(): array
    {
        $this->assertDatabaseAvailable();

        $rows = DB::table('fonepay_connections')
            ->orderBy('name')
            ->get(['name', 'label', 'is_active', 'is_default', 'bank_code', 'terminal_id']);
        $metadata = [];

        foreach ($rows as $row) {
            $metadata[] = [
                'name' => (string) $row->name,
                'label' => (string) $row->label,
                'active' => (bool) $row->is_active,
                'is_default' => (bool) $row->is_default,
                'bank_code' => $row->bank_code === null ? null : (string) $row->bank_code,
                'terminal_id' => $row->terminal_id === null ? null : (string) $row->terminal_id,
            ];
        }

        return $metadata;
    }

    public function defaultName(): string
    {
        $this->assertDatabaseAvailable();

        $name = FonepayConnection::query()
            ->where('is_default', true)
            ->where('is_active', true)
            ->value('name');

        if (is_string($name) && $name !== '') {
            return $name;
        }

        $fallback = config('fonepay.default', 'default');

        return is_string($fallback) && $fallback !== '' ? $fallback : 'default';
    }

    public function flush(?string $name = null): void
    {
        $store = $this->cache->store();

        if ($name !== null) {
            $store->forget($this->cacheKey($name));
            unset($this->resolvedNames[$name]);

            return;
        }

        $names = array_keys($this->resolvedNames);
        $names = array_unique(array_merge(
            $names,
            $store->get($this->cacheKeyIndex(), []),
        ));

        foreach ($names as $resolvedName) {
            if (is_string($resolvedName)) {
                $store->forget($this->cacheKey($resolvedName));
            }
        }

        $store->forget($this->cacheKeyIndex());
        $this->resolvedNames = [];
    }

    private function assertDatabaseAvailable(): void
    {
        if (! class_exists(Model::class)) {
            throw new ConfigurationException('The database connection driver requires illuminate/database from the host application.');
        }
    }

    private function cacheKey(string $name): string
    {
        return 'fonepay:connection:'.$name;
    }

    private function cacheKeyIndex(): string
    {
        return 'fonepay:connections:index';
    }
}
