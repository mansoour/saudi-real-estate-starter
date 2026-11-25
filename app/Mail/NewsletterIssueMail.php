<?php

namespace App\Mail;

use App\Models\Announcement;
use App\Models\NewsletterSubscriber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * A newsletter announcement for a visitor on the list (members get theirs as a notification).
 * Its footer says they subscribed with this address and links to unsubscribe in one click.
 */
class NewsletterIssueMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Announcement $announcement, public readonly NewsletterSubscriber $subscriber) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) $this->announcement->localized('title', $this->subscriber->locale));
    }

    /** Mail apps show their own "Unsubscribe" button from this. */
    public function headers(): Headers
    {
        return new Headers(text: ['List-Unsubscribe' => '<'.$this->subscriber->unsubscribeUrl().'>']);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.newsletter-issue', with: [
            'title' => $this->announcement->localized('title', $this->subscriber->locale),
            'body' => $this->announcement->localized('body', $this->subscriber->locale),
            'url' => $this->announcement->url,
            'unsubscribeUrl' => $this->subscriber->unsubscribeUrl(),
        ]);
    }
}
