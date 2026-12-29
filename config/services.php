<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'bmkg' => [
        'endpoint' => env('BMKG_WEATHER_URL', 'https://api.bmkg.go.id/publik/prakiraan-cuaca'),
        'adm4' => env('BMKG_ADM4', '32.73.19.1001'),
        'timeout' => (int) env('BMKG_TIMEOUT', 10),
        'cache_ttl' => (int) env('BMKG_CACHE_TTL', 1800),
        'stale_ttl' => (int) env('BMKG_STALE_TTL', 43200),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID', ''),
        'tokeninfo_endpoint' => env('GOOGLE_TOKENINFO_URL', 'https://oauth2.googleapis.com/tokeninfo'),
        'timeout' => (int) env('GOOGLE_AUTH_TIMEOUT', 10),
    ],

];
