<?php

return [

    // smtp, sendmail, ses, postmark, resend, log, array, failover or roundrobin.
    'default' => env('MAIL_MAILER', 'log'),

    // Whether this install sends mail at all. Off, nothing is mailed and every flow takes its no-mail way. Off when
    // MAIL_ENABLED is omitted or empty: an install that sends mail says MAIL_ENABLED=true, as the installer and
    // mail:setup write it. Read through App\Mail\MailSwitch.
    'enabled' => (bool) env('MAIL_ENABLED', false),

    'markdown' => [
        // The branded theme and header: resources/views/vendor/mail/html.
        'theme' => 'tekstacks',
        'paths' => [resource_path('views/vendor/mail')],
    ],

    'mailers' => [

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'auto_tls' => env('MAIL_AUTO_TLS'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
            'retry_after' => 60,
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
            'retry_after' => 60,
        ],

    ],

    // The sender for every email unless one is set explicitly.
    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Laravel')),
    ],

];
