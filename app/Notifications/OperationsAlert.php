<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Emailed to OPS_ALERT_EMAIL when health checks fail. Sent immediately (not queued):
 * a stuck queue must not delay its own alert.
 */
class OperationsAlert extends Notification
{
    /**
     * @param  list<array{check: string, status: string, message: string, params: array<string, scalar>}>  $failures
     */
    public function __construct(public readonly array $failures) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->error()
            ->subject(__('admin.health.alert.subject', ['app' => config('app.name'), 'count' => count($this->failures)]))
            ->line(__('admin.health.alert.intro'));

        foreach ($this->failures as $failure) {
            $mail->line('• '.__("admin.health.checks.{$failure['check']}").': '.__("admin.health.messages.{$failure['check']}.{$failure['message']}", $failure['params']));
        }

        return $mail->action(__('admin.health.alert.open'), route('admin.health.index'));
    }
}
