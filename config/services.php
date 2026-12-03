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
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // MobiShastra SMS gateway. MSHASTRA_LIVE=false (the default) is test mode: messages are
    // written to the log instead of being sent, so nothing is charged.
    'mshastra' => [
        'user' => env('MSHASTRA_USER'),
        'password' => env('MSHASTRA_PASSWORD'),
        'sender_id' => env('MSHASTRA_SENDER_ID'),
        'base_url' => env('MSHASTRA_URL', 'https://mshastra.com'),
        'live' => (bool) env('MSHASTRA_LIVE', false),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
