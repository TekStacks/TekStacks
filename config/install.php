<?php

return [

    'tls' => env('TEKSTACKS_TLS'),

    'web_restart' => env('TEKSTACKS_WEB_RESTART'),

    'http_port' => env('TEKSTACKS_HTTP_PORT'),

    'https_port' => env('TEKSTACKS_HOST_HTTPS_PORT'),

    'trusted_proxies' => env('TEKSTACKS_TRUSTED_PROXIES'),

    'release_check_url' => env('TEKSTACKS_RELEASE_CHECK_URL', 'https://tekstacks.org/release-check'),

];
