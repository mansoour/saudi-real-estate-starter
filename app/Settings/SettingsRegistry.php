<?php

namespace App\Settings;

use App\Branding\Footer;
use App\Services\Live\LiveActivity;
use App\Store\Orders\OrderWhatsApp;
use App\Support\CloudStorage;
use App\Support\SitePages;
use InvalidArgumentException;

/**
 * Every admin-editable setting is declared here, in groups shown as sections of the
 * settings page. Integration keys are not settings: they live in the encrypted secret
 * store (docs/decisions.md ADR-013).
 */
class SettingsRegistry
{
    /** Sections of the settings page, in order. */
    public const GROUPS = ['general', 'contact', 'search', 'appearance', 'security', 'maintenance', 'store', 'trials', 'follow_ups', 'community', 'blog', 'engagement', 'storage', 'extension', 'live_cards', 'partners', 'checkouts', 'staff_alerts', 'telegram_posts'];

    /** @var array<string, SettingDefinition> */
    private array $definitions;

    public function __construct()
    {
        $this->definitions = [];

        foreach ([
            new SettingDefinition('ai.model', 'string', 'gemini-flash-latest', ['max:100', 'regex:/^[A-Za-z0-9._\-\/]+$/']),
            new SettingDefinition('ai.disclaimer', 'boolean', true, nullable: false),
            new SettingDefinition('support.email', 'email', config('saas.support_email'), ['max:255']),
            new SettingDefinition('support.receiving', 'boolean', true, nullable: false),
            new SettingDefinition('support.signature', 'localized', null, ['max:500']),
            new SettingDefinition('uploads.max_file_mb', 'integer', 10, ['min:1', 'max:50'], nullable: false),

            new SettingDefinition('security.registration_open', 'boolean', true, nullable: false, group: 'security'),
            new SettingDefinition('security.referral_question', 'boolean', true, nullable: false, group: 'security'),
            new SettingDefinition('security.referral_options', 'choices', ['social_media', 'search', 'friend', 'event', 'ads', 'other'], nullable: false, group: 'security', options: ['social_media', 'search', 'friend', 'work', 'school', 'event', 'ads', 'other']),
            new SettingDefinition('security.email_verification', 'boolean', true, nullable: false, group: 'security'),
            new SettingDefinition('security.password_min_length', 'integer', 8, ['min:8', 'max:64'], nullable: false, group: 'security'),
            new SettingDefinition('security.password_mixed_case', 'boolean', true, nullable: false, group: 'security'),
            new SettingDefinition('security.password_numbers', 'boolean', true, nullable: false, group: 'security'),
            new SettingDefinition('security.password_symbols', 'boolean', true, nullable: false, group: 'security'),
            new SettingDefinition('security.session_lifetime_minutes', 'integer', 120, ['min:5', 'max:43200'], nullable: false, group: 'security'),
            new SettingDefinition('security.lockout_attempts', 'integer', 10, ['min:0', 'max:50'], nullable: false, group: 'security'),
            new SettingDefinition('security.lockout_minutes', 'integer', 15, ['min:1', 'max:1440'], nullable: false, group: 'security'),
            new SettingDefinition('security.admin_two_factor_required', 'boolean', (bool) config('saas.admin_two_factor_required'), nullable: false, group: 'security'),
            new SettingDefinition('security.member_two_factor', 'boolean', true, nullable: false, group: 'security'),
            new SettingDefinition('security.recovery_codes', 'boolean', true, nullable: false, group: 'security'),

            // The contact page's details: each shows only when filled in.
            new SettingDefinition('contact.email', 'email', config('saas.support_email'), ['max:255'], group: 'contact'),
            new SettingDefinition('contact.phone', 'string', null, ['max:30', 'regex:/^\+?[0-9 ()-]{6,30}$/'], group: 'contact'),
            new SettingDefinition('contact.whatsapp', 'string', null, ['max:20', 'regex:/^\+?[1-9][0-9]{7,14}$/'], group: 'contact'),
            // How the site appears in search results (App\Branding\SearchAppearance); empty: the brand name and built-in text.
            new SettingDefinition('search.site_name', 'localized', null, ['max:60'], group: 'search'),
            new SettingDefinition('search.alternate_name', 'localized', null, ['max:60'], group: 'search'),
            new SettingDefinition('search.home_title', 'localized', null, ['max:60'], group: 'search'),
            new SettingDefinition('search.home_description', 'localized', null, ['max:160'], group: 'search'),
            new SettingDefinition('contact.address', 'localized', null, ['max:300'], group: 'contact'),
            new SettingDefinition('contact.hours', 'localized', ['en' => 'Sunday to Thursday, 9 am – 5 pm', 'ar' => 'من الأحد إلى الخميس، 9 صباحًا – 5 مساءً'], ['max:200'], group: 'contact'),
            new SettingDefinition('contact.map_url', 'url', null, ['max:500'], group: 'contact'),

            new SettingDefinition('extension.latest_version', 'string', '0.1.0', ['max:20', 'regex:/^\d+\.\d+\.\d+$/'], group: 'extension'),
            new SettingDefinition('extension.minimum_version', 'string', '0.1.0', ['max:20', 'regex:/^\d+\.\d+\.\d+$/'], group: 'extension'),
            new SettingDefinition('extension.video_url', 'url', null, ['max:500'], group: 'extension'),
            new SettingDefinition('extension.store_url', 'url', null, ['max:500'], group: 'extension'),
            new SettingDefinition('extension.alerts', 'boolean', true, nullable: false, group: 'extension'),

            // Free trials (App\Billing\Trials): the free plan's days from sign-up (0: its allowances never
            // run out), and one trial of a paid plan per account or one per plan.
            new SettingDefinition('trials.free_days', 'integer', 30, ['min:0', 'max:365'], nullable: false, group: 'trials'),
            new SettingDefinition('trials.plan_trials', 'choice', 'once', nullable: false, group: 'trials', options: ['once', 'each_plan']),

            // Follow-up emails (App\Notifications\FollowUps): each on or off, with its timing.
            new SettingDefinition('follow_ups.verify_email', 'boolean', true, nullable: false, group: 'follow_ups'),
            new SettingDefinition('follow_ups.verify_email_first_hours', 'integer', 24, ['min:1', 'max:168'], nullable: false, group: 'follow_ups'),
            new SettingDefinition('follow_ups.verify_email_between_hours', 'integer', 48, ['min:1', 'max:336'], nullable: false, group: 'follow_ups'),
            new SettingDefinition('follow_ups.verify_email_count', 'integer', 2, ['min:1', 'max:5'], nullable: false, group: 'follow_ups'),
            new SettingDefinition('follow_ups.onboarding', 'boolean', true, nullable: false, group: 'follow_ups'),
            new SettingDefinition('follow_ups.onboarding_after_days', 'integer', 2, ['min:1', 'max:30'], nullable: false, group: 'follow_ups'),
            new SettingDefinition('follow_ups.trial_ending', 'boolean', true, nullable: false, group: 'follow_ups'),
            new SettingDefinition('follow_ups.trial_ending_days', 'integer', 3, ['min:1', 'max:14'], nullable: false, group: 'follow_ups'),
            new SettingDefinition('follow_ups.trial_ended', 'boolean', true, nullable: false, group: 'follow_ups'),
            new SettingDefinition('follow_ups.trial_ended_after_days', 'integer', 1, ['min:0', 'max:30'], nullable: false, group: 'follow_ups'),
            new SettingDefinition('follow_ups.plan_ended', 'boolean', true, nullable: false, group: 'follow_ups'),
            new SettingDefinition('follow_ups.plan_ended_after_days', 'integer', 3, ['min:0', 'max:60'], nullable: false, group: 'follow_ups'),
            new SettingDefinition('follow_ups.inactive', 'boolean', false, nullable: false, group: 'follow_ups'),
            new SettingDefinition('follow_ups.inactive_after_days', 'integer', 30, ['min:7', 'max:365'], nullable: false, group: 'follow_ups'),

            new SettingDefinition('community.enabled', 'boolean', true, nullable: false, group: 'community'),
            new SettingDefinition('community.edit_minutes', 'integer', 60, ['min:0', 'max:10080'], nullable: false, group: 'community'),
            new SettingDefinition('community.posts_per_minute', 'integer', 5, ['min:1', 'max:60'], nullable: false, group: 'community'),
            // Chat questions (Telegram, WhatsApp, the app) in the forums (App\Services\Community\ChatQuestions): off, staff review first, or published.
            new SettingDefinition('community.telegram_answered', 'choice', 'direct', nullable: false, group: 'community', options: ['off', 'review', 'direct']),
            new SettingDefinition('community.telegram_unanswered', 'choice', 'review', nullable: false, group: 'community', options: ['off', 'review', 'direct']),

            new SettingDefinition('notifications.chat_first', 'boolean', true, nullable: false, group: 'general'),
            new SettingDefinition('blog.comments_enabled', 'boolean', true, nullable: false, group: 'blog'),
            new SettingDefinition('blog.comments_review', 'choice', 'guests', nullable: false, group: 'blog', options: ['guests', 'all', 'none']),
            // Publishing AI-drafted articles a few a day (App\Services\Blog\PublishingSchedule), hours in the business timezone.
            // Off: the blog is a hidden page (menu, footer, sitemap, "not found" for visitors) and its automatic work pauses.
            new SettingDefinition('blog.enabled', 'boolean', true, nullable: false, group: 'blog'),
            new SettingDefinition('blog.auto_publish', 'boolean', false, nullable: false, group: 'blog'),
            new SettingDefinition('blog.auto_publish_per_day', 'integer', 6, ['min:1', 'max:30'], nullable: false, group: 'blog'),
            new SettingDefinition('blog.auto_publish_from', 'integer', 8, ['min:0', 'max:23'], nullable: false, group: 'blog'),
            new SettingDefinition('blog.auto_publish_until', 'integer', 22, ['min:1', 'max:24'], nullable: false, group: 'blog'),

            // Pages hidden from visitors (Admin → Pages); every page is shown by default.
            new SettingDefinition('pages.hidden', 'choices', [], nullable: false, group: 'pages', options: SitePages::hideable()),
            // What is kept on Cloudflare R2 instead of this server (Integrations → Storage); everything stays here by default.
            new SettingDefinition('storage.r2_places', 'choices', [], nullable: false, group: 'storage_places', options: CloudStorage::PLACES),
            new SettingDefinition('storage.r2_account_id', 'string', null, ['max:64', 'regex:/^[a-f0-9]{32}$/'], group: 'storage'),
            new SettingDefinition('storage.r2_bucket', 'string', null, ['max:63', 'regex:/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/'], group: 'storage'),

            new SettingDefinition('security.recaptcha_contact', 'boolean', true, nullable: false, group: 'security'),
            new SettingDefinition('security.recaptcha_register', 'boolean', true, nullable: false, group: 'security'),
            new SettingDefinition('security.recaptcha_comment', 'boolean', true, nullable: false, group: 'security'),
            new SettingDefinition('security.recaptcha_newsletter', 'boolean', true, nullable: false, group: 'security'),
            new SettingDefinition('security.recaptcha_min_score', 'integer', 5, ['min:1', 'max:9'], nullable: false, group: 'security'),

            new SettingDefinition('engagement.live_visitors', 'boolean', true, nullable: false, group: 'engagement'),
            new SettingDefinition('engagement.forum_online', 'boolean', true, nullable: false, group: 'engagement'),
            // Live activity cards: their own admin page (Communication → Live cards).
            new SettingDefinition('engagement.activity_cards', 'boolean', true, nullable: false, group: 'live_cards'),
            new SettingDefinition('engagement.activity_types', 'choices', LiveActivity::TYPES, nullable: false, group: 'live_cards', options: LiveActivity::TYPES),
            new SettingDefinition('engagement.activity_samples', 'boolean', false, nullable: false, group: 'live_cards'),
            new SettingDefinition('engagement.activity_sample_minutes', 'integer', 13, ['min:1', 'max:240'], nullable: false, group: 'live_cards'),
            new SettingDefinition('engagement.activity_audience', 'choice', 'all', nullable: false, group: 'live_cards', options: ['all', 'guests', 'members']),
            new SettingDefinition('engagement.activity_pages', 'choices', ['home', 'website', 'blog', 'community', 'app'], nullable: false, group: 'live_cards', options: ['home', 'website', 'blog', 'community', 'app']),
            new SettingDefinition('engagement.activity_seconds', 'integer', 4, ['min:2', 'max:10'], nullable: false, group: 'live_cards'),
            new SettingDefinition('engagement.activity_check_seconds', 'integer', 10, ['min:10', 'max:120'], nullable: false, group: 'live_cards'),
            new SettingDefinition('engagement.whatsapp_enabled', 'boolean', false, nullable: false, group: 'engagement'),
            new SettingDefinition('engagement.whatsapp_number', 'string', null, ['max:20', 'regex:/^\+?[1-9][0-9]{7,14}$/'], group: 'engagement'),
            // The pages it shows on: the verification seal's pages, plus the app for signed-in members.
            new SettingDefinition('engagement.whatsapp_pages', 'choices', ['home', 'about', 'legal', 'pricing', 'extension', 'help', 'contact', 'reviews', 'newsletter', 'start'], nullable: false, group: 'engagement', options: [...Footer::SEAL_PAGES, 'app']),
            new SettingDefinition('engagement.whatsapp_message', 'localized', ['en' => 'Hi, I\'d like to ask about', 'ar' => 'مرحبًا، أرغب في السؤال عن'], ['max:200'], group: 'engagement'),
            new SettingDefinition('engagement.testimonials', 'boolean', true, nullable: false, group: 'engagement'),

            // The partner program: its own admin page (Billing → Partners).
            new SettingDefinition('partners.open', 'boolean', true, nullable: false, group: 'partners'),
            new SettingDefinition('partners.default_percent', 'integer', 20, ['min:1', 'max:90'], nullable: false, group: 'partners'),
            new SettingDefinition('partners.hold_days', 'integer', 14, ['min:0', 'max:90'], nullable: false, group: 'partners'),
            new SettingDefinition('partners.min_payout', 'integer', 100, ['min:0', 'max:100000'], nullable: false, group: 'partners'),
            new SettingDefinition('partners.payout_days', 'integer', 7, ['min:1', 'max:60'], nullable: false, group: 'partners'),

            // The store (Store → Settings): checkout, payment ways, tax, stock, orders, reviews and returns.
            new SettingDefinition('store.enabled', 'boolean', true, nullable: false, group: 'store'),
            new SettingDefinition('store.catalog_only', 'boolean', false, nullable: false, group: 'store'),
            new SettingDefinition('store.guest_checkout', 'boolean', true, nullable: false, group: 'store'),
            new SettingDefinition('store.phone_required', 'boolean', true, nullable: false, group: 'store'),
            new SettingDefinition('store.default_country', 'string', 'SA', ['size:2', 'alpha'], nullable: false, group: 'store'),
            new SettingDefinition('store.min_order', 'integer', 0, ['min:0', 'max:1000000'], nullable: false, group: 'store'),
            new SettingDefinition('store.pay_online', 'boolean', true, nullable: false, group: 'store'),
            new SettingDefinition('store.pay_transfer', 'boolean', true, nullable: false, group: 'store'),
            new SettingDefinition('store.pay_cod', 'boolean', true, nullable: false, group: 'store'),
            new SettingDefinition('store.pay_tabby', 'boolean', true, nullable: false, group: 'store'),
            new SettingDefinition('store.pay_tamara', 'boolean', true, nullable: false, group: 'store'),
            new SettingDefinition('store.cod_max', 'integer', 0, ['min:0', 'max:1000000'], nullable: false, group: 'store'),
            new SettingDefinition('store.tax_percent', 'decimal', 15.0, ['min:0', 'max:50'], nullable: false, group: 'store'),
            new SettingDefinition('store.prices_include_tax', 'boolean', true, nullable: false, group: 'store'),
            new SettingDefinition('store.tax_shipping', 'boolean', true, nullable: false, group: 'store'),
            new SettingDefinition('store.tax_number', 'string', null, ['max:30'], group: 'store'),
            new SettingDefinition('store.seller_name', 'string', null, ['max:150'], group: 'store'),
            new SettingDefinition('store.hold_hours', 'integer', 24, ['min:1', 'max:336'], nullable: false, group: 'store'),
            new SettingDefinition('store.low_stock', 'integer', 5, ['min:0', 'max:10000'], nullable: false, group: 'store'),
            new SettingDefinition('store.show_stock', 'boolean', true, nullable: false, group: 'store'),
            new SettingDefinition('store.complete_after_days', 'integer', 7, ['min:0', 'max:90'], nullable: false, group: 'store'),
            new SettingDefinition('store.cancel_requests', 'boolean', true, nullable: false, group: 'store'),
            new SettingDefinition('store.return_days', 'integer', 14, ['min:0', 'max:365'], nullable: false, group: 'store'),
            new SettingDefinition('store.reviews', 'boolean', true, nullable: false, group: 'store'),
            new SettingDefinition('store.wishlist', 'boolean', true, nullable: false, group: 'store'),
            new SettingDefinition('store.download_limit', 'integer', 5, ['min:0', 'max:1000'], nullable: false, group: 'store'),
            new SettingDefinition('store.download_days', 'integer', 30, ['min:0', 'max:3650'], nullable: false, group: 'store'),
            new SettingDefinition('store.cart_reminder_hours', 'integer', 0, ['min:0', 'max:336'], nullable: false, group: 'store'),
            // Marketing tags (App\Support\Tracking): each on once its id is entered; they load only after "Accept all".
            new SettingDefinition('tracking.ga4_id', 'string', '', ['max:20', 'regex:/^(G-[A-Z0-9]{4,16})?$/'], nullable: false, group: 'tracking'),
            new SettingDefinition('tracking.meta_pixel_id', 'string', '', ['max:20', 'regex:/^\d{0,20}$/'], nullable: false, group: 'tracking'),
            new SettingDefinition('tracking.tiktok_pixel_id', 'string', '', ['max:30', 'regex:/^[A-Z0-9]{0,30}$/'], nullable: false, group: 'tracking'),
            new SettingDefinition('tracking.snap_pixel_id', 'string', '', ['max:36', 'regex:/^([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})?$/'], nullable: false, group: 'tracking'),
            // WhatsApp (App\Store\Orders\OrderWhatsApp): order updates to the customer's phone, and the cash on delivery confirmation.
            new SettingDefinition('store.whatsapp_updates', 'boolean', false, nullable: false, group: 'store'),
            new SettingDefinition('store.whatsapp_types', 'choices', OrderWhatsApp::DEFAULT_TYPES, nullable: false, group: 'store', options: OrderWhatsApp::TYPES),
            new SettingDefinition('store.cod_confirm', 'boolean', false, nullable: false, group: 'store'),
            new SettingDefinition('store.cod_confirm_template', 'string', '', ['max:100', 'regex:/^[a-z0-9_]*$/'], nullable: false, group: 'store'),
            new SettingDefinition('store.checkout_note', 'localized', null, ['max:500'], group: 'store'),

            // Minutes between two posts in the same Telegram channel or group (0: each at once), on Telegram → Posts.
            new SettingDefinition('telegram.post_interval_minutes', 'integer', 30, ['min:0', 'max:1440'], nullable: false, group: 'telegram_posts'),

            // The Telegram bot staff alerts come from (a bot id; empty: the members bot), on Admin → Staff alerts.
            new SettingDefinition('staff_alerts.telegram_bot', 'integer', null, ['min:1'], group: 'staff_alerts'),

            // Reminders about checkouts left before paying: on Billing → Abandoned checkouts.
            new SettingDefinition('checkouts.reminders', 'boolean', false, nullable: false, group: 'checkouts'),
            new SettingDefinition('checkouts.reminder_count', 'integer', 2, ['min:1', 'max:5'], nullable: false, group: 'checkouts'),
            new SettingDefinition('checkouts.first_after_hours', 'integer', 2, ['min:1', 'max:168'], nullable: false, group: 'checkouts'),
            new SettingDefinition('checkouts.between_hours', 'integer', 24, ['min:1', 'max:336'], nullable: false, group: 'checkouts'),
            new SettingDefinition('checkouts.stop_after_days', 'integer', 7, ['min:1', 'max:30'], nullable: false, group: 'checkouts'),
            new SettingDefinition('checkouts.reminder_promo', 'string', null, ['max:40', 'alpha_dash'], group: 'checkouts'),

            new SettingDefinition('maintenance.enabled', 'boolean', false, nullable: false, group: 'maintenance'),
            new SettingDefinition('maintenance.message', 'localized', null, ['max:500'], group: 'maintenance'),

            // Online payments (Tuwaiq Pay), managed on the Integrations page, not the Settings page.
            new SettingDefinition('payments.enabled', 'boolean', false, nullable: false, group: 'payments'),
            // Which online payment takes payments (one at a time): Paymob, or Tuwaiq Pay kept for later.
            new SettingDefinition('payments.provider', 'choice', 'tuwaiqpay', nullable: false, group: 'payments', options: ['paymob', 'tuwaiqpay']),
            new SettingDefinition('paymob.enabled', 'boolean', false, nullable: false, group: 'payments'),
            new SettingDefinition('paymob.embedded', 'boolean', true, nullable: false, group: 'payments'),
            new SettingDefinition('paymob.apple_domain_file', 'string', '', ['max:20000'], nullable: false, group: 'payments'),
            new SettingDefinition('paymob.card_integration_id', 'string', '', ['max:20', 'regex:/^\d*$/'], nullable: false, group: 'payments'),
            new SettingDefinition('paymob.applepay_integration_id', 'string', '', ['max:20', 'regex:/^\d*$/'], nullable: false, group: 'payments'),
            // Tabby and Tamara (instalments, shop orders only): on or off and their account details; keys in Integrations.
            new SettingDefinition('tabby.enabled', 'boolean', false, nullable: false, group: 'payments'),
            new SettingDefinition('tabby.merchant_code', 'string', '', ['max:64', 'regex:/^[A-Za-z0-9_\-]*$/'], nullable: false, group: 'payments'),
            new SettingDefinition('tamara.enabled', 'boolean', false, nullable: false, group: 'payments'),
            new SettingDefinition('tamara.environment', 'choice', 'sandbox', nullable: false, group: 'payments', options: ['sandbox', 'production']),
            new SettingDefinition('payments.environment', 'choice', 'uat', nullable: false, group: 'payments', options: ['uat', 'production']),
            new SettingDefinition('payments.username_type', 'choice', 'MOBILE', nullable: false, group: 'payments', options: ['MOBILE', 'EMAIL']),
            new SettingDefinition('payments.methods', 'string', 'MADA,VISA,MASTER,APPLE_PAY,STC_PAY', ['max:100', 'regex:/^(VISA|MASTER|MADA|AMEX|STC_PAY|APPLE_PAY)(,(VISA|MASTER|MADA|AMEX|STC_PAY|APPLE_PAY))*$/'], nullable: false, group: 'payments'),
            new SettingDefinition('payments.bill_days', 'integer', 1, ['min:1', 'max:30'], nullable: false, group: 'payments'),
            new SettingDefinition('payments.include_vat', 'boolean', false, nullable: false, group: 'payments'),
            // Recurring payments: off until Tuwaiq Pay supports them; then members can turn on auto-renewal.
            new SettingDefinition('payments.recurring_enabled', 'boolean', false, nullable: false, group: 'payments'),
            new SettingDefinition('payments.renewal_days', 'integer', 7, ['min:1', 'max:30'], nullable: false, group: 'payments'),
            // Bank transfer and wallets (Admin → Billing → Payment accounts): the hours staff take to confirm a
            // receipt (told to members) and the days a member has to upload it before the payment lapses.
            new SettingDefinition('payments.review_hours', 'integer', 6, ['min:1', 'max:72'], nullable: false, group: 'payments'),
            new SettingDefinition('payments.transfer_days', 'integer', 3, ['min:1', 'max:14'], nullable: false, group: 'payments'),
            // The ways to pay switched on at checkout (App\Billing\Payments\PaymentMethods); the rest show as coming soon.
            new SettingDefinition('payments.methods_enabled', 'choices', ['bank_transfer', 'wallet_transfer'], nullable: false, group: 'payments',
                options: ['bank_transfer', 'wallet_transfer', 'mada', 'visa', 'mastercard', 'apple_pay', 'samsung_pay', 'google_pay', 'amex', 'maestro', 'tabby', 'tamara']),

            new SettingDefinition('appearance.default_locale', 'locale', config('saas.default_locale', 'en'), nullable: false, group: 'appearance'),
            new SettingDefinition('appearance.dark_mode', 'boolean', false, nullable: false, group: 'appearance'),
            new SettingDefinition('appearance.default_theme', 'choice', 'light', nullable: false, group: 'appearance', options: ['light', 'dark', 'system']),
        ] as $definition) {
            $this->definitions[$definition->key] = $definition;
        }
    }

    /**
     * @return array<string, SettingDefinition>
     */
    public function all(): array
    {
        return $this->definitions;
    }

    /**
     * @return array<string, array<string, SettingDefinition>> group => key => definition
     */
    public function grouped(): array
    {
        $grouped = array_fill_keys(self::GROUPS, []);

        foreach ($this->definitions as $key => $definition) {
            $grouped[$definition->group][$key] = $definition;
        }

        // Groups managed elsewhere (payments: the Integrations page) stay off the Settings page.
        return array_intersect_key($grouped, array_flip(self::GROUPS));
    }

    public function get(string $key): SettingDefinition
    {
        return $this->definitions[$key] ?? throw new InvalidArgumentException("Unknown setting [{$key}].");
    }

    public function has(string $key): bool
    {
        return isset($this->definitions[$key]);
    }
}
