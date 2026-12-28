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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'ultramsg' => [
        'instance_id' => env('ULTRAMSG_INSTANCE_ID'),
        'token' => env('ULTRAMSG_TOKEN'),
    ],

    'whatsapp' => [
        'driver' => env('WHATSAPP_DRIVER', 'log'), // meta | ultramsg | log
        'default_country_code' => env('WHATSAPP_DEFAULT_COUNTRY_CODE', '967'),
        'timeout' => (int) env('WHATSAPP_HTTP_TIMEOUT', 15),
        'meta' => [
            'access_token' => env('WHATSAPP_META_ACCESS_TOKEN'),
            'phone_number_id' => env('WHATSAPP_META_PHONE_NUMBER_ID'),
            'api_version' => env('WHATSAPP_META_API_VERSION', 'v21.0'),
            'default_template' => env('WHATSAPP_META_DEFAULT_TEMPLATE', 'school_notification'),
            'default_language' => env('WHATSAPP_META_DEFAULT_LANG', 'ar'),
            'verify_token' => env('WHATSAPP_META_VERIFY_TOKEN'),
            'app_secret' => env('WHATSAPP_META_APP_SECRET'),
        ],
    ],

    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'), // log | android_gateway | traccar | generic_http
        'default_country_code' => env('SMS_DEFAULT_COUNTRY_CODE', '967'),
        'timeout' => (int) env('SMS_HTTP_TIMEOUT', 15),
        'daily_limit' => (int) env('SMS_DAILY_LIMIT', 200),
        'throttle_seconds' => (int) env('SMS_THROTTLE_SECONDS', 4),
        'gateway_url' => env('SMS_GATEWAY_URL'),
        'api_key' => env('SMS_API_KEY'),
        'sender_id' => env('SMS_SENDER_ID', 'Alqiam'),
        'android_gateway' => [
            'url' => env('SMS_ANDROID_GATEWAY_URL'),
            'username' => env('SMS_ANDROID_GATEWAY_USERNAME'),
            'password' => env('SMS_ANDROID_GATEWAY_PASSWORD'),
        ],
        'traccar' => [
            'url' => env('SMS_TRACCAR_URL'),
            'token' => env('SMS_TRACCAR_TOKEN'),
        ],
    ],

];
