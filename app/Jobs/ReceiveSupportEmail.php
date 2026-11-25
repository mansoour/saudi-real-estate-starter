<?php

namespace App\Jobs;

use App\Models\SupportAttachment;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Notifications\StaffAlerts;
use App\Services\Inbox\Inbox;
use App\Services\Inbox\ResendReceiving;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * An email received through Resend: fetched in full, then added to its conversation. The thread is found
 * by, in order: the reply token in the address it was sent to ("support+token@…"), the Message-IDs it
 * answers, a "[#1234]" reference from the same person, or an open conversation from the same address in
 * the last 30 days; otherwise it starts one. Auto-replies, bounces and our own mail are ignored, and a
 * new conversation from mail that failed SPF/DKIM/DMARC is marked as possible spam.
 */
class ReceiveSupportEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public string $emailId) {}

    public function handle(ResendReceiving $resend, Inbox $inbox): void
    {
        if (SupportMessage::query()->where('resend_id', $this->emailId)->exists()) {
            return;
        }

        $email = $resend->email($this->emailId);
        [$fromEmail, $fromName] = $this->address((string) ($email['from'] ?? ''));
        $headers = array_change_key_case((array) ($email['headers'] ?? []));
        // Kept as written: the reply token in "support+token@…" is case-sensitive.
        $recipients = array_map(fn ($to) => trim(preg_replace('/^.*<([^>]+)>.*$/', '$1', (string) $to) ?? ''), [...(array) ($email['to'] ?? []), ...(array) ($email['cc'] ?? [])]);

        // Mail for another site on the same Resend account: its webhook hears every domain's received
        // mail, so only mail sent (to, cc or bcc) to this site's own support domain is filed here.
        $domain = '@'.mb_strtolower(Str::after($inbox->address(), '@'));
        $sentTo = [...$recipients, ...array_map(fn ($to) => trim(preg_replace('/^.*<([^>]+)>.*$/', '$1', (string) $to) ?? ''), (array) ($email['bcc'] ?? []))];
        if (! collect($sentTo)->contains(fn (string $to) => str_ends_with(mb_strtolower($to), $domain))) {
            Log::info('support.inbound_other_domain', ['email_id' => $this->emailId, 'to' => array_values(array_unique(array_map(fn (string $to) => Str::after($to, '@'), $sentTo)))]);

            return;
        }

        if ($fromEmail === '' || $this->ignored($fromEmail, $headers, $inbox)) {
            Log::info('support.inbound_ignored', ['email_id' => $this->emailId, 'from' => $fromEmail]);

            return;
        }

        $subject = trim((string) ($email['subject'] ?? '')) ?: __('admin.support.no_subject');
        $text = (string) ($email['text'] ?? '');
        $html = (string) ($email['html'] ?? '');
        $authentication = array_filter((array) ($email['authentication'] ?? []), 'is_string');
        $failed = in_array('fail', $authentication, true);

        $message = DB::transaction(function () use ($email, $fromEmail, $fromName, $headers, $recipients, $subject, $text, $html, $authentication, $failed, $inbox) {
            $conversation = $this->conversation($fromEmail, $recipients, $headers, $subject)
                ?? SupportConversation::query()->create([
                    'subject' => mb_substr($subject, 0, 255),
                    'email' => $fromEmail,
                    'name' => $fromName,
                    'user_id' => $inbox->memberFor($fromEmail)?->id,
                    'channel' => 'email',
                    'mailbox' => mb_strtolower(collect($recipients)->first(fn ($to) => str_ends_with(mb_strtolower($to), '@'.Str::after($inbox->address(), '@'))) ?? $inbox->address()),
                    'status' => 'open',
                    'is_spam' => $failed,
                    'last_message_at' => now(),
                ]);

            $message = $conversation->messages()->create([
                'direction' => 'in',
                'from_email' => $fromEmail,
                'from_name' => $fromName,
                'to' => (array) ($email['to'] ?? []),
                'cc' => (array) ($email['cc'] ?? []) ?: null,
                'subject' => mb_substr($subject, 0, 255),
                'body_text' => $text !== '' ? $text : trim(html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/div)[^>]*>/i', "\n", $html) ?? ''))),
                'body_html' => $html !== '' ? $html : null,
                'message_id' => $this->id((string) ($email['message_id'] ?? '')),
                'in_reply_to' => $this->id((string) ($headers['in-reply-to'] ?? '')),
                'references' => mb_substr((string) ($headers['references'] ?? ''), 0, 4000) ?: null,
                'resend_id' => $this->emailId,
                'authentication' => $authentication ?: null,
            ]);
            $conversation->receivedMessage();

            return $message;
        });

        foreach ($resend->attachments($this->emailId) as $file) {
            if (($file['size'] ?? 0) > SupportAttachment::MAX_BYTES) {
                continue;
            }
            $bytes = $resend->download((string) ($file['download_url'] ?? ''));
            if ($bytes !== null) {
                $inbox->keepFile($message, (string) ($file['filename'] ?? 'file'), (string) ($file['content_type'] ?? ''), $bytes);
            }
        }

        $conversation = $message->conversation;
        if (! $conversation->is_spam) {
            StaffAlerts::send('staff_support_message', ['name' => $conversation->name ?: $conversation->email, 'topic' => $conversation->subject], $inbox->url($conversation));
        }
    }

    /**
     * @param  list<string>  $recipients
     * @param  array<string, mixed>  $headers
     */
    private function conversation(string $from, array $recipients, array $headers, string $subject): ?SupportConversation
    {
        foreach ($recipients as $to) {
            if (preg_match('/\+([A-Za-z0-9]{32})@/', $to, $match) && ($found = SupportConversation::query()->where('token', $match[1])->first())) {
                return $found;
            }
        }

        $ids = array_filter(array_map(fn ($id) => $this->id($id), preg_split('/\s+/', trim(($headers['in-reply-to'] ?? '').' '.($headers['references'] ?? ''))) ?: []));
        if ($ids !== []) {
            $found = SupportMessage::query()->whereIn('message_id', $ids)->latest('id')->first()?->conversation;
            if ($found) {
                return $found;
            }
        }

        if (preg_match('/\[#(\d+)\]/', $subject, $match)) {
            $found = SupportConversation::query()->whereKey((int) $match[1])->where('email', $from)->first();
            if ($found) {
                return $found;
            }
        }

        return SupportConversation::query()->where('email', $from)->whereIn('status', ['open', 'waiting'])
            ->where('last_message_at', '>=', now()->subDays(Inbox::JOIN_DAYS))->latest('last_message_at')->first();
    }

    /** @param  array<string, mixed>  $headers */
    private function ignored(string $from, array $headers, Inbox $inbox): bool
    {
        $auto = mb_strtolower((string) ($headers['auto-submitted'] ?? 'no'));
        $precedence = mb_strtolower((string) ($headers['precedence'] ?? ''));

        return $from === $inbox->address()
            || str_starts_with($from, Str::before($inbox->address(), '@').'+')
            || preg_match('/^(mailer-daemon|postmaster|no-?reply|bounces?)@/i', $from) === 1
            || ($auto !== '' && $auto !== 'no')
            || in_array($precedence, ['bulk', 'junk', 'list', 'auto_reply'], true)
            || isset($headers['x-autoreply']) || isset($headers['x-autorespond']);
    }

    /** @return array{0: string, 1: string|null} */
    private function address(string $value): array
    {
        if (preg_match('/^\s*"?([^"<]*?)"?\s*<([^>]+)>\s*$/', $value, $match)) {
            return [mb_strtolower(trim($match[2])), trim($match[1]) ?: null];
        }

        return [mb_strtolower(trim($value)), null];
    }

    private function id(string $value): ?string
    {
        $value = trim($value, " \t\n\r<>");

        return $value !== '' ? mb_substr($value, 0, 255) : null;
    }
}
