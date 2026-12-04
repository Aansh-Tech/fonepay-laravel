<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Tests\Unit;

use Aansh\Fonepay\Client\SignatureSigner;
use Aansh\Fonepay\Config\ConnectionConfig;
use Aansh\Fonepay\Exceptions\ConfigurationException;
use Aansh\Fonepay\Tests\TestCase;

class SignatureSignerTest extends TestCase
{
    private function config(array $overrides = []): ConnectionConfig
    {
        return ConnectionConfig::fromArray('test', array_merge([
            'username' => 'u',
            'password' => 'p',
            'terminal_id' => 'T',
            'base_url' => 'https://example.test',
            'base_path' => '/v2',
            'private_key' => file_get_contents(__DIR__.'/../Fixtures/private.pem'),
            'public_key' => file_get_contents(__DIR__.'/../Fixtures/public.pem'),
        ], $overrides));
    }

    public function test_it_signs_and_verifies_the_same_body(): void
    {
        $signer = new SignatureSigner;
        $config = $this->config();
        $body = '{"amount":1000.00}';

        $signature = $signer->sign($config, $body);

        $this->assertNotSame('', $signature);
        $this->assertTrue($signer->verify($config, $body, $signature));
    }

    public function test_it_rejects_a_tampered_body(): void
    {
        $signer = new SignatureSigner;
        $config = $this->config();

        $signature = $signer->sign($config, '{"amount":1000.00}');

        $this->assertFalse($signer->verify($config, '{"amount":1.00}', $signature));
    }

    public function test_it_rejects_a_malformed_signature(): void
    {
        $signer = new SignatureSigner;

        $this->assertFalse($signer->verify($this->config(), 'body', 'not-base64!!'));
    }

    public function test_it_reads_keys_from_a_path(): void
    {
        $signer = new SignatureSigner;
        $config = $this->config([
            'private_key' => null,
            'private_key_path' => __DIR__.'/../Fixtures/private.pem',
            'public_key' => null,
            'public_key_path' => __DIR__.'/../Fixtures/public.pem',
        ]);

        $signature = $signer->sign($config, 'payload');

        $this->assertTrue($signer->verify($config, 'payload', $signature));
    }

    public function test_it_throws_when_the_key_is_missing(): void
    {
        $signer = new SignatureSigner;

        $this->expectException(ConfigurationException::class);

        $signer->sign($this->config(['private_key' => null, 'private_key_path' => null]), 'body');
    }

    public function test_it_throws_when_the_key_path_does_not_exist(): void
    {
        $signer = new SignatureSigner;

        $this->expectException(ConfigurationException::class);

        $signer->sign($this->config([
            'private_key' => null,
            'private_key_path' => __DIR__.'/../Fixtures/missing.pem',
        ]), 'body');
    }

    public function test_it_reports_whether_a_public_key_is_available(): void
    {
        $signer = new SignatureSigner;

        $this->assertTrue($signer->hasPublicKey($this->config()));
        $this->assertFalse($signer->hasPublicKey($this->config(['public_key' => null, 'public_key_path' => null])));
    }
}
