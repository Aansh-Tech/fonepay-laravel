<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Config;

use Aansh\Fonepay\Exceptions\ConfigurationException;

final class FonepayBaseUrl
{
    public static function validate(string $url): void
    {
        $host = parse_url($url, PHP_URL_HOST);
        $host = is_string($host) ? strtolower($host) : '';

        if ($host !== 'fonepay.com' && ! str_ends_with($host, '.fonepay.com')) {
            throw new ConfigurationException('Fonepay base_url host must be fonepay.com or a subdomain of fonepay.com.');
        }
    }
}
