<?php

namespace App\Store\Notifications;

use App\Notifications\EmailTemplates;
use App\Notifications\NotificationPresenter;
use App\Store\Orders\OrderMail;
use App\Store\Orders\OrderNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * An order email to a customer without an account: the same text and template as a member's
 * (Admin → Email templates), with a link to their order page that needs no sign-in.
 */
class GuestOrderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  array<string, scalar|null>  $params */
    public function __construct(
        public readonly string $type,
        public readonly array $params,
        public readonly string $url,
        public readonly string $customerName,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        $template = 'member.'.$this->type;

        return app(EmailTemplates::class)->enabled($template) || in_array($this->type, OrderNotifier::ALWAYS_EMAIL, true) ? ['mail'] : [];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $text = app(NotificationPresenter::class)->text($this->type, $this->params);
        $first = trim((string) strtok(trim($this->customerName), ' ')) ?: $this->customerName;

        $mail = app(EmailTemplates::class)->message('member.'.$this->type, [
            ...$this->params,
            'member' => $first,
            'title' => $text['title'],
            'body' => $text['body'],
        ], $this->url);

        // Guests have no notification settings to manage: that closing line is left out.
        $mail->outroLines = array_values(array_filter($mail->outroLines, fn ($line) => ! str_contains((string) $line, route('notifications.settings'))));

        return app(OrderMail::class)->append($mail, (int) ($this->params['order'] ?? 0), $this->type);
    }
}
