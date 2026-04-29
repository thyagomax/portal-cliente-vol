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

    'sgp' => [
        'url' => env('SGP_API_URL', ''),
        'token' => env('SGP_TOKEN', ''),
        'app' => env('SGP_APP', 'appcliente'),
        'username' => env('SGP_USERNAME', ''),
        'password' => env('SGP_PASSWORD', ''),
        'senha_central_padrao' => env('SGP_SENHA_CENTRAL_PADRAO', ''),
    ],

    'webpush' => [
        'vapid_subject' => env('WEBPUSH_VAPID_SUBJECT', ''),
        'vapid_public_key' => env('WEBPUSH_VAPID_PUBLIC_KEY', ''),
        'vapid_private_key' => env('WEBPUSH_VAPID_PRIVATE_KEY', ''),
    ],

];
