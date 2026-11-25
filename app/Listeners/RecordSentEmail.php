<?php

namespace App\Listeners;

use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Logs every email the site sends. With Resend, the message id is Resend's email id, so
 * the delivery webhook can find the row later. Logging never stops an email.
 */
class RecordSentEmail
{
    public function handle(MessageSent $event): void
    {
        try {
            $message = $event->message;
            $recipients = $message instanceof Email
                ? array_map(fn (Address $address) => $address->getAddress(), [...$message->getTo(), ...$message->getCc(), ...$message->getBcc()])
                : [];
            $kind = $event->data['__laravel_notification'] ?? $event->data['__laravel_mailable'] ?? null;

            EmailLog::query()->create([
                'provider_id' => $event->sent->getMessageId() ?: null,
                'mailer' => (string) ($event->data['mailer'] ?? config('mail.default')),
                'user_id' => $recipients === [] ? null : User::query()->whereIn('email', $recipients)->value('id'),
                'to' => implode(', ', $recipients),
                'subject' => $message instanceof Email ? mb_substr((string) $message->getSubject(), 0, 255) : null,
                'kind' => $kind ? class_basename($kind) : null,
                'status' => EmailLog::SENT,
                'events' => [],
                'sent_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            Log::warning('email_log.record_failed', ['message' => $exception->getMessage()]);
        }
    }
}
