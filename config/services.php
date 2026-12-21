<?php

return [

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    // Amazon SES. The configuration set sends bounce, complaint and delivery events to SNS, which posts them to
    // /webhooks/ses/{webhook_secret} on the app host.
    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
        'options' => array_filter(['ConfigurationSetName' => env('SES_CONFIGURATION_SET')]),
        'webhook_secret' => env('SES_WEBHOOK_SECRET'),
        // The SNS topic SES publishes to; when set, messages from any other topic are refused.
        'topic_arn' => env('SES_SNS_TOPIC_ARN'),
    ],

    // api_key is the private key, server side only, never sent to a browser. public_api_key is map tiles only,
    // referrer locked to the base domain.
    'location' => [
        // openstreetmap for the OpenStreetMap provider below; anything else is Amazon Location when its key is set.
        'provider' => env('MAP_PROVIDER'),
        // The public servers allow at most one geocoding request a second, with an identifying user agent, and suit
        // light use only; a busy install points these at its own.
        'openstreetmap' => [
            'tiles' => env('OSM_TILE_URL') ?: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
            'nominatim' => env('OSM_NOMINATIM_URL') ?: 'https://nominatim.openstreetmap.org',
            'user_agent' => env('OSM_USER_AGENT'),
        ],
        'aws' => [
            'api_key' => env('AWS_LOCATION_API_KEY'),
            'public_api_key' => env('AWS_LOCATION_PUBLIC_API_KEY'),
            'region' => env('AWS_LOCATION_REGION', env('AWS_DEFAULT_REGION', 'us-east-1')),
        ],
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
