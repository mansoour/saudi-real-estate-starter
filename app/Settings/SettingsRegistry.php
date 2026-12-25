<?php

namespace App\Settings;

use App\Branding\Footer;
use App\Services\Live\LiveActivity;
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
    public const GROUPS = ['general', 'contact', 'search', 'appearance', 'security', 'maintenance', 'follow_ups', 'blog', 'engagement', 'storage', 'live_cards', 'partners', 'staff_alerts', 'telegram_posts'];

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
            new SettingDefinition('security.referral_options', 'choices', ['social_media', 'search', 'friend', 'listing_site', 'property_sign', 'ads', 'other'], nullable: false, group: 'security', options: ['social_media', 'search', 'friend', 'listing_site', 'property_sign', 'work', 'ads', 'other']),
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

            // The contact page's details: each shows only when filled in. The office's own number and email by default.
            new SettingDefinition('contact.email', 'email', config('saas.support_email'), ['max:255'], group: 'contact'),
            new SettingDefinition('contact.phone', 'string', '0509492070', ['max:30', 'regex:/^\+?[0-9 ()-]{6,30}$/'], group: 'contact'),
            new SettingDefinition('contact.whatsapp', 'string', '966509492070', ['max:20', 'regex:/^\+?[1-9][0-9]{7,14}$/'], group: 'contact'),
            // The REGA brokerage (FAL) licence number, shown in the footer, About, Contact and on every property.
            new SettingDefinition('contact.fal_licence', 'string', null, ['max:20', 'regex:/^[0-9]{6,15}$/'], group: 'contact'),
            // How the site appears in search results (App\Branding\SearchAppearance); empty: the brand name and built-in text.
            new SettingDefinition('search.site_name', 'localized', null, ['max:60'], group: 'search'),
            new SettingDefinition('search.alternate_name', 'localized', null, ['max:60'], group: 'search'),
            new SettingDefinition('search.home_title', 'localized', null, ['max:60'], group: 'search'),
            new SettingDefinition('search.home_description', 'localized', null, ['max:160'], group: 'search'),
            new SettingDefinition('contact.address', 'localized', null, ['max:300'], group: 'contact'),
            new SettingDefinition('contact.hours', 'localized', ['en' => 'Sunday to Thursday, 9 am – 5 pm', 'ar' => 'من الأحد إلى الخميس، 9 صباحًا – 5 مساءً'], ['max:200'], group: 'contact'),
            new SettingDefinition('contact.map_url', 'url', null, ['max:500'], group: 'contact'),

            // Follow-up emails (App\Notifications\FollowUps): each on or off, with its timing.
            new SettingDefinition('follow_ups.verify_email', 'boolean', true, nullable: false, group: 'follow_ups'),
            new SettingDefinition('follow_ups.verify_email_first_hours', 'integer', 24, ['min:1', 'max:168'], nullable: false, group: 'follow_ups'),
            new SettingDefinition('follow_ups.verify_email_between_hours', 'integer', 48, ['min:1', 'max:336'], nullable: false, group: 'follow_ups'),
            new SettingDefinition('follow_ups.verify_email_count', 'integer', 2, ['min:1', 'max:5'], nullable: false, group: 'follow_ups'),
            new SettingDefinition('follow_ups.inactive', 'boolean', false, nullable: false, group: 'follow_ups'),
            new SettingDefinition('follow_ups.inactive_after_days', 'integer', 30, ['min:7', 'max:365'], nullable: false, group: 'follow_ups'),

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
            // Live activity cards: their own admin page (Communication → Live cards).
            new SettingDefinition('engagement.activity_cards', 'boolean', true, nullable: false, group: 'live_cards'),
            new SettingDefinition('engagement.activity_types', 'choices', LiveActivity::TYPES, nullable: false, group: 'live_cards', options: LiveActivity::TYPES),
            new SettingDefinition('engagement.activity_samples', 'boolean', true, nullable: false, group: 'live_cards'),
            new SettingDefinition('engagement.activity_sample_minutes', 'integer', 4, ['min:1', 'max:240'], nullable: false, group: 'live_cards'),
            new SettingDefinition('engagement.activity_audience', 'choice', 'all', nullable: false, group: 'live_cards', options: ['all', 'guests', 'members']),
            new SettingDefinition('engagement.activity_pages', 'choices', ['home', 'website', 'blog', 'app'], nullable: false, group: 'live_cards', options: ['home', 'website', 'blog', 'app']),
            new SettingDefinition('engagement.activity_seconds', 'integer', 4, ['min:2', 'max:10'], nullable: false, group: 'live_cards'),
            // A visitor's first live card: one card this many minutes after their first page on the site, once;
            // after it, the cards follow the usual timing (resources/views/components/activity-cards.blade.php).
            new SettingDefinition('engagement.first_card', 'boolean', true, nullable: false, group: 'live_cards'),
            new SettingDefinition('engagement.first_card_minutes', 'integer', 2, ['min:0', 'max:60'], nullable: false, group: 'live_cards'),
            new SettingDefinition('engagement.activity_check_seconds', 'integer', 10, ['min:10', 'max:120'], nullable: false, group: 'live_cards'),
            new SettingDefinition('engagement.whatsapp_enabled', 'boolean', true, nullable: false, group: 'engagement'),
            new SettingDefinition('engagement.whatsapp_number', 'string', '966509492070', ['max:20', 'regex:/^\+?[1-9][0-9]{7,14}$/'], group: 'engagement'),
            // The pages it shows on: the verification seal's pages, plus the app for signed-in members.
            new SettingDefinition('engagement.whatsapp_pages', 'choices', ['home', 'about', 'legal', 'help', 'contact', 'reviews', 'newsletter', 'start'], nullable: false, group: 'engagement', options: [...Footer::SEAL_PAGES, 'app']),
            new SettingDefinition('engagement.whatsapp_message', 'localized', ['en' => 'Hi, I\'d like to ask about', 'ar' => 'مرحبًا، أرغب في السؤال عن'], ['max:200'], group: 'engagement'),
            new SettingDefinition('engagement.testimonials', 'boolean', true, nullable: false, group: 'engagement'),

            // The partner program: its own admin page (Billing → Partners).
            new SettingDefinition('partners.open', 'boolean', true, nullable: false, group: 'partners'),
            new SettingDefinition('partners.default_percent', 'integer', 20, ['min:1', 'max:90'], nullable: false, group: 'partners'),
            new SettingDefinition('partners.hold_days', 'integer', 14, ['min:0', 'max:90'], nullable: false, group: 'partners'),
            new SettingDefinition('partners.min_payout', 'integer', 100, ['min:0', 'max:100000'], nullable: false, group: 'partners'),
            new SettingDefinition('partners.payout_days', 'integer', 7, ['min:1', 'max:60'], nullable: false, group: 'partners'),

            // Marketing tags (App\Support\Tracking): each on once its id is entered; they load only after "Accept all".
            new SettingDefinition('tracking.ga4_id', 'string', '', ['max:20', 'regex:/^(G-[A-Z0-9]{4,16})?$/'], nullable: false, group: 'tracking'),
            new SettingDefinition('tracking.meta_pixel_id', 'string', '', ['max:20', 'regex:/^\d{0,20}$/'], nullable: false, group: 'tracking'),
            new SettingDefinition('tracking.tiktok_pixel_id', 'string', '', ['max:30', 'regex:/^[A-Z0-9]{0,30}$/'], nullable: false, group: 'tracking'),
            new SettingDefinition('tracking.snap_pixel_id', 'string', '', ['max:36', 'regex:/^([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})?$/'], nullable: false, group: 'tracking'),

            // Minutes between two posts in the same Telegram channel or group (0: each at once), on Telegram → Posts.
            new SettingDefinition('telegram.post_interval_minutes', 'integer', 30, ['min:0', 'max:1440'], nullable: false, group: 'telegram_posts'),

            // The Telegram bot staff alerts come from (a bot id; empty: the members bot), on Admin → Staff alerts.
            new SettingDefinition('staff_alerts.telegram_bot', 'integer', null, ['min:1'], group: 'staff_alerts'),

            // Tabby and Tamara, set on the Integrations page (the group "payments" stays off the Settings page).
            new SettingDefinition('tabby.enabled', 'boolean', false, nullable: false, group: 'payments'),
            new SettingDefinition('tabby.merchant_code', 'string', '', ['max:64', 'regex:/^[A-Za-z0-9_\-]*$/'], nullable: false, group: 'payments'),
            new SettingDefinition('tabby.public_key', 'string', '', ['max:255', 'regex:/^(pk_[A-Za-z0-9_\-]+)?$/'], nullable: false, group: 'payments'),
            new SettingDefinition('tamara.enabled', 'boolean', false, nullable: false, group: 'payments'),
            new SettingDefinition('tamara.environment', 'choice', 'sandbox', nullable: false, group: 'payments', options: ['sandbox', 'production']),
            new SettingDefinition('tamara.public_key', 'string', '', ['max:255', 'regex:/^[A-Za-z0-9_\-]*$/'], nullable: false, group: 'payments'),

            new SettingDefinition('maintenance.enabled', 'boolean', false, nullable: false, group: 'maintenance'),
            new SettingDefinition('maintenance.message', 'localized', null, ['max:500'], group: 'maintenance'),

            new SettingDefinition('appearance.default_locale', 'locale', config('saas.default_locale', 'en'), nullable: false, group: 'appearance'),
            // The bar offering the visitor's browser language (Arabic or English) at the top of the page.
            new SettingDefinition('appearance.suggest_language', 'boolean', true, nullable: false, group: 'appearance'),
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
