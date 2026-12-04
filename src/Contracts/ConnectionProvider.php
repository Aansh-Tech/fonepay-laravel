<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Contracts;

interface ConnectionProvider
{
    /**
     * @return array<string, mixed>|null
     */
    public function find(string $name): ?array;

    /**
     * @return list<array{name: string, label: string, active: bool, is_default: bool, bank_code: ?string, terminal_id: ?string}>
     */
    public function all(): array;

    public function defaultName(): string;

    public function flush(?string $name = null): void;
}
