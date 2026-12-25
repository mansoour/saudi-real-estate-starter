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

    // Keys are entered in administration (Integrations) and filled in at start-up by
    // App\Settings\SecretStore (docs/decisions.md ADR-013); never set them here.
    'resend' => [
        'key' => null,
        // Signing secret of the Resend webhook endpoint (/webhooks/resend), "whsec_…".
        'webhook_secret' => null,
    ],

    // Hosted AI for Plus users; the model name is a setting (ai.model).
    'gemini' => [
        'key' => null,
    ],

    // WhatsApp through YCloud (ADR-016): both entered in Admin → Integrations, never in .env.
    // Posting to the site's X account from Admin → Studio (keys entered in Admin → Integrations).
    'x' => [
        'api_key' => null,
        'api_secret' => null,
        'access_token' => null,
        'access_secret' => null,
    ],

    'ycloud' => [
        'key' => null,
        'webhook_secret' => null,
    ],

    // Cloudflare R2 for member uploads (App\Support\UploadStorage); account and bucket
    // are settings, the access keys secrets.
    'r2' => [
        'key' => null,
        'secret' => null,
    ],

    // Google reCAPTCHA v3 on the contact and sign-up forms (App\Security\Recaptcha).
    // Sign in with Google / Apple. Keys come from admin → Integrations (ADR-013); the return
    // address is set from the route when a sign-in starts.
    'google' => [
        'client_id' => null,
        'client_secret' => null,
        'redirect' => null,
    ],

    // Google Maps JavaScript API (a browser key, limited to the site's address in Google Cloud).
    'google_maps' => [
        'key' => null,
    ],

    // Tawked Verify: phone sign-in codes by SMS (key entered in Admin -> Integrations).
    'tawked' => [
        'key' => null,
    ],

    'apple' => [
        'client_id' => null,
        'client_secret' => null,
        'team_id' => null,
        'key_id' => null,
        'private_key' => null,
        'redirect' => null,
    ],

    'recaptcha' => [
        'site_key' => null,
        'secret_key' => null,
    ],

    // Tabby for requests that cost something (App\Billing\Instalments\TabbyClient, https://docs.tabby.ai). The
    // secret key is entered in Admin > Integrations > Tabby; test keys (sk_test_) use the same host.
    'tabby' => [
        'base_url' => env('TABBY_BASE_URL', 'https://api.tabby.sa'),
        // The messages on the form and payment pages load from here (the Saudi host, as the API above).
        'widget_url' => env('TABBY_WIDGET_URL', 'https://checkout.tabby.sa'),
        'secret_key' => null,
    ],

    // Tamara for requests that cost something (App\Billing\Instalments\TamaraClient, https://docs.tamara.co).
    // The API and notification tokens are entered in Admin > Integrations > Tamara.
    'tamara' => [
        'api_token' => null,
        'notification_token' => null,
        'base_urls' => [
            'sandbox' => 'https://api-sandbox.tamara.co',
            'production' => 'https://api.tamara.co',
        ],
        'widget_urls' => [
            'sandbox' => 'https://cdn-sandbox.tamara.co/widget-v2/tamara-widget.js',
            'production' => 'https://cdn.tamara.co/widget-v2/tamara-widget.js',
        ],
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

];
