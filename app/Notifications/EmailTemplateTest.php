<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One email template sent to the staff member editing it (Admin → Email templates →
 * Send me a test), exactly as members get it, with example values. Sent at once, not queued,
 * so the admin sees whether it went.
 */
class EmailTemplateTest extends Notification
{
    public function __construct(public readonly MailMessage $message) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->message;
    }
}
