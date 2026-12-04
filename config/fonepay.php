<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default connection
    |--------------------------------------------------------------------------
    |
    | The connection resolved by Fonepay::connection() when no name is given.
    | Any number of named connections (one per merchant/terminal) may exist.
    |
    */

    'default' => env('FONEPAY_CONNECTION', 'default'),

    'driver' => env('FONEPAY_DRIVER', 'config'),

    'provider' => null,

    'database' => [
        'cache_ttl' => (int) env('FONEPAY_DATABASE_CACHE_TTL', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Connections
    |--------------------------------------------------------------------------
    |
    | Every credential is read from the environment. The package ships no
    | defaults for secrets and fails with a ConfigurationException when a
    | required value is missing.
    |
    */

    'connections' => [

        'default' => [
            'username' => env('FONEPAY_USERNAME'),
            'password' => env('FONEPAY_PASSWORD'),
            'terminal_id' => env('FONEPAY_TERMINAL_ID'),

            'base_url' => env('FONEPAY_BASE_URL', 'https://dev-external-gateway-new.fonepay.com/merchantThirdparty'),
            'base_path' => env('FONEPAY_BASE_PATH', '/api/merchant/third-party/v2'),

            // Raw PEM takes precedence over the path when both are set.
            'private_key' => env('FONEPAY_PRIVATE_KEY'),
            'private_key_path' => env('FONEPAY_PRIVATE_KEY_PATH'),
            'public_key' => env('FONEPAY_PUBLIC_KEY'),
            'public_key_path' => env('FONEPAY_PUBLIC_KEY_PATH'),

            'timeout' => (float) env('FONEPAY_TIMEOUT', 10),
            'connect_timeout' => (float) env('FONEPAY_CONNECT_TIMEOUT', 3),

            // Total attempts for idempotent calls (login, banks, status).
            'retry_times' => (int) env('FONEPAY_RETRY_TIMES', 2),
            'retry_sleep_ms' => (int) env('FONEPAY_RETRY_SLEEP_MS', 200),

            'token_cache_store' => env('FONEPAY_TOKEN_CACHE_STORE'),
            'token_ttl_margin' => (int) env('FONEPAY_TOKEN_TTL_MARGIN', 60),

            'banks_cache_ttl' => (int) env('FONEPAY_BANKS_CACHE_TTL', 300),

            'reference_cache_store' => env('FONEPAY_REFERENCE_CACHE_STORE'),
            'reference_ttl' => (int) env('FONEPAY_REFERENCE_TTL', 600),

            'payment_mode' => env('FONEPAY_PAYMENT_MODE', 'QR'),
            'qr_type' => env('FONEPAY_QR_TYPE', 'INTENT_QR'),

            'debug' => (bool) env('FONEPAY_DEBUG', false),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Callback endpoint
    |--------------------------------------------------------------------------
    |
    | The callback is opt-in. A callback is never trusted on its own: the
    | controller always re-reads the payment status from Fonepay before it
    | reports the payment as verified.
    |
    */

    'callback' => [
        'enabled' => (bool) env('FONEPAY_CALLBACK_ENABLED', false),
        'verify' => (bool) env('FONEPAY_CALLBACK_VERIFY', true),
        'prefix' => env('FONEPAY_CALLBACK_PREFIX', 'api/fonepay'),
        'path' => env('FONEPAY_CALLBACK_PATH', 'callback'),
        'middleware' => array_values(array_filter(explode(',', (string) env('FONEPAY_CALLBACK_MIDDLEWARE', 'api')))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment states
    |--------------------------------------------------------------------------
    |
    | Gateway status strings mapped onto the package enum. Matching is
    | case-insensitive and trims whitespace.
    |
    */

    'states' => [
        'completed' => ['COMPLETED', 'SUCCESS', 'SUCCESSFUL'],
        'pending' => ['PENDING', 'INITIATED', 'PROCESSING', 'IN_PROGRESS'],
        'failed' => ['FAILED', 'ERROR', 'EXPIRED'],
        'cancelled' => ['CANCELLED', 'CANCELED', 'REVERSED'],
    ],

];
