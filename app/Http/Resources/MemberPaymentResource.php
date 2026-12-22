<?php

namespace App\Http\Resources;

use App\Billing\Money;
use App\Models\PropertyRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a member paid (or owes) for one of their requests, for the payments page of /app: the
 * request, what is due and paid, any refund, the account they paid into and where it stands,
 * with the payment page while something is still to pay or a receipt to send again.
 *
 * @mixin PropertyRequest
 */
class MemberPaymentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $currency = (string) config('saas.currency', 'SAR');

        return [
            'id' => $this->id,
            'reference' => $this->reference(),
            'kind_label' => $this->kindLabel(),
            'status' => $this->payment_status,
            'status_label' => __('requests.payment.statuses.'.$this->payment_status),
            'mode_label' => __('requests.payment.modes.'.$this->payment_mode),
            'due' => Money::amount((float) $this->payment_amount, $currency),
            'total' => $this->payment_total !== null ? Money::amount((float) $this->payment_total, $currency) : null,
            'paid' => $this->paid_amount !== null ? Money::amount((float) $this->paid_amount, $currency) : null,
            'refunded' => (float) $this->refunded_amount > 0 ? Money::amount((float) $this->refunded_amount, $currency) : null,
            'paid_into' => $this->paymentAccount?->name(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'url' => in_array($this->payment_status, ['pending', 'review'], true) ? $this->paymentUrl() : null,
            'invoice' => $this->invoice_number ? ['number' => $this->invoice_number, 'url' => $this->invoiceUrl(false, app()->getLocale()), 'download' => $this->invoiceUrl(true, app()->getLocale())] : null,
        ];
    }
}
