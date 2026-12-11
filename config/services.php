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

    'whatsapp_otp' => [
        'enabled' => filter_var(env('WHATSAPP_OTP_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'length' => (int) env('WHATSAPP_OTP_LENGTH', 6),
        'expiry' => (int) env('WHATSAPP_OTP_EXPIRY', 300),
        'resend_cooldown' => (int) env('WHATSAPP_OTP_RESEND_COOLDOWN', env('OTP_RESEND_COOLDOWN', 60)),
        'max_attempts' => (int) env('WHATSAPP_OTP_MAX_ATTEMPTS', env('OTP_MAX_ATTEMPTS', 5)),
    ],

    'messagecentral' => [
        'base_url' => env('MESSAGECENTRAL_BASE_URL', 'https://cpaas.messagecentral.com'),
        'customer_id' => env('MESSAGECENTRAL_CUSTOMER_ID'),
        'email' => env('MESSAGECENTRAL_EMAIL'),
        'password_base64' => env('MESSAGECENTRAL_PASSWORD_BASE64', env('MESSAGECENTRAL_KEY')),
        'auth_token' => env('MESSAGECENTRAL_AUTH_TOKEN'),
        'country_code' => env('MESSAGECENTRAL_COUNTRY_CODE', env('MESSAGECENTRAL_DEFAULT_COUNTRY', '91')),
        'waba_sender_id' => env('MESSAGECENTRAL_WABA_SENDER_ID'),
        'whatsapp_template' => env('MESSAGECENTRAL_WHATSAPP_TEMPLATE'),
        'whatsapp_language' => env('MESSAGECENTRAL_WHATSAPP_LANGUAGE', 'en_US'),
        'timeout' => (int) env('MESSAGECENTRAL_TIMEOUT', 15),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', env('APP_URL', 'http://localhost') . '/auth/google/callback'),
    ],

    'msg91' => [
        'authkey' => env('MSG91_AUTHKEY'),
        'widget_id' => env('MSG91_WIDGET_ID', '366c6b6c714e323139393233'),
        'token_auth' => env('MSG91_TOKEN_AUTH'),
    ],

];
