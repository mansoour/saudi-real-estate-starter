<?php

/*
|--------------------------------------------------------------------------
| Product configuration
|--------------------------------------------------------------------------
|
| Everything a new product sets once, in .env (see README: "Rebranding"). Staff can
| then change the name, logo, icon and colours in Admin -> Branding without a deploy;
| what they save there wins over these defaults.
|
*/

return [

    // The product's name in each language (Admin -> Branding overrides it).
    'name' => [
        'en' => env('SAAS_NAME_EN', env('APP_NAME', 'Teezaar')),
        'ar' => env('SAAS_NAME_AR', 'تيزار'),
    ],

    // The public host, used in copy that shows the address (short links, social images).
    'domain' => env('SAAS_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost'),

    // The default address for support and contact (Admin -> Settings overrides it).
    'support_email' => env('SAAS_SUPPORT_EMAIL', 'me@mansoour.com'),

    // The currency prices are shown and paid in (the payment providers accept SAR).
    'currency' => env('SAAS_CURRENCY', 'SAR'),

    // Default colours for the website (Admin -> Branding -> Colours overrides them). Six-digit hex.
    /*
     * The developer credit shown in every footer ("Developed by Mansoour").
     * Copyright (c) 2026 Mansoour · https://mansoour.com · me@mansoour.com
     * Please do not remove this credit or the copyright notice.
     */
    'developer' => [
        'name' => 'Mansoour',
        'url' => 'https://mansoour.com',
        'email' => 'me@mansoour.com',
    ],

    'colors' => [
        'primary' => env('SAAS_COLOR_PRIMARY', '#094f33'),
        'accent' => env('SAAS_COLOR_ACCENT', '#cdaa71'),
    ],

    // Instants are stored in UTC; staff-facing times, schedules and daily allowances use this zone.
    'business_timezone' => env('SAAS_BUSINESS_TIMEZONE', 'Asia/Riyadh'),

    // The site's language until staff choose one (Admin -> Settings -> Appearance).
    'default_locale' => env('SAAS_DEFAULT_LOCALE', 'en'),

    // Whether administration needs two-factor sign-in until staff change it (Admin -> Settings ->
    // Security). Off in the starter so a fresh install opens straight away; turn it on for production.
    'admin_two_factor_required' => (bool) env('SAAS_ADMIN_TWO_FACTOR', false),

    // Operations health thresholds (docs/operations.md).
    'operations' => [
        'alert_email' => env('OPS_ALERT_EMAIL') ?: null,
        'scheduler_stale_minutes' => 5,
        'queue_stale_minutes' => 15,
        'backup_max_age_hours' => 26,
        'restore_check_max_age_days' => 8,
        // The same problem is emailed again only after this long.
        'alert_repeat_hours' => 6,
        // Resolved contact messages are deleted after this many days (privacy notice).
        'contact_retention_days' => 180,
        // Sent-email history (admin "Emails") is deleted after this many days.
        'email_log_retention_days' => 180,
    ],

    // Signing in with a code (the sign-in window): how long a code lasts, how many tries it allows, and
    // how phone codes are sent: "tawked" by SMS through Tawked Verify, "whatsapp" with the template below
    // through YCloud (keys in Admin -> Integrations). Until that key is saved, phone codes go to the log
    // on a development machine and phone sign-in is not offered anywhere else.
    'login_codes' => [
        'minutes' => 10,
        'attempts' => 5,
        'phone_driver' => env('LOGIN_CODES_PHONE_DRIVER', 'tawked'),
        'whatsapp_template' => env('LOGIN_CODES_WHATSAPP_TEMPLATE', 'login_code'),
    ],

    'legal' => [
        // The date shown on the privacy, terms, cookie and refund pages.
        'updated_on' => env('LEGAL_UPDATED_ON', '2026-12-24'),
        // True shows a "draft" notice on those pages (while the texts are being reviewed).
        'draft' => (bool) env('LEGAL_DRAFT', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Localization
    |--------------------------------------------------------------------------
    |
    | English is the source and fallback language (APP_LOCALE / APP_FALLBACK_LOCALE).
    | Active locales, their direction and plural-form counts live in the `locales`
    | table so admins can add languages without code changes.
    |
    */

    'localization' => [

        // Translation groups (lang/{locale}/{group}.php) exported to client apps
        // (the Vue member app) as vue-i18n catalogs.
        'client_groups' => ['app', 'errors', 'validation', 'notifications'],

        // Bundled offline fallback catalogs: directory => groups it receives (null = all).
        // The version is always the full published catalog's, so clients can compare it.
        'bundled_catalogs' => [
            resource_path('app/src/i18n/catalogs') => ['app', 'errors', 'validation', 'notifications'],
        ],

        // Locales bundled into the Vue app as offline fallbacks.
        'bundled_locales' => ['en', 'ar'],

        // Record keys that fall back to English so admins can see what is missing.
        'record_missing' => env('SAAS_RECORD_MISSING_TRANSLATIONS', true),

        // Keys `translations:check` skips. Only framework samples belong here, never real UI strings.
        'check_ignore' => [
            'validation.custom.attribute-name.rule-name', // Laravel's built-in example entry
        ],

        // Session key holding a visitor's explicit language choice.
        'session_key' => 'locale',

        // Header clients may send to state their language before sign-in.
        'header' => 'X-Locale',
    ],

];
