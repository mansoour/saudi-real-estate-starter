<?php

namespace App\Http\Resources;

use App\Billing\Money;
use App\Models\PropertyRequest;
use App\Models\PropertyRequestEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the member's requests in full, for its page in /app: what they asked and the details
 * they gave, the property, the payment, and its history with the team's replies. Staff notes,
 * assignments and anything not sent to the member stay out.
 *
 * @mixin PropertyRequest
 */
class MemberRequestDetailResource extends JsonResource
{
    /** Timeline entries a member may see. */
    private const SHOWN = ['created', 'status', 'payment', 'receipt_uploaded', 'listing_property', 'listing_published'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $currency = (string) config('saas.currency', 'SAR');
        $listed = $this->listedProperty;

        return [
            ...(new MemberRequestResource($this->resource))->toArray($request),
            'preferred_time' => $this->preferred_time ? __('requests.times.'.$this->preferred_time) : null,
            'message' => $this->message,
            'details' => array_map(fn (array $detail) => ['label' => $detail[0], 'value' => $detail[1], 'ltr' => $detail[2]], $this->describedDetails()),
            'listed_property' => $listed ? ['title' => (string) $listed->localized('title'), 'reference' => $listed->reference(), 'url' => $listed->isPublic() ? $listed->url() : null] : null,
            'payment_details' => $this->payment_status ? [
                'mode_label' => __('requests.payment.modes.'.$this->payment_mode),
                'due' => Money::amount((float) $this->payment_amount, $currency),
                'total' => $this->payment_total !== null ? Money::amount((float) $this->payment_total, $currency) : null,
                'paid' => $this->paid_amount !== null ? Money::amount((float) $this->paid_amount, $currency) : null,
                'refunded' => (float) $this->refunded_amount > 0 ? Money::amount((float) $this->refunded_amount, $currency) : null,
                'paid_into' => $this->paymentAccount?->name(),
                // Why a receipt was sent back, written for the member.
                'receipt_note' => $this->payment_status === 'pending' ? $this->receipt_note : null,
                'invoice' => $this->invoice_number ? ['number' => $this->invoice_number, 'url' => $this->invoiceUrl(false, app()->getLocale()), 'download' => $this->invoiceUrl(true, app()->getLocale())] : null,
            ] : null,
            // Oldest first: the request's story as it happened.
            'events' => $this->events->sortBy('id')
                ->filter(fn (PropertyRequestEvent $event) => in_array($event->type, self::SHOWN, true))
                ->map(fn (PropertyRequestEvent $event) => $this->event($event))->filter()->values()->all(),
        ];
    }

    /**
     * A history entry in the member's words, with the team's message when it was sent to them.
     *
     * @return array{type: string, label: string, message: string|null, at: string|null}|null
     */
    private function event(PropertyRequestEvent $event): ?array
    {
        $data = (array) $event->data;
        $key = match ($event->type) {
            'created' => 'created',
            'receipt_uploaded' => 'receipt_uploaded',
            'listing_property' => ($data['listed'] ?? false) ? 'listing_listed' : 'listing_draft',
            'listing_published' => 'listing_published',
            default => $data['action'] ?? null,
        };
        if (! is_string($key) || ! trans()->has('requests.member.events.'.$key)) {
            return null;
        }
        // A message reached the member when it was emailed to them, or when it says why a receipt came back.
        $sent = ($data['notified'] ?? false) || $key === 'reject_receipt';

        return [
            'type' => $key,
            'label' => __('requests.member.events.'.$key, ['amount' => $data['amount'] ?? '', 'reference' => $data['property'] ?? '']),
            'message' => $sent ? ($data['message'] ?? null) : null,
            'at' => $event->created_at?->toIso8601String(),
        ];
    }
}
