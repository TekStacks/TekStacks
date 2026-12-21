<?php

return [

    // APP_DOMAIN is the apex, APP_APP_DOMAIN the central sign up and login host, APP_ADMIN_DOMAIN the platform admin.
    // Companies live at {slug}.{base_domain}.
    'base_domain' => env('APP_DOMAIN') ?: parse_url((string) env('APP_URL'), PHP_URL_HOST),

    'app_domain' => env('APP_APP_DOMAIN') ?: null,

    'admin_domain' => env('APP_ADMIN_DOMAIN') ?: null,

    // A sign in provider sends every company's sign in back here, then TekStacks hands it to the company's host.
    'auth_domain' => env('APP_AUTH_DOMAIN') ?: 'auth.'.(env('APP_DOMAIN') ?: parse_url((string) env('APP_URL'), PHP_URL_HOST)),

    // The public API, for every company: the token decides which.
    'api_domain' => env('APP_API_DOMAIN') ?: 'api.'.(env('APP_DOMAIN') ?: parse_url((string) env('APP_URL'), PHP_URL_HOST)),

    // A sign up whose owner never verifies their email is purged after this many days, freeing the subdomain.
    'unverified_purge_days' => 7,

    // Seconds a host to company lookup is cached. Saving or deleting a company flushes its entry, so this only bounds
    // how long a miss is remembered.
    'cache_ttl' => 300,

];
