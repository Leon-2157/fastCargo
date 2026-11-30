<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => env('APP_NAME', 'Laravel'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    'timezone' => 'UTC',

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache", "array"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

    'domains' => [
        'landing' => parse_url((string) env('APP_URL', 'http://fastcargo.local:8080'), PHP_URL_HOST) ?: 'fastcargo.local',
        'customer' => parse_url((string) env('CUSTOMER_URL', 'http://customer.fastcargo.local:8080'), PHP_URL_HOST) ?: 'customer.fastcargo.local',
        'operator' => parse_url((string) env('OPERATOR_URL', 'http://operator.fastcargo.local:8080'), PHP_URL_HOST) ?: 'operator.fastcargo.local',
        'admin' => parse_url((string) env('ADMIN_URL', 'http://admin.fastcargo.local:8080'), PHP_URL_HOST) ?: 'admin.fastcargo.local',
    ],

    'internal_secret' => env('APP_INTERNAL_SECRET'),

    'admin_settings_editable' => (bool) env('ADMIN_SETTINGS_EDITABLE', false),

    'operator_ip_whitelist_enabled' => (bool) env('OPERATOR_IP_WHITELIST_ENABLED', true),

    'cli_payment_helper_enabled' => (bool) env('CLI_PAYMENT_HELPER_ENABLED', false),

    'billing_email' => env('BILLING_EMAIL', env('MAIL_FROM_ADDRESS', 'billing@fastcargo.id')),
    'billing_address' => env('BILLING_ADDRESS', 'Jakarta, Indonesia'),

    'portal_urls' => [
        'landing' => rtrim((string) env('APP_URL', 'http://fastcargo.local:8080'), '/'),
        'customer' => rtrim((string) env('CUSTOMER_URL', 'http://customer.fastcargo.local:8080'), '/'),
        'operator' => rtrim((string) env('OPERATOR_URL', 'http://operator.fastcargo.local:8080'), '/'),
        'admin' => rtrim((string) env('ADMIN_URL', 'http://admin.fastcargo.local:8080'), '/'),
    ],

    'operator_seeder' => [
        'base_email' => env('ON_SEEDER_BASE_EMAIL', 'operator@example.com'),
        'phone' => env('ON_SEEDER_PHONE', '080000000000'),
        'default_password' => env('ON_SEEDER_DEFAULT_PASSWORD', 'password'),
    ],

];
