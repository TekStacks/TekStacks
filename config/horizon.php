<?php

use Illuminate\Support\Str;

return [

    'name' => env('HORIZON_NAME'),

    // The platform admin host only, never a tenant's subdomain.
    'domain' => env('HORIZON_DOMAIN', env('APP_ADMIN_DOMAIN')),

    'path' => env('HORIZON_PATH', 'horizon'),

    'use' => 'default',

    // Prefix for Horizon's keys in Redis.
    'prefix' => env(
        'HORIZON_PREFIX',
        Str::slug(env('APP_NAME', 'laravel'), '_').'_horizon:'
    ),

    // The platform admin package puts Horizon behind the admin guard and the admin site's own checks; without it the
    // gate (HorizonServiceProvider) lets nobody in outside local.
    'middleware' => ['web'],

    // Seconds a job may wait in a connection:queue before LongWaitDetected fires.
    'waits' => [
        'redis:default' => 60,
    ],

    // Minutes Horizon keeps recent and failed jobs.
    'trim' => [
        'recent' => 60,
        'pending' => 60,
        'completed' => 60,
        'recent_failed' => 10080,
        'failed' => 10080,
        'monitored' => 10080,
    ],

    'silenced' => [
    ],

    'silenced_tags' => [
    ],

    'metrics' => [
        'trim_snapshots' => [
            'job' => 24,
            'queue' => 24,
        ],
    ],

    // When true, horizon:terminate does not wait for workers unless --wait is given, so a new instance can start
    // sooner.
    'fast_termination' => false,

    // MB the master supervisor may use before it is restarted. Worker limits are in the defaults below.
    'memory_limit' => 128,

    // Queue worker settings for every environment.
    'defaults' => [
        'supervisor-1' => [
            'connection' => 'redis',
            'queue' => ['default'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 1,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 128,
            'tries' => 1,
            'timeout' => 60,
            'nice' => 0,
        ],
    ],

    'environments' => [
        'production' => [
            'supervisor-1' => [
                'maxProcesses' => 10,
                'balanceMaxShift' => 1,
                'balanceCooldown' => 3,
            ],
        ],

        'local' => [
            'supervisor-1' => [
                'maxProcesses' => 3,
            ],
        ],
    ],

    'watch' => [
        'app',
        'bootstrap',
        'config/**/*.php',
        'database/**/*.php',
        'public/**/*.php',
        'resources/**/*.php',
        'routes',
        'composer.lock',
        'composer.json',
        '.env',
    ],
];
