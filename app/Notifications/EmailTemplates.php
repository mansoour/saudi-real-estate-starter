<?php

namespace App\Notifications;

use App\Branding\Branding;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\HtmlString;

/**
 * Every email the site sends to members, with its built-in wording and the changes made
 * in administration (Email templates). A changed part replaces the built-in one in that
 * language; placeholders like {member} or {thread} are filled when the email is sent.
 * Overrides are cached as a plain array.
 */
class EmailTemplates
{
    private const CACHE_KEY = 'saas.email_templates.v1';

    public const PARTS = ['subject', 'greeting', 'intro', 'action', 'outro'];

    /**
     * key => [group, placeholders, can be switched off]
     */
    public const TEMPLATES = [
        'verify_email' => ['account', ['member', 'minutes'], false],
        'reset_password' => ['account', ['member', 'minutes'], false],
        'member.welcome' => ['account', ['member', 'title', 'body'], true],
        'member.new_login' => ['security', ['member', 'device', 'ip', 'time'], true],
        'member.plan_changed' => ['account', ['member', 'plan'], true],
        'member.payment_received' => ['account', ['member', 'plan', 'amount', 'until'], true],
        'member.order_placed' => ['store', ['member', 'number', 'total', 'method'], true],
        'member.order_paid' => ['store', ['member', 'number', 'total'], true],
        'member.order_shipped' => ['store', ['member', 'number', 'carrier', 'tracking'], true],
        'member.order_shipment' => ['store', ['member', 'number', 'status'], true],
        'member.order_delivered' => ['store', ['member', 'number'], true],
        'member.order_digital' => ['store', ['member', 'number'], true],
        'member.order_cancelled' => ['store', ['member', 'number', 'reason'], true],
        'member.order_refunded' => ['store', ['member', 'number', 'amount'], true],
        'member.order_message' => ['store', ['member', 'number', 'message'], true],
        'member.order_request_answered' => ['store', ['member', 'number', 'type', 'answer', 'note'], true],
        'member.cart_reminder' => ['store', ['member', 'count'], true],
        'member.review_reply' => ['store', ['member', 'product'], true],
        'member.renewal_invoice' => ['account', ['member', 'plan', 'amount', 'date'], true],
        'member.checkout_reminder' => ['account', ['member', 'plan', 'period', 'offer'], true],
        'member.subscription_ending' => ['account', ['member', 'plan', 'date'], true],
        'member.follow_up_trial_ending' => ['account', ['member', 'plan', 'date'], true],
        'member.follow_up_trial_ended' => ['account', ['member', 'plan'], true],
        'member.follow_up_plan_ended' => ['account', ['member', 'plan'], true],
        'member.follow_up_onboarding' => ['account', ['member'], true],
        'member.follow_up_inactive' => ['account', ['member'], true],
        'member.forum_reply' => ['community', ['member', 'name', 'thread', 'excerpt'], true],
        'member.forum_mention' => ['community', ['member', 'name', 'thread', 'excerpt'], true],
        'member.forum_answer' => ['community', ['member', 'name', 'thread'], true],
        'member.forum_rating' => ['community', ['member', 'name', 'thread'], true],
        'member.forum_telegram_answered' => ['community', ['member', 'thread'], true],
        'member.forum_telegram_unanswered' => ['community', ['member', 'thread'], true],
        'member.profile_comment' => ['community', ['member', 'name', 'excerpt'], true],
        'member.announcement' => ['news', ['member', 'title', 'body'], true],
        'member.review_approved' => ['account', ['member', 'title', 'body'], true],
        'member.security' => ['security', ['member', 'title', 'body'], false],
        'member.staff_support_message' => ['staff', ['member', 'name', 'topic'], true],
        'member.staff_forum_report' => ['staff', ['member', 'reason', 'thread'], true],
        'member.staff_new_member' => ['staff', ['member', 'name', 'email', 'method'], true],
        'member.staff_new_subscription' => ['staff', ['member', 'name', 'plan'], true],
        'member.staff_new_thread' => ['staff', ['member', 'name', 'thread'], true],
        'member.staff_blog_comment' => ['staff', ['member', 'name', 'post', 'excerpt'], true],
        'member.staff_extension_connected' => ['staff', ['member', 'name'], true],
        'member.staff_email_failed' => ['staff', ['member', 'email', 'email_status'], true],
        'member.staff_health_failing' => ['staff', ['member', 'count', 'checks'], true],
        'member.staff_new_review' => ['staff', ['member', 'name', 'rating'], true],
        'member.staff_ai_question' => ['staff', ['member', 'question', 'channel'], true],
        'member.staff_ai_task' => ['staff', ['member', 'feature', 'model', 'tokens', 'cost', 'name'], true],
        'member.staff_payment_started' => ['staff', ['member', 'name', 'item', 'amount', 'method'], true],
        'member.staff_checkout_opened' => ['staff', ['member', 'name', 'plan', 'period'], true],
        'member.staff_promo_used' => ['staff', ['member', 'code', 'name', 'amount'], true],
        'member.staff_journey_completed' => ['staff', ['member', 'name'], true],
        'member.staff_post_published' => ['staff', ['member', 'post'], true],
        'member.staff_forum_reply' => ['staff', ['member', 'name', 'thread', 'excerpt'], true],
        'member.staff_telegram_answered' => ['staff', ['member', 'thread'], true],
        'member.staff_telegram_unanswered' => ['staff', ['member', 'thread'], true],
        'member.staff_new_order' => ['staff', ['member', 'number', 'name', 'total'], true],
        'member.staff_order_paid_late' => ['staff', ['member', 'number', 'name', 'total'], true],
        'member.staff_manual_delivery' => ['staff', ['member', 'number', 'items'], true],
        'member.staff_order_request' => ['staff', ['member', 'number', 'name', 'type'], true],
        'member.staff_low_stock' => ['staff', ['member', 'product', 'count'], true],
        'member.staff_product_review' => ['staff', ['member', 'product', 'name', 'rating'], true],
        'member.staff_chat_started' => ['staff', ['member', 'name', 'channel'], true],
        'member.staff_chat_linked' => ['staff', ['member', 'name', 'channel', 'contact'], true],
        'member.staff_daily_report' => ['staff', ['member', 'date', 'visits', 'visitors', 'views', 'members', 'checkouts', 'paid', 'payments', 'amount', 'ai_calls', 'ai_cost'], true],
    ];

    /** Example values for previews. */
    public const SAMPLES = [
        'member' => 'Sara', 'minutes' => 60, 'name' => 'Omar', 'thread' => 'Which plan suits a small team?',
        'excerpt' => 'We started on the free plan and moved up once we needed more tasks…', 'label' => 'Due date',
        'days' => 7, 'date' => '2026-11-01', 'title' => 'New features this month', 'body' => 'Here is what changed in the app this week.',
        'device' => 'Chrome · Windows', 'ip' => '203.0.113.7', 'time' => '2026-10-11 09:30', 'plan' => 'Pro',
        'reason' => 'spam', 'topic' => 'account', 'email' => 'member@example.test', 'email_status' => 'bounced', 'count' => 1, 'checks' => 'queue',
        'post' => 'Getting started in five minutes',
        'number' => '1042', 'total' => 'SAR 249', 'method' => 'Card', 'carrier' => 'Fictional Express', 'tracking' => 'FX123456789',
        'status' => 'Out for delivery', 'amount' => 'SAR 99', 'message' => 'Your order is being packed today.', 'product' => 'Canvas tote bag', 'items' => 'Gift card', 'type' => 'Return', 'answer' => 'approved', 'note' => '', 'rating' => 5,
    ];

    /** The same examples in Arabic, for Arabic previews. */
    public const SAMPLES_AR = [
        'member' => 'سارة', 'name' => 'عمر', 'thread' => 'أي خطة تناسب فريقًا صغيرًا؟',
        'excerpt' => 'بدأنا بالخطة المجانية ثم ترقّينا عندما احتجنا إلى مهام أكثر…', 'label' => 'تاريخ الاستحقاق',
        'title' => 'مزايا جديدة هذا الشهر', 'body' => 'إليك ما تغيّر في التطبيق هذا الأسبوع.',
        'device' => 'Chrome · Windows', 'plan' => 'برو',
        'reason' => 'رسائل مزعجة', 'topic' => 'الحساب', 'post' => 'ابدأ في خمس دقائق',
    ];

    /**
     * Example values in the given language (Arabic where it has its own, else English).
     *
     * @return array<string, scalar>
     */
    public static function samples(string $locale): array
    {
        return $locale === 'ar' ? [...self::SAMPLES, ...self::SAMPLES_AR] : self::SAMPLES;
    }

    /**
     * @return array<string, array{content: array<string, array<string, string>>, is_enabled: bool}>
     */
    public function overrides(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => DB::table('email_templates')->get()
            ->mapWithKeys(fn ($row) => [$row->key => ['content' => json_decode((string) $row->content, true) ?: [], 'is_enabled' => (bool) $row->is_enabled]])
            ->all());
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function enabled(string $key): bool
    {
        return ! (self::TEMPLATES[$key][2] ?? false) || ($this->overrides()[$key]['is_enabled'] ?? true);
    }

    /**
     * A template's name (or hint) for staff: its own under Email templates, else the name members and
     * staff see for that kind of notification (notification settings), so none shows a raw key.
     */
    public function label(string $key, string $part = 'label'): string
    {
        $own = 'admin.email_templates.names.'.str_replace('.', '_', $key).'.'.$part;
        $type = str_starts_with($key, 'member.') ? substr($key, 7) : $key;

        return Lang::has($own) ? (string) __($own) : (string) __('notifications.preferences.types.'.$type.'.'.$part);
    }

    /**
     * Built-in wording in the current language.
     *
     * @param  array<string, scalar|null>  $params
     * @return array<string, string|null>
     */
    public function defaults(string $key, array $params): array
    {
        if ($key === 'verify_email') {
            return [
                'subject' => Lang::get('Verify Email Address'),
                'greeting' => __('notifications.mail.greeting', ['name' => $params['member'] ?? '']),
                'intro' => Lang::get('Please click the button below to verify your email address.'),
                'action' => Lang::get('Verify Email Address'),
                'outro' => Lang::get('If you did not create an account, no further action is required.'),
            ];
        }

        if ($key === 'reset_password') {
            return [
                'subject' => Lang::get('Reset Password Notification'),
                'greeting' => __('notifications.mail.greeting', ['name' => $params['member'] ?? '']),
                'intro' => Lang::get('You are receiving this email because we received a password reset request for your account.'),
                'action' => Lang::get('Reset Password'),
                'outro' => Lang::get('This password reset link will expire in :count minutes.', ['count' => $params['minutes'] ?? 60])
                    ."\n".Lang::get('If you did not request a password reset, no further action is required.'),
            ];
        }

        return [
            'subject' => (string) ($params['title'] ?? ''),
            'greeting' => __('notifications.mail.greeting', ['name' => $params['member'] ?? '']),
            'intro' => (string) ($params['body'] ?? ''),
            'action' => __('notifications.mail.open'),
            'outro' => __('notifications.mail.manage', ['url' => route('notifications.settings')]),
        ];
    }

    /**
     * The email in the current language: the admin's wording where set, else built-in.
     *
     * @param  array<string, scalar|null>  $params
     */
    public function message(string $key, array $params, ?string $url): MailMessage
    {
        $parts = $this->parts($key, $params);
        $mail = (new MailMessage)->subject($parts['subject'] ?? '')->greeting($parts['greeting'] ?? '')
            // "Regards," and the site's name in the email's language (Laravel's default is the English app name).
            ->salutation(new HtmlString(e(Lang::get('Regards,')).'<br>'.e(app(Branding::class)->name())));

        // "u": without it \R also matches the byte 0x85, which is half of Arabic letters such as "م".
        foreach (preg_split('/\R{2,}/u', trim((string) $parts['intro'])) ?: [] as $paragraph) {
            $mail->line($paragraph);
        }

        if ($url && filled($parts['action'])) {
            $mail->action((string) $parts['action'], $url);
        }

        foreach (preg_split('/\R/u', trim((string) $parts['outro'])) ?: [] as $line) {
            if ($line !== '') {
                $mail->line($line);
            }
        }

        return $mail;
    }

    /**
     * @param  array<string, scalar|null>  $params
     * @return array<string, string|null>
     */
    public function parts(string $key, array $params): array
    {
        $defaults = $this->defaults($key, $params);
        $custom = $this->overrides()[$key]['content'][app()->getLocale()] ?? [];
        $replacements = collect($params)->mapWithKeys(fn ($value, $name) => ['{'.$name.'}' => (string) $value])->all();

        $parts = [];

        foreach (self::PARTS as $part) {
            $parts[$part] = filled($custom[$part] ?? null) ? strtr((string) $custom[$part], $replacements) : $defaults[$part];
        }

        return $parts;
    }
}
