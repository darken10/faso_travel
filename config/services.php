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

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'orange_money' => [
        'api_key'    => env('ORANGE_MONEY_API_KEY'),
        'api_url'    => env('ORANGE_MONEY_API_URL', 'https://api.orange.com/orange-money-webpay/bf/v1'),
        'simulation' => env('ORANGE_MONEY_SIMULATION', false),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
    ],

    // Open-Meteo. L'adresse gratuite est réservée à un usage non commercial : en
    // production, renseigner l'adresse « customer- » et la clé de l'abonnement.
    'meteo' => [
        'url' => env('METEO_API_URL', 'https://api.open-meteo.com/v1/forecast'),
        'key' => env('METEO_API_KEY'),
        'horizon_jours' => 15,
    ],

];
