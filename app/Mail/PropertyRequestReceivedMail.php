<?php

namespace App\Mail;

use App\Branding\Branding;
use App\Models\PropertyRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells a visitor their request came in, with its number, and that the team will call. */
class PropertyRequestReceivedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public readonly PropertyRequest $request) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('requests.mail.subject', ['reference' => $this->request->reference(), 'brand' => app(Branding::class)->name()]));
    }

    public function content(): Content
    {
        $property = $this->request->property;

        return new Content(markdown: 'mail.property-request-received', with: [
            'reference' => $this->request->reference(),
            'name' => $this->request->name,
            'kindLabel' => $this->request->kindLabel(),
            'propertyTitle' => $property?->localized('title'),
            'propertyUrl' => $property?->isPublic() ? $property->url() : null,
            'paymentUrl' => $this->request->payment_status === 'pending' ? $this->request->paymentUrl() : null,
        ]);
    }
}
