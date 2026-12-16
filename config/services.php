<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Google Business Profile (avaliações). As credenciais OAuth são de cada empresa (Painel MarkCel).
    'google' => [
        'oauth' => env('GOOGLE_OAUTH_URL', 'https://accounts.google.com/o/oauth2/v2/auth'),
        'token' => env('GOOGLE_TOKEN_URL', 'https://oauth2.googleapis.com/token'),
        'usuario' => env('GOOGLE_USERINFO_URL', 'https://www.googleapis.com/oauth2/v2/userinfo'),
        'contas' => env('GOOGLE_CONTAS_URL', 'https://mybusinessaccountmanagement.googleapis.com/v1'),
        'locais' => env('GOOGLE_LOCAIS_URL', 'https://mybusinessbusinessinformation.googleapis.com/v1'),
        'avaliacoes' => env('GOOGLE_AVALIACOES_URL', 'https://mybusiness.googleapis.com/v4'),
    ],

];
