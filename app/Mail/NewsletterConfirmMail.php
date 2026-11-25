<?php

namespace App\Mail;

use App\Branding\Branding;
use App\Models\NewsletterSubscriber;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Asks a visitor to confirm the newsletter subscription made with their email, so nobody
 * is subscribed with someone else's address.
 */
class NewsletterConfirmMail extends Mailable
{
    public function __construct(public readonly NewsletterSubscriber $subscriber) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('public.newsletter.confirm_mail.subject', ['brand' => app(Branding::class)->name()]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.newsletter-confirm', with: [
            'confirmUrl' => route('newsletter.confirm', $this->subscriber->token),
            'unsubscribeUrl' => $this->subscriber->unsubscribeUrl(),
        ]);
    }
}
