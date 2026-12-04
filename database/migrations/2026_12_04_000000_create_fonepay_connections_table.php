<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fonepay_connections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name')->unique();
            $table->string('label');
            $table->string('bank_code')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('username');
            $table->text('password');
            $table->string('terminal_id');
            $table->string('base_url');
            $table->string('base_path');
            $table->text('private_key')->nullable();
            $table->text('public_key')->nullable();
            $table->string('private_key_path')->nullable();
            $table->string('public_key_path')->nullable();
            $table->string('payment_mode');
            $table->string('qr_type');
            $table->json('settings')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamp('last_tested_at')->nullable();
            $table->boolean('last_test_ok')->nullable();
            $table->text('last_test_message')->nullable();
            $table->timestamps();
        });

        $driver = DB::connection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX fonepay_connections_single_default ON fonepay_connections (is_default) WHERE is_default = true');
        } elseif ($driver === 'sqlite') {
            DB::statement('CREATE UNIQUE INDEX fonepay_connections_single_default ON fonepay_connections (is_default) WHERE is_default = 1');
        }
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX fonepay_connections_single_default');
        }

        Schema::dropIfExists('fonepay_connections');
    }
};
