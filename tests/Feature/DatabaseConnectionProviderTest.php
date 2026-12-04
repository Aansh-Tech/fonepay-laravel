<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Tests\Feature;

use Aansh\Fonepay\Database\DatabaseConnectionProvider;
use Aansh\Fonepay\Database\Models\FonepayConnection;
use Aansh\Fonepay\Exceptions\ConfigurationException;
use Aansh\Fonepay\Facades\Fonepay;
use Aansh\Fonepay\Tests\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class DatabaseConnectionProviderTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('fonepay.driver', 'database');
        $app['config']->set('fonepay.database.cache_ttl', 60);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $migration = require __DIR__.'/../../database/migrations/2026_12_04_000000_create_fonepay_connections_table.php';
        $migration->up();
    }

    public function test_database_connection_maps_fields_and_resolves_through_facade(): void
    {
        $this->createConnection('bank-a', [
            'settings' => [
                'timeout' => 12,
                'connect_timeout' => 4,
                'retry_times' => 3,
                'retry_sleep_ms' => 50,
                'token_cache_store' => 'array',
                'token_ttl_margin' => 30,
                'banks_cache_ttl' => 90,
                'reference_cache_store' => 'array',
                'reference_ttl' => 120,
                'debug' => true,
            ],
        ]);

        $config = Fonepay::connection('bank-a')->config();

        $this->assertSame('bank-a', $config->name);
        $this->assertSame('merchant-user', $config->username);
        $this->assertSame('merchant-password', $config->password);
        $this->assertSame('TERM-101', $config->terminalId);
        $this->assertSame('https://dev-external-gateway-new.fonepay.com/merchantThirdparty', $config->baseUrl);
        $this->assertSame('api/merchant/third-party/v2', $config->basePath);
        $this->assertSame(file_get_contents(__DIR__.'/../Fixtures/private.pem'), $config->privateKey);
        $this->assertSame(file_get_contents(__DIR__.'/../Fixtures/public.pem'), $config->publicKey);
        $this->assertSame('/secure/private.pem', $config->privateKeyPath);
        $this->assertSame('/secure/public.pem', $config->publicKeyPath);
        $this->assertSame(12.0, $config->timeout);
        $this->assertSame(4.0, $config->connectTimeout);
        $this->assertSame(3, $config->retryTimes);
        $this->assertSame(50, $config->retrySleepMs);
        $this->assertSame('array', $config->tokenCacheStore);
        $this->assertSame(30, $config->tokenTtlMargin);
        $this->assertSame(90, $config->banksCacheTtl);
        $this->assertSame('array', $config->referenceCacheStore);
        $this->assertSame(120, $config->referenceTtl);
        $this->assertSame('QR', $config->paymentMode);
        $this->assertSame('INTENT_QR', $config->qrType);
        $this->assertTrue($config->debug);
    }

    public function test_unknown_connection_is_null_from_provider_and_throws_from_manager(): void
    {
        $provider = new DatabaseConnectionProvider($this->app->make('cache'));

        $this->assertNull($provider->find('missing'));
        $this->expectException(ConfigurationException::class);

        Fonepay::connection('missing');
    }

    public function test_database_default_resolution_demotes_the_previous_default(): void
    {
        $first = $this->createConnection('bank-a');
        $second = $this->createConnection('bank-b', ['is_default' => true]);

        $this->assertFalse($first->fresh()->is_default);
        $this->assertTrue($second->fresh()->is_default);
        $this->assertSame('bank-b', Fonepay::defaultConnection());
    }

    public function test_inactive_default_cannot_be_deleted_or_disabled(): void
    {
        $connection = $this->createConnection('bank-a');

        try {
            $connection->delete();
            $this->fail('Expected the only active default to remain configured.');
        } catch (ConfigurationException) {
            $this->assertTrue($connection->fresh()->is_default);
        }

        try {
            $connection->is_active = false;
            $connection->save();
            $this->fail('Expected the active default to remain active.');
        } catch (ConfigurationException) {
            $this->assertTrue($connection->fresh()->is_active);
        }

        DB::table('fonepay_connections')->where('name', 'bank-a')->update(['is_active' => false]);
        $connection = FonepayConnection::query()->where('name', 'bank-a')->firstOrFail();

        $this->expectException(ConfigurationException::class);
        $connection->delete();
    }

    public function test_deactivating_a_connection_invalidates_its_cached_client(): void
    {
        $this->createConnection('bank-a');
        $connection = $this->createConnection('bank-b');
        $this->assertSame('bank-b', Fonepay::connection('bank-b')->config()->name);

        $connection->is_active = false;
        $connection->save();

        $this->expectException(ConfigurationException::class);
        Fonepay::connection('bank-b');
    }

    public function test_secrets_are_encrypted_and_hidden_from_metadata_and_model_arrays(): void
    {
        $connection = $this->createConnection('bank-a');
        $rawPassword = DB::table('fonepay_connections')->where('name', 'bank-a')->value('password');
        $rawPrivateKey = DB::table('fonepay_connections')->where('name', 'bank-a')->value('private_key');
        $rawPublicKey = DB::table('fonepay_connections')->where('name', 'bank-a')->value('public_key');
        $all = app(DatabaseConnectionProvider::class)->all();
        $array = $connection->toArray();
        $serialized = json_encode([$all, $array], JSON_THROW_ON_ERROR);

        $this->assertNotSame('merchant-password', $rawPassword);
        $this->assertNotSame(file_get_contents(__DIR__.'/../Fixtures/private.pem'), $rawPrivateKey);
        $this->assertNotSame(file_get_contents(__DIR__.'/../Fixtures/public.pem'), $rawPublicKey);
        $this->assertStringNotContainsString('merchant-user', $serialized);
        $this->assertStringNotContainsString('merchant-password', $serialized);
        $this->assertStringNotContainsString('BEGIN PRIVATE KEY', $serialized);
        $this->assertStringNotContainsString('BEGIN PUBLIC KEY', $serialized);
        $this->assertTrue($array['has_private_key']);
        $this->assertTrue($array['has_public_key']);
        $this->assertSame(['bank-a'], Fonepay::connections());
    }

    public function test_base_url_host_is_allowlisted_on_model_save_and_resolve(): void
    {
        try {
            $this->createConnection('evil', ['base_url' => 'https://evil.test']);
            $this->fail('Expected an invalid base URL to be rejected.');
        } catch (ConfigurationException $exception) {
            $this->assertStringNotContainsString('merchant-password', $exception->getMessage());
        }

        $this->createConnection('valid');
        $this->assertSame('valid', Fonepay::connection('valid')->config()->name);

        DB::table('fonepay_connections')->where('name', 'valid')->update(['base_url' => 'https://evil.test']);
        Fonepay::forget('valid');

        $this->expectException(ConfigurationException::class);
        Fonepay::connection('valid');
    }

    public function test_credential_change_forgets_token_and_cached_config(): void
    {
        $connection = $this->createConnection('bank-a');
        Http::fake([
            '*/login' => Http::sequence()
                ->push($this->loginPayload())
                ->push(array_merge($this->loginPayload(), ['accessToken' => 'access-token-2'])),
            '*/banks/list' => Http::sequence()
                ->push(['bankDetails' => []])
                ->push(['bankDetails' => []]),
        ]);

        Fonepay::connection('bank-a')->getBanks();
        $connection->password = 'rotated-password';
        $connection->username = 'rotated-user';
        $connection->save();

        $client = Fonepay::connection('bank-a');
        $this->assertSame('rotated-user', $client->config()->username);
        $client->getBanks();

        Http::assertSentCount(4);
    }

    public function test_test_command_persists_success_and_failure_without_secrets(): void
    {
        $this->createConnection('bank-a');
        Http::fake([
            '*/login' => Http::sequence()
                ->push($this->loginPayload())
                ->push(['message' => 'merchant-password must not be printed'], 401),
            '*/banks/list' => Http::response(['bankDetails' => []]),
        ]);

        $this->assertSame(0, Artisan::call('fonepay:test', ['connection' => 'bank-a']));
        $successOutput = Artisan::output();
        $this->assertStringContainsString('test successful', $successOutput);
        $this->assertStringNotContainsString('merchant-password', $successOutput);
        $this->assertTrue((bool) FonepayConnection::query()->where('name', 'bank-a')->value('last_test_ok'));

        Fonepay::forget('bank-a');
        $this->assertSame(1, Artisan::call('fonepay:test', ['connection' => 'bank-a']));
        $failureOutput = Artisan::output();
        $this->assertStringContainsString('test failed', $failureOutput);
        $this->assertStringNotContainsString('merchant-password', $failureOutput);
        $this->assertFalse((bool) FonepayConnection::query()->where('name', 'bank-a')->value('last_test_ok'));
        $this->assertSame('Connection test failed.', FonepayConnection::query()->where('name', 'bank-a')->value('last_test_message'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createConnection(string $name, array $overrides = []): FonepayConnection
    {
        return FonepayConnection::create(array_merge([
            'name' => $name,
            'label' => strtoupper($name),
            'bank_code' => 'BANK-1',
            'bank_name' => 'Sample Bank',
            'username' => 'merchant-user',
            'password' => 'merchant-password',
            'terminal_id' => 'TERM-101',
            'base_url' => 'https://dev-external-gateway-new.fonepay.com/merchantThirdparty',
            'base_path' => '/api/merchant/third-party/v2',
            'private_key' => file_get_contents(__DIR__.'/../Fixtures/private.pem'),
            'public_key' => file_get_contents(__DIR__.'/../Fixtures/public.pem'),
            'private_key_path' => '/secure/private.pem',
            'public_key_path' => '/secure/public.pem',
            'payment_mode' => 'QR',
            'qr_type' => 'INTENT_QR',
            'settings' => [],
            'is_active' => true,
            'is_default' => false,
        ], $overrides));
    }
}
