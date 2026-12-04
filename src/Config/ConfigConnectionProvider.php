<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Config;

use Aansh\Fonepay\Contracts\ConnectionProvider;

final class ConfigConnectionProvider implements ConnectionProvider
{
    public function find(string $name): ?array
    {
        $connections = config('fonepay.connections', []);
        $connection = is_array($connections) ? ($connections[$name] ?? null) : null;

        return is_array($connection) ? $connection : null;
    }

    public function all(): array
    {
        $connections = config('fonepay.connections', []);

        if (! is_array($connections)) {
            return [];
        }

        $default = $this->defaultName();
        $metadata = [];

        foreach ($connections as $name => $connection) {
            if (! is_string($name) || ! is_array($connection)) {
                continue;
            }

            $metadata[] = [
                'name' => $name,
                'label' => (string) ($connection['label'] ?? $name),
                'active' => (bool) ($connection['active'] ?? true),
                'is_default' => (bool) ($connection['is_default'] ?? ($name === $default)),
                'bank_code' => isset($connection['bank_code']) ? (string) $connection['bank_code'] : null,
                'terminal_id' => isset($connection['terminal_id']) ? (string) $connection['terminal_id'] : null,
            ];
        }

        return $metadata;
    }

    public function defaultName(): string
    {
        $name = config('fonepay.default', 'default');

        return is_string($name) && $name !== '' ? $name : 'default';
    }

    public function flush(?string $name = null): void {}
}
