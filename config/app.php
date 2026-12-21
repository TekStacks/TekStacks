<?php

return [

    // The name shown in notifications and other places the app names itself.
    'name' => env('APP_NAME', 'Laravel'),

    // local, staging or production. Set it in .env.
    'env' => env('APP_ENV', 'production'),

    // true shows stack traces on every error; keep it false outside local.
    'debug' => (bool) env('APP_DEBUG', false),

    // The root of the application, used by Artisan commands to build URLs.
    'url' => env('APP_URL', 'http://localhost'),

    // Everything is stored in UTC; each company has its own display time zone.
    'timezone' => 'UTC',

    // The default locale for translation strings.
    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    'cipher' => 'AES-256-CBC',

    // A random 32 character key, set before deploying. Encrypted values depend on it.
    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    'maintenance' => [
        // file, or cache to control maintenance mode across several servers.
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
