<?php

namespace App\Notifications;

use App\Localization\LocalizedUrls;
use App\Models\User;
use App\Store\Orders\OrderMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * One member notification: a type from NotificationCatalog, the values its text needs,
 * and where it leads. Text is never stored: it is written from translation keys in the
 * reader's language when shown (NotificationPresenter) or emailed.
 */
class MemberNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, scalar|null>  $params
     */
    public function __construct(
        public readonly string $type,
        public readonly array $params = [],
        public readonly ?string $url = null,
        public readonly bool $forceEmail = false,
        public readonly bool $allowEmail = true,
    ) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        $channels = NotificationCatalog::channels($notifiable, $this->type);

        // Switched off under Email templates (never security notices).
        if (! $this->allowEmail || ! app(EmailTemplates::class)->enabled('member.'.$this->type)) {
            $channels = array_values(array_diff($channels, ['mail']));
        }

        // Members who get notifications on Telegram or WhatsApp get them there, not also by email,
        // except essentials (security, payments, refunds): Settings → General.
        if (NotificationCatalog::chatReplacesEmail($this->type, $channels)) {
            $channels = array_values(array_diff($channels, ['mail']));
        }

        if ($this->forceEmail && ! in_array('mail', $channels, true)) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    /**
     * @return array{type: string, params: array<string, scalar|null>, url: string|null}
     */
    public function toArray(User $notifiable): array
    {
        return ['type' => $this->type, 'params' => $this->params, 'url' => $this->url];
    }

    /**
     * The notification on Telegram, in the current language (the one the bot speaks to the member).
     *
     * @return array{text: string, button: string|null, url: string|null}
     */
    public function toTelegram(User $notifiable): array
    {
        $text = app(NotificationPresenter::class)->text($this->type, $this->params);

        return [
            'text' => '<b>'.e($text['title']).'</b>'.(filled($text['body']) ? "\n\n".e($text['body']) : ''),
            'button' => __('telegram.bot.buttons.open'),
            'url' => $this->url ? app(LocalizedUrls::class)->for($this->url, app()->getLocale()) : null,
        ];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $text = app(NotificationPresenter::class)->text($this->type, $this->params);

        $mail = app(EmailTemplates::class)->message('member.'.$this->type, [
            ...$this->params,
            'member' => $notifiable->firstName(),
            'title' => $text['title'],
            'body' => $text['body'],
        ], $this->url);

        // An order email: what was bought, the amounts, and any delivery or tracking.
        if (str_starts_with($this->type, 'order_') && isset($this->params['order'])) {
            app(OrderMail::class)->append($mail, (int) $this->params['order'], $this->type);
        }

        // News emails: one click to leave the newsletter, or the settings for every other email.
        if ($this->type === 'announcement') {
            $subscription = $notifiable->newsletterSubscription;
            $mail->line(new HtmlString('<small>'.e(__('ui.mail.member_news_note')).' <a href="'.e(route('notifications.settings')).'">'.e(__('ui.account_nav.notification_settings')).'</a>'
                .($subscription?->isActive() ? ' · <a href="'.e($subscription->unsubscribeUrl()).'">'.e(__('ui.mail.unsubscribe')).'</a>' : '').'</small>'));
        }

        return $mail;
    }
}
