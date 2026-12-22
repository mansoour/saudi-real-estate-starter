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

/**
 * A confirmed payment's invoice, with links to view and download it as a PDF: to the member, and a
 * copy to the office's address ($forOffice) naming who paid.
 */
class RequestInvoiceMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public readonly PropertyRequest $request, public readonly bool $forOffice = false) {}

    public function envelope(): Envelope
    {
        $brand = app(Branding::class)->name();

        return new Envelope(subject: $this->forOffice
            ? __('invoices.mail.office_subject', ['number' => $this->request->invoice_number, 'name' => $this->request->name])
            : __('invoices.mail.subject', ['number' => $this->request->invoice_number, 'brand' => $brand]));
    }

    public function content(): Content
    {
        $locale = app()->getLocale();

        return new Content(markdown: 'mail.request-invoice', with: [
            'forOffice' => $this->forOffice,
            'name' => $this->request->name,
            'number' => $this->request->invoice_number,
            'reference' => $this->request->reference(),
            'kindLabel' => $this->request->kindLabel(),
            'amount' => Money::text((float) ($this->request->paid_amount ?? $this->request->payment_amount), (string) config('saas.currency', 'SAR')),
            'viewUrl' => $this->request->invoiceUrl(false, $locale),
            'downloadUrl' => $this->request->invoiceUrl(true, $locale),
            'adminUrl' => $this->forOffice ? route('admin.requests.show', $this->request) : null,
        ]);
    }
}
