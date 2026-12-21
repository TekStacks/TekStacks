<?php

return [
    // The monitor's base URL, such as https://monitor.example
    'base_url' => env('HEARTBEAT_URL'),

    // Job name => the token from its monitor's URL (the part after /hb/). Tokens live in .env only, never in the
    // repository.
    'tokens' => [
        'services-check' => env('HB_SERVICES_CHECK'),
        'services-remind' => env('HB_SERVICES_REMIND'),
    ],

    // Seconds to wait for the monitor. A ping never holds a job up longer than this.
    'timeout' => 3,

    // Only https is sent to, so a token never crosses the network in the clear.
    // true allows http, for local development.
    'allow_insecure' => env('HEARTBEAT_ALLOW_INSECURE', false),

    // false makes every call a no-op, for local development.
    'enabled' => env('HEARTBEAT_ENABLED', true),
];
