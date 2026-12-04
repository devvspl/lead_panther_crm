<?php

return [
    'meta' => ['graph_version' => env('META_GRAPH_VERSION', 'v27.0')],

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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'otp' => [
        'provider' => env('OTP_PROVIDER', 'messagecentral'),
        'channel' => env('OTP_CHANNEL', 'whatsapp'),
        'expiry' => (int) env('OTP_EXPIRY', 300),
        'resend_cooldown' => (int) env('OTP_RESEND_COOLDOWN', 60),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        'sms_fallback' => filter_var(env('OTP_SMS_FALLBACK', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'messagecentral' => [
        'base_url' => env('MESSAGECENTRAL_BASE_URL', 'https://cpaas.messagecentral.com'),
        'customer_id' => env('MESSAGECENTRAL_CUSTOMER_ID'),
        'key' => env('MESSAGECENTRAL_KEY'),
        'auth_token' => env('MESSAGECENTRAL_AUTH_TOKEN'),
        'country' => env('MESSAGECENTRAL_DEFAULT_COUNTRY', '91'),
        'email' => env('MESSAGECENTRAL_EMAIL'),
        'whatsapp_template' => env('MESSAGECENTRAL_WHATSAPP_TEMPLATE'),
        'timeout' => (int) env('MESSAGECENTRAL_TIMEOUT', 15),
    ],

];
