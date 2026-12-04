<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Console;

use Aansh\Fonepay\Database\Models\FonepayConnection;
use Aansh\Fonepay\Facades\Fonepay;
use Illuminate\Console\Command;
use Throwable;

final class TestConnectionCommand extends Command
{
    protected $signature = 'fonepay:test {connection?}';

    protected $description = 'Test a Fonepay connection';

    public function handle(): int
    {
        $name = $this->argument('connection');
        $name = is_string($name) && $name !== '' ? $name : Fonepay::defaultConnection();

        try {
            Fonepay::connection($name)->getBanks();
        } catch (Throwable) {
            $this->recordResult($name, false, 'Connection test failed.');
            $this->error("Connection [{$name}] test failed.");

            return self::FAILURE;
        }

        $this->recordResult($name, true, 'Connection test successful.');
        $this->info("Connection [{$name}] test successful.");

        return self::SUCCESS;
    }

    private function recordResult(string $name, bool $success, string $message): void
    {
        if (config('fonepay.driver') !== 'database') {
            return;
        }

        FonepayConnection::query()
            ->where('name', $name)
            ->update([
                'last_tested_at' => now(),
                'last_test_ok' => $success,
                'last_test_message' => $message,
            ]);
    }
}
