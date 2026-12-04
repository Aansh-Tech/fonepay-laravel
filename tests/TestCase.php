<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Tests;

use Aansh\Fonepay\Contracts\ReferenceStore;
use Aansh\Fonepay\Facades\Fonepay;
use Aansh\Fonepay\FonepayManager;
use Aansh\Fonepay\FonepayServiceProvider;
use Illuminate\Http\Client\Factory;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [FonepayServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return [
            'Fonepay' => Fonepay::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');

        $app['config']->set('fonepay', array_replace_recursive(
            require __DIR__.'/../config/fonepay.php',
            [
                'default' => 'default',
                'connections' => [
                    'default' => [
                        'username' => 'test_user',
                        'password' => 'test_pass',
                        'terminal_id' => 'TERM-001',
                        'base_url' => 'https://dev-external-gateway-new.fonepay.com/merchantThirdparty',
                        'base_path' => '/api/merchant/third-party/v2',
                        'private_key' => file_get_contents(__DIR__.'/Fixtures/private.pem'),
                        'public_key' => file_get_contents(__DIR__.'/Fixtures/public.pem'),
                        'private_key_path' => null,
                        'public_key_path' => null,
                        'timeout' => 5,
                        'connect_timeout' => 2,
                        'retry_times' => 2,
                        'retry_sleep_ms' => 0,
                        'token_cache_store' => null,
                        'token_ttl_margin' => 60,
                        'banks_cache_ttl' => 300,
                        'reference_cache_store' => null,
                        'reference_ttl' => 600,
                        'payment_mode' => 'QR',
                        'qr_type' => 'INTENT_QR',
                        'debug' => false,
                    ],
                ],
                'callback' => [
                    'enabled' => true,
                    'verify' => true,
                    'prefix' => 'api/fonepay',
                    'path' => 'callback',
                    'middleware' => ['api'],
                ],
            ],
        ));
    }

    protected function manager(): FonepayManager
    {
        return $this->app->make(FonepayManager::class);
    }

    protected function fakeHttp(): Factory
    {
        return $this->app->make(Factory::class);
    }

    protected function bindReferenceStore(ReferenceStore $store): void
    {
        $this->app->instance(ReferenceStore::class, $store);
        $this->app->forgetInstance(FonepayManager::class);
    }

    /**
     * @return array<string, mixed>
     */
    protected function loginPayload(): array
    {
        return [
            'username' => 'test_user',
            'accessToken' => 'access-token-1',
            'refreshToken' => 'refresh-token-1',
            'tokenType' => 'Bearer',
            'expiresIn' => 3600,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function qrPayload(string $referenceLabel = 'REF-001'): array
    {
        return [
            'qrString' => '00020101021243650016COM.FONEPAY.WALLET',
            'qrDisplayName' => 'School Fees',
            'status' => 'SUCCESS',
            'terminalId' => 123456,
            'prn' => 'PRN-001',
            'qrMessage' => 'QR generated',
            'terminalName' => 'Terminal A',
            'websocketId' => 'WS-001',
            'location' => 'Kathmandu',
            'fonepayPanNumber' => 'PAN-001',
            'referenceLabel' => $referenceLabel,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function statusPayload(string $status = 'COMPLETED', string $amount = '1000.00'): array
    {
        return [
            'referenceLabel' => 'REF-001',
            'prn' => 'PRN-001',
            'merchantCode' => 'MERCHANT-1',
            'paymentStatus' => $status,
            'requestedAmount' => $amount,
            'totalTransactionAmount' => $amount,
            'paymentMessage' => 'Ok',
            'fonepayTraceId' => 987654,
        ];
    }
}
