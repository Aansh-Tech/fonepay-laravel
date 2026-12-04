<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Tests\Feature;

use Aansh\Fonepay\Client\FonepayClient;
use Aansh\Fonepay\Exceptions\ConfigurationException;
use Aansh\Fonepay\Facades\Fonepay;
use Aansh\Fonepay\FonepayManager;
use Aansh\Fonepay\Tests\TestCase;
use Illuminate\Support\Facades\Route;

class ServiceProviderTest extends TestCase
{
    public function test_manager_is_a_singleton(): void
    {
        $this->assertSame(
            $this->app->make(FonepayManager::class),
            $this->app->make(FonepayManager::class),
        );
    }

    public function test_facade_resolves_the_manager(): void
    {
        $this->assertSame('default', Fonepay::defaultConnection());
        $this->assertTrue(Fonepay::client() instanceof FonepayClient);
    }

    public function test_shipped_config_contains_no_secret_defaults(): void
    {
        $contents = file_get_contents(__DIR__.'/../../config/fonepay.php');

        $this->assertStringNotContainsString('F0nepay@123', $contents);
        $this->assertStringNotContainsString('labasam', $contents);
        $this->assertStringNotContainsString('4271423331147924', $contents);
        $this->assertStringContainsString("env('FONEPAY_USERNAME')", $contents);
        $this->assertStringContainsString("env('FONEPAY_PASSWORD')", $contents);
    }

    public function test_callback_route_is_registered_when_enabled(): void
    {
        $this->assertTrue(Route::has('fonepay.callback'));
    }

    public function test_unknown_connection_throws(): void
    {
        $this->expectException(ConfigurationException::class);

        $this->manager()->client('missing');
    }
}
