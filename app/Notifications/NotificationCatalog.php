<?php

namespace App\Notifications;

use App\Enums\Permission;
use App\Models\ChatContact;
use App\Models\Partner;
use App\Models\TelegramBot;
use App\Models\User;
use App\Notifications\Channels\TelegramChannel;
use App\Notifications\Channels\WhatsAppChannel;
use App\Services\Chats\ChatChannels;
use App\Settings\SettingsService;
use App\Support\SitePages;

/**
 * Every kind of notification, its icon, the channels it uses until the member chooses
 * (Account settings → Notifications), and its group. Staff alerts go to the roles chosen
 * in Admin → Staff alerts, with the default channels set there; the permission listed is
 * the one needed to open the page an alert links to. Security notices always go by email
 * too.
 */
final class NotificationCatalog
{
    /** type => [icon, in-app by default, email by default, group, permission for the linked page (staff alerts)] */
    public const TYPES = [
        'security' => ['shield-alert', true, true, 'security', null],
        'new_login' => ['log-in', true, true, 'security', null],
        'welcome' => ['party-popper', true, false, 'account', null],
        // Shop orders (App\Store\Orders\OrderNotifier): guests get the same emails without an account.
        'order_placed' => ['shopping-bag', true, true, 'orders', null],
        'order_paid' => ['badge-check', true, true, 'orders', null],
        'order_shipped' => ['truck', true, true, 'orders', null],
        'order_shipment' => ['package-search', true, true, 'orders', null],
        'order_delivered' => ['package-check', true, true, 'orders', null],
        'order_digital' => ['download', true, true, 'orders', null],
        'order_cancelled' => ['circle-x', true, true, 'orders', null],
        'order_refunded' => ['undo-2', true, true, 'orders', null],
        'order_message' => ['message-square-text', true, true, 'orders', null],
        'order_request_answered' => ['message-square-reply', true, true, 'orders', null],
        'cart_reminder' => ['shopping-cart', true, true, 'orders', null],
        'review_reply' => ['star', true, false, 'orders', null],
        'team_message' => ['mail', true, true, 'account', null],
        'plan_changed' => ['badge-dollar-sign', true, true, 'billing', null],
        'payment_received' => ['receipt', true, true, 'billing', null],
        'payment_rejected' => ['receipt', true, true, 'billing', null],
        'pack_received' => ['package-plus', true, true, 'billing', null],
        'uses_gifted' => ['gift', true, true, 'billing', null],
        'cancellation_answered' => ['circle-x', true, true, 'billing', null],
        'partner_status' => ['handshake', true, true, 'partners', null],
        'partner_commission' => ['coins', true, false, 'partners', null],
        'partner_payout' => ['banknote', true, true, 'partners', null],
        'renewal_invoice' => ['repeat', true, true, 'billing', null],
        'checkout_reminder' => ['shopping-cart', true, true, 'billing', null],
        'subscription_ending' => ['calendar-clock', true, true, 'billing', null],
        // Follow-ups (App\Notifications\FollowUps, Admin → Settings → Follow-ups).
        'follow_up_trial_ending' => ['hourglass', true, true, 'billing', null],
        'follow_up_trial_ended' => ['gift', true, true, 'billing', null],
        'follow_up_plan_ended' => ['rotate-ccw', true, true, 'billing', null],
        'follow_up_onboarding' => ['route', true, true, 'news', null],
        'follow_up_inactive' => ['hand-heart', false, true, 'news', null],
        'forum_reply' => ['message-square-reply', true, true, 'community', null],
        'forum_mention' => ['at-sign', true, true, 'community', null],
        'forum_answer' => ['badge-check', true, true, 'community', null],
        'forum_rating' => ['star', true, false, 'community', null],
        // Questions from the chats published in the forums (App\Services\Community\ChatQuestions).
        'forum_telegram_answered' => ['message-circle-question', true, false, 'community', null],
        'forum_telegram_unanswered' => ['message-circle-question', true, false, 'community', null],
        'profile_comment' => ['message-square-text', true, true, 'community', null],
        'announcement' => ['megaphone', true, true, 'news', null],
        'review_approved' => ['star', true, true, 'account', null],
        'staff_support_message' => ['life-buoy', true, true, 'staff', Permission::SupportAccess],
        'staff_forum_report' => ['flag', true, true, 'staff', Permission::ForumsModerate],
        'staff_new_member' => ['user-plus', true, false, 'staff', Permission::UsersView],
        'staff_new_subscription' => ['badge-dollar-sign', true, true, 'staff', Permission::BillingView],
        'staff_partner_application' => ['handshake', true, true, 'staff', Permission::BillingView],
        'staff_partner_payout_request' => ['banknote', true, true, 'staff', Permission::BillingView],
        'staff_payment_receipt' => ['file-search', true, true, 'staff', Permission::BillingView],
        'staff_cancellation_request' => ['circle-x', true, true, 'staff', Permission::BillingView],
        'staff_new_thread' => ['messages-square', true, false, 'staff', Permission::ForumsModerate],
        'staff_blog_comment' => ['message-circle', true, true, 'staff', Permission::BlogManage],
        'staff_extension_connected' => ['puzzle', true, false, 'staff', Permission::UsersActivity],
        'staff_email_failed' => ['mail-x', true, false, 'staff', Permission::EmailsView],
        'staff_health_failing' => ['heart-pulse', true, true, 'staff', Permission::HealthView],
        'staff_new_review' => ['star', true, true, 'staff', Permission::TestimonialsManage],
        'staff_chat_message' => ['messages-square', true, false, 'staff', Permission::ChatsInbox],
        'staff_knowledge_review' => ['brain', true, false, 'staff', Permission::KnowledgeManage],
        'staff_ai_question' => ['message-circle-question', true, false, 'staff', Permission::KnowledgeManage],
        'staff_ai_task' => ['cpu', true, false, 'staff', Permission::AiCostsView],
        'staff_payment_started' => ['credit-card', true, false, 'staff', Permission::BillingView],
        'staff_checkout_opened' => ['shopping-cart', true, false, 'staff', Permission::BillingView],
        'staff_promo_used' => ['ticket-percent', true, false, 'staff', Permission::BillingView],
        'staff_journey_completed' => ['route', true, false, 'staff', Permission::UsersLive],
        'staff_post_published' => ['newspaper', true, false, 'staff', Permission::BlogManage],
        'staff_forum_reply' => ['message-square-reply', true, false, 'staff', Permission::ForumsModerate],
        'staff_chat_started' => ['message-square-plus', true, false, 'staff', Permission::ChatsInbox],
        'staff_chat_linked' => ['link', true, false, 'staff', Permission::ChatsInbox],
        'staff_daily_report' => ['chart-column', true, false, 'staff', Permission::UsersLive],
        'staff_telegram_answered' => ['message-circle-question', true, false, 'staff', Permission::ForumsModerate],
        'staff_telegram_unanswered' => ['message-circle-question', true, false, 'staff', Permission::ForumsModerate],
        'staff_new_order' => ['shopping-bag', true, true, 'staff', Permission::StoreView],
        'staff_order_paid_late' => ['alarm-clock', true, true, 'staff', Permission::StoreView],
        'staff_manual_delivery' => ['hand', true, true, 'staff', Permission::OrdersManage],
        'staff_order_request' => ['undo-2', true, true, 'staff', Permission::OrdersManage],
        'staff_low_stock' => ['package-minus', true, true, 'staff', Permission::ProductsManage],
        'staff_product_review' => ['star', true, false, 'staff', Permission::ProductsManage],
    ];

    /** Groups in the order members see them (types of "account" are not shown: see ALWAYS_ON). */
    public const GROUPS = ['security', 'orders', 'billing', 'community', 'news', 'partners', 'account', 'staff'];

    /** Always on, on every channel, and not shown in the settings: the welcome and a review approved. */
    public const ALWAYS_ON = ['welcome', 'review_approved', 'team_message'];

    /** Shown only to members who applied to the partner program at least once (approved or not). */
    public const PARTNER_TYPES = ['partner_status', 'partner_commission', 'partner_payout'];

    /** Types whose email cannot be switched off. */
    public const ALWAYS_EMAIL = ['security'];

    /** Still emailed to members who get notifications on Telegram or WhatsApp: security, money and their plan. */
    public const ESSENTIAL_EMAIL = ['security', 'new_login', 'payment_received', 'payment_rejected', 'pack_received', 'renewal_invoice', 'subscription_ending', 'plan_changed', 'cancellation_answered', 'partner_payout', 'order_placed', 'order_paid', 'order_shipped', 'order_delivered', 'order_digital', 'order_cancelled', 'order_refunded', 'order_request_answered'];

    /**
     * Telegram or WhatsApp replaces email for this notification (Settings → General, on by
     * default): it goes on a chat channel, it is not essential and not a staff alert.
     *
     * @param  list<string>  $channels
     */
    public static function chatReplacesEmail(string $type, array $channels): bool
    {
        return in_array('mail', $channels, true)
            && (in_array(TelegramChannel::class, $channels, true) || in_array(WhatsAppChannel::class, $channels, true))
            && ! in_array($type, self::ESSENTIAL_EMAIL, true) && ! self::isStaffAlert($type)
            && (bool) app(SettingsService::class)->get('notifications.chat_first');
    }

    /** Telegram counts only once the member has linked their Telegram account (ADR-015). */
    public const CHANNELS = ['in_app', 'email', 'telegram', 'whatsapp'];

    public static function icon(string $type): string
    {
        return self::TYPES[$type][0] ?? 'bell';
    }

    public static function permission(string $type): ?Permission
    {
        return self::TYPES[$type][4] ?? null;
    }

    public static function isStaffAlert(string $type): bool
    {
        return (self::TYPES[$type][3] ?? null) === 'staff';
    }

    /**
     * Whether this person can receive the type: staff alerts go to the roles chosen for them.
     */
    public static function receives(User $user, string $type): bool
    {
        if (! isset(self::TYPES[$type])) {
            return false;
        }

        return ! self::isStaffAlert($type) || app(StaffAlertSettings::class)->receives($user, $type);
    }

    /**
     * The types this person can receive, by group.
     *
     * @return array<string, list<string>>
     */
    public static function grouped(User $user): array
    {
        $groups = [];
        $partner = Partner::query()->where('user_id', $user->id)->exists();
        $community = app(SitePages::class)->communityOn();
        foreach (array_keys(self::TYPES) as $type) {
            if (in_array($type, self::ALWAYS_ON, true) || (! $partner && in_array($type, self::PARTNER_TYPES, true))) {
                continue;
            }
            if (! $community && self::TYPES[$type][3] === 'community') {
                continue;
            }
            if (self::receives($user, $type)) {
                $groups[self::TYPES[$type][3]][] = $type;
            }
        }

        return array_filter(array_merge(array_fill_keys(self::GROUPS, []), $groups));
    }

    /**
     * The member's choices merged over the defaults.
     *
     * @return array<string, array{in_app: bool, email: bool, telegram: bool}>
     */
    public static function preferences(User $user): array
    {
        $saved = $user->notification_preferences ?? [];
        $preferences = [];

        $staff = app(StaffAlertSettings::class);

        foreach (self::TYPES as $type => [, $inApp, $email]) {
            // On Telegram, by default, what comes by email by default.
            $telegram = $email;
            // Staff alerts start from the channels set in Admin → Staff alerts.
            if (self::isStaffAlert($type)) {
                ['in_app' => $inApp, 'email' => $email, 'telegram' => $telegram] = $staff->for($type);
            }

            // Not a choice: on, everywhere the member can be reached.
            if (in_array($type, self::ALWAYS_ON, true)) {
                $preferences[$type] = ['in_app' => true, 'email' => true, 'telegram' => true, 'whatsapp' => true];

                continue;
            }

            $preferences[$type] = [
                'in_app' => (bool) ($saved[$type]['in_app'] ?? $inApp),
                'email' => in_array($type, self::ALWAYS_EMAIL, true) || (bool) ($saved[$type]['email'] ?? $email),
                'telegram' => (bool) ($saved[$type]['telegram'] ?? $telegram),
                'whatsapp' => (bool) ($saved[$type]['whatsapp'] ?? $email),
            ];
        }

        return $preferences;
    }

    /**
     * Laravel channels for this member and type.
     *
     * @return list<string>
     */
    public static function channels(User $user, string $type): array
    {
        if (! self::receives($user, $type)) {
            return [];
        }

        $preference = self::preferences($user)[$type] ?? ['in_app' => true, 'email' => false, 'telegram' => false, 'whatsapp' => false];

        return array_values(array_filter([
            $preference['in_app'] ? 'database' : null,
            $preference['email'] ? 'mail' : null,
            $preference['telegram'] && self::onTelegram($user, $type) ? TelegramChannel::class : null,
            $preference['whatsapp'] && self::onWhatsApp($user) ? WhatsAppChannel::class : null,
        ]));
    }

    /**
     * The channels the member can choose on now: the site and email always; Telegram and
     * WhatsApp once linked and their notifications are on. Choices for the others are kept.
     *
     * @return list<string>
     */
    public static function shownChannels(User $user): array
    {
        return array_values(array_filter(self::CHANNELS, fn (string $channel) => match ($channel) {
            'telegram' => self::onTelegram($user) || ($user->can('admin.access') && self::onTelegram($user, 'staff')),
            'whatsapp' => self::onWhatsApp($user),
            default => true,
        }));
    }

    /**
     * Linked to WhatsApp, with WhatsApp notifications on and their approved template set
     * (paid messages: off until YCloud allows them).
     */
    public static function onWhatsApp(User $user): bool
    {
        $channels = app(ChatChannels::class);

        return $channels->on(ChatContact::WHATSAPP, 'notifications') && $channels->value(ChatContact::WHATSAPP, 'template') !== ''
            && ChatContact::query()->where('channel', ChatContact::WHATSAPP)->reachable()->where('user_id', $user->id)->exists();
    }

    /**
     * Linked to Telegram through the bot this type comes from, which they have not stopped: the bot
     * chosen for staff alerts for those (type "staff" or a staff alert), else the members bot.
     */
    public static function onTelegram(User $user, ?string $type = null): bool
    {
        $bot = self::telegramBot($type);

        return $bot !== null && app(ChatChannels::class)->on(ChatContact::TELEGRAM, 'notifications')
            && ChatContact::query()->onTelegram($bot)->reachable()->where('user_id', $user->id)->exists();
    }

    /** The bot a type of notification comes from. */
    public static function telegramBot(?string $type): ?TelegramBot
    {
        return $type !== null && ($type === 'staff' || self::isStaffAlert($type)) ? TelegramBot::forStaff() : TelegramBot::forMembers();
    }
}
