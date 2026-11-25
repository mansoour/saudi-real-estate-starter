<?php

namespace App\Mail;

use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Settings\SettingsService;
use App\Support\UploadStorage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * A staff reply in a support conversation. It carries the thread's Message-IDs (In-Reply-To, References),
 * a "[#1234]" subject and a reply address with the conversation's token, so the person's answer comes
 * back into the same conversation from any mail app. Sent at once, so the inbox shows if it failed.
 */
class SupportReplyMail extends Mailable
{
    public function __construct(
        public SupportConversation $conversation,
        public SupportMessage $reply,
        public string $replyAddress,
        public ?SupportMessage $quoted = null,
    ) {
        $this->locale($conversation->locale ?: app()->getLocale());
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) $this->reply->from_email, __('admin.support.mail.from_name', ['name' => config('app.name')])),
            replyTo: [new Address($this->replyAddress)],
            subject: (string) $this->reply->subject,
        );
    }

    public function headers(): Headers
    {
        return new Headers(
            messageId: $this->reply->message_id,
            references: array_values(array_filter(preg_split('/\s+/', (string) $this->reply->references) ?: [])),
            text: array_filter(['In-Reply-To' => $this->reply->in_reply_to ? '<'.$this->reply->in_reply_to.'>' : null]),
        );
    }

    public function content(): Content
    {
        $signature = (array) app(SettingsService::class)->get('support.signature');

        return new Content(
            view: 'mail.support-reply',
            text: 'mail.support-reply-text',
            with: ['signature' => $signature[$this->locale ?? 'en'] ?? $signature['en'] ?? $signature['ar'] ?? null],
        );
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return $this->reply->attachments
            ->map(fn ($file) => Attachment::fromStorageDisk(UploadStorage::DISK, $file->path)->as($file->filename)->withMime($file->content_type))
            ->all();
    }
}
