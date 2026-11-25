<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sent on demand from the admin integrations page to confirm mail delivery works.
 * Sent immediately (not queued) so the admin sees success or failure right away.
 */
class IntegrationTestMail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: __('admin.integrations.test_mail.subject'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.integration-test');
    }
}
