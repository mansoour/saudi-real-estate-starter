<?php

namespace App\Mail;

use App\Billing\Money;
use App\Branding\Branding;
use App\Models\PropertyRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells a visitor what happened to their request (completed, closed, paid, refunded…), when staff choose to. */
class PropertyRequestUpdatedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public readonly PropertyRequest $request, public readonly string $action, public readonly ?string $staffMessage = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('requests.update_mail.subject', ['reference' => $this->request->reference(), 'brand' => app(Branding::class)->name()]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.property-request-updated', with: [
            'reference' => $this->request->reference(),
            'name' => $this->request->name,
            'kindLabel' => $this->request->kindLabel(),
            'line' => __('requests.update_mail.actions.'.$this->action, [
                'refunded' => Money::amount((float) $this->request->refunded_amount, (string) config('saas.currency', 'SAR')),
            ]),
            'staffMessage' => $this->staffMessage,
            'paymentUrl' => $this->request->payment_status === 'pending' ? $this->request->paymentUrl() : null,
        ]);
    }
}
