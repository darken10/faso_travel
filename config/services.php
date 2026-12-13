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

    // Adresses de la plateforme en copie de tous les rapports d'activité, séparées par une virgule.
    'rapports' => ['copie' => env('RAPPORTS_COPIE', '')],

    // Nexora transmet les SMS et WhatsApp. Les modèles ne servent que si WhatsApp passe par
    // Meta Cloud API ; avec Evolution ou OpenWA, le texte libre suffit.
    'nexora' => [
        'url' => env('NEXORA_URL'),
        'key' => env('NEXORA_API_KEY'),
        'modeles' => [
            'colis_arrive_destinataire' => env('NEXORA_MODELE_COLIS_DESTINATAIRE'),
            'colis_arrive_expediteur' => env('NEXORA_MODELE_COLIS_EXPEDITEUR'),
            'colis_retire_expediteur' => env('NEXORA_MODELE_COLIS_RETRAIT'),
            'colis_relance_destinataire' => env('NEXORA_MODELE_COLIS_RELANCE'),
            'colis_relance_expediteur' => env('NEXORA_MODELE_COLIS_RELANCE_EXPEDITEUR'),
            'document_transmis' => env('NEXORA_MODELE_DOCUMENT'),
        ],
    ],

    // Open-Meteo. L'adresse gratuite est réservée à un usage non commercial : en
    // production, renseigner l'adresse « customer- » et la clé de l'abonnement.
    'meteo' => [
        'url' => env('METEO_API_URL', 'https://api.open-meteo.com/v1/forecast'),
        'key' => env('METEO_API_KEY'),
        'horizon_jours' => 15,
    ],

];
