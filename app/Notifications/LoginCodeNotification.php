<?php

namespace App\Notifications;

use App\Branding\Branding;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The code for signing in by email (App\Services\Auth\LoginCodes), sent through the queue like the
 * site's other emails and written in the language the visitor was using.
 */
class LoginCodeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $code)
    {
        $this->locale = app()->getLocale();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $brand = app(Branding::class)->name();

        return (new MailMessage)
            ->subject(__('auth.code_login.mail.subject', ['code' => $this->code, 'brand' => $brand]))
            ->greeting(__('auth.code_login.mail.greeting'))
            ->line(__('auth.code_login.mail.line', ['brand' => $brand]))
            ->line($this->code)
            ->line(__('auth.code_login.mail.expires', ['minutes' => (int) config('saas.login_codes.minutes')]))
            ->line(__('auth.code_login.mail.ignore'));
    }
}
