<?php

use Illuminate\Support\Str;

return [

    // file, cookie, database, memcached, redis, dynamodb or array.
    'driver' => env('SESSION_DRIVER', 'database'),

    // Minutes a session may sit idle before it expires.
    'lifetime' => (int) env('SESSION_LIFETIME', 120),

    'expire_on_close' => env('SESSION_EXPIRE_ON_CLOSE', false),

    // Encrypts all session data before it is stored.
    'encrypt' => env('SESSION_ENCRYPT', false),

    'files' => storage_path('framework/sessions'),

    'connection' => env('SESSION_CONNECTION'),

    'table' => env('SESSION_TABLE', 'sessions'),

    'store' => env('SESSION_STORE'),

    // The odds, out of 100, that a request sweeps old sessions from drivers that need it.
    'lottery' => [2, 100],

    'cookie' => env(
        'SESSION_COOKIE',
        Str::slug((string) env('APP_NAME', 'laravel')).'-session'
    ),

    'path' => env('SESSION_PATH', '/'),

    // Left unset on purpose: a shared cookie domain would send one tenant's session to every other tenant's subdomain.
    'domain' => env('SESSION_DOMAIN'),

    // Cookies are sent only over HTTPS. On in production unless set otherwise; dev runs on http.
    'secure' => env('SESSION_SECURE_COOKIE', env('APP_ENV') === 'production'),

    // Keeps JavaScript from reading the cookie.
    'http_only' => env('SESSION_HTTP_ONLY', true),

    // lax, strict, none or null. Limits cross-site requests, which mitigates CSRF.
    'same_site' => env('SESSION_SAME_SITE', 'lax'),

    'partitioned' => env('SESSION_PARTITIONED_COOKIE', false),

];
