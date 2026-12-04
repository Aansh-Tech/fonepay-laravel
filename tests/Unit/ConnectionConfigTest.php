<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Tests\Unit;

use Aansh\Fonepay\Config\ConnectionConfig;
use Aansh\Fonepay\Exceptions\ConfigurationException;
use Aansh\Fonepay\Tests\TestCase;

class ConnectionConfigTest extends TestCase
{
    public function test_it_builds_urls_from_base_url_and_path(): void
    {
        $config = ConnectionConfig::fromArray('default', [
            'base_url' => 'https://api.fonepay.test/merchantThirdparty/',
            'base_path' => '/api/merchant/third-party/v2/',
        ]);

        $this->assertSame(
            'https://api.fonepay.test/merchantThirdparty/api/merchant/third-party/v2/login',
            $config->url('login'),
        );
    }

    public function test_it_requires_credentials(): void
    {
        $config = ConnectionConfig::fromArray('default', ['base_url' => 'https://api.fonepay.test']);

        $this->expectException(ConfigurationException::class);

        $config->requireCredentials();
    }

    public function test_it_requires_a_terminal_id_separately(): void
    {
        $config = ConnectionConfig::fromArray('default', [
            'username' => 'u',
            'password' => 'p',
            'base_url' => 'https://api.fonepay.test',
        ]);

        $this->expectException(ConfigurationException::class);

        $config->requireTerminalId();
    }

    public function test_fingerprints_are_stable_and_connection_scoped(): void
    {
        $first = ConnectionConfig::fromArray('a', [
            'username' => 'u',
            'terminal_id' => 'T',
            'base_url' => 'https://api.fonepay.test',
        ]);

        $second = ConnectionConfig::fromArray('b', [
            'username' => 'u',
            'terminal_id' => 'T',
            'base_url' => 'https://api.fonepay.test',
        ]);

        $this->assertSame($first->fingerprint(), $first->fingerprint());
        $this->assertNotSame($first->fingerprint(), $second->fingerprint());
    }

    public function test_blank_strings_become_null(): void
    {
        $config = ConnectionConfig::fromArray('default', [
            'username' => '  ',
            'terminal_id' => '',
        ]);

        $this->assertNull($config->username);
        $this->assertNull($config->terminalId);
    }
}
