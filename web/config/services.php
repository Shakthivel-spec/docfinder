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

    // Staff sign-in with Google / Microsoft. Register the callback URLs https://YOUR-DOMAIN/auth/google/callback and
    // https://YOUR-DOMAIN/auth/microsoft/callback with each provider. See docs/INTEGRATIONS.md.
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        // Further OAuth client ids whose ID tokens are accepted (comma-separated), e.g. the Android / iOS clients of a native sign-in SDK.
        'extra_audiences' => array_values(array_filter(array_map('trim', explode(',', (string) env('GOOGLE_EXTRA_CLIENT_IDS', ''))))),
    ],

    'microsoft' => [
        'client_id' => env('MICROSOFT_CLIENT_ID'),
        'client_secret' => env('MICROSOFT_CLIENT_SECRET'),
        // Your tenant id (work/school accounts) or "consumers" (personal accounts). "common" is refused on purpose.
        'tenant' => env('MICROSOFT_TENANT', 'consumers'),
        'extra_audiences' => array_values(array_filter(array_map('trim', explode(',', (string) env('MICROSOFT_EXTRA_CLIENT_IDS', ''))))),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
