<?php

namespace App\Store\Orders;

use App\Billing\Payments\InstalmentException;
use App\Billing\Payments\TabbyClient;
use App\Billing\Payments\TamaraClient;
use App\Branding\Branding;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Shop orders paid in instalments with Tabby or Tamara: the checkout session that sends the
 * customer to the provider's page, the payment brought up to date from the provider's API (the
 * only source trusted: the return page, the webhook and the scheduled check all just ask for a
 * refresh), and refunds sent back through it.
 *
 * Paid means captured: Tabby's authorized payment is captured in full at once (only captured
 * payments are paid out); Tamara's approved order is authorised, then captured. The amounts
 * sent add up exactly to the order's total: each line after its share of the coupon, plus
 * shipping, plus tax only when prices do not include it.
 */
class InstalmentPayments
{
    public function __construct(
        private readonly TabbyClient $tabby,
        private readonly TamaraClient $tamara,
        private readonly AuditLogger $audit,
        private readonly Branding $branding,
    ) {}

    /** The provider takes orders now, in this currency. */
    public function available(string $provider, string $currency): bool
    {
        return match ($provider) {
            'tabby' => $this->tabby->enabled() && in_array($currency, ['SAR', 'AED'], true),
            'tamara' => $this->tamara->enabled() && in_array($currency, ['SAR', 'AED', 'BHD', 'KWD', 'OMR'], true),
            default => false,
        };
    }

    /**
     * The order's payment with the provider's page to send the customer to; an open one for
     * the same amount is reused.
     *
     * @throws InstalmentException when the provider turns the order down or can't be reached
     */
    public function start(Order $order): Payment
    {
        $provider = $order->payment_method;
        $open = $order->payments()->awaiting()->where('provider', $provider)->whereNotNull('payment_link')->where('amount', $order->total)->first();
        if ($open) {
            return $open;
        }
        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'user_id' => $order->user_id,
            'provider' => $provider,
            'status' => Payment::PENDING,
            'amount' => $order->total,
            'currency' => $order->currency,
            'customer_name' => $order->customer_name,
            'customer_email' => $order->customer_email,
            'customer_mobile' => $order->customer_phone,
            // Unique per try; the provider is given the order's number.
            'merchant_transaction_id' => $order->number.'-'.Str::lower(Str::random(6)),
            'expires_at' => $order->expires_at,
        ]);

        try {
            $provider === 'tabby' ? $this->startTabby($order, $payment) : $this->startTamara($order, $payment);
        } catch (InstalmentException $exception) {
            $payment->update(['status' => Payment::FAILED, 'failure_reason' => $exception->reason]);
            $this->audit->record('payments.bill_failed', $payment, ['reason' => $exception->reason, 'provider' => $provider, 'order' => $order->number], result: 'failure');

            throw $exception;
        }
        $this->audit->record('payments.bill_created', $payment, ['order' => $order->number, 'amount' => (string) $order->total, 'provider' => $provider]);

        return $payment->refresh();
    }

    /** Asks the provider about the payment and applies what it says (paid only once captured). */
    public function refresh(Payment $payment): Payment
    {
        $closedUnpaid = in_array($payment->status, [Payment::CANCELLED, Payment::EXPIRED], true);
        if ((! $payment->isPending() && ! $closedUnpaid) || blank($payment->transaction_id) || $payment->order === null) {
            return $payment;
        }

        try {
            $outcome = $payment->provider === 'tabby' ? $this->refreshTabby($payment) : $this->refreshTamara($payment);
        } catch (InstalmentException) {
            // Asked again at the next check; the webhook or the return page may come first.
            $payment->forceFill(['last_checked_at' => now()])->save();

            return $payment;
        }
        $payment->forceFill(['last_checked_at' => now()])->save();

        if ($outcome === 'mismatch') {
            return $payment;
        }
        if ($outcome === Payment::PAID) {
            return app(OrderPayments::class)->paid($payment);
        }
        // A cancelled or lapsed order changes only if it was paid after all.
        if (! $closedUnpaid && $outcome !== Payment::PENDING) {
            $payment->update(['status' => $outcome]);
            $this->audit->record('payments.'.$outcome, $payment, ['provider_status' => $payment->provider_status]);
        } elseif (! $closedUnpaid && $payment->expires_at?->isPast()) {
            $payment->update(['status' => Payment::EXPIRED]);
        }

        return $payment;
    }

    /**
     * Sends $amount back to the customer through the provider. Returns the provider's refund id.
     *
     * @throws InstalmentException when the provider refuses
     */
    public function refund(Payment $payment, float $amount, string $note): string
    {
        $order = $payment->order;
        // The same refund asked twice (a retry) is made once: the key is the amount refunded before it.
        $reference = 'refund-'.$order?->number.'-'.(int) round((float) $order?->refunded_amount * 100);
        $result = $payment->provider === 'tabby'
            ? $this->tabby->refund((string) $payment->transaction_id, $this->money($amount), $reference, $note)
            : $this->tamara->refund((string) $payment->transaction_id, ['amount' => round($amount, 2), 'currency' => $payment->currency], $note ?: 'Refund', $reference);

        $refunds = $payment->provider === 'tabby' ? (array) ($result['refunds'] ?? []) : [];

        return (string) ($result['refund_id'] ?? (end($refunds)['id'] ?? ''));
    }

    private function startTabby(Order $order, Payment $payment): void
    {
        $address = (array) $order->shipping_address;
        $items = $order->items->map(fn (OrderItem $item) => [
            'reference_id' => (string) ($item->sku ?: $item->id),
            'title' => mb_substr($item->displayName($order->locale), 0, 255),
            'quantity' => (int) $item->quantity,
            'unit_price' => $this->money((float) $item->unit_price),
            'discount_amount' => $this->money((float) $item->discount_amount),
            'category' => mb_substr((string) ($item->product?->category?->localized('name', 'en') ?: ucfirst((string) $item->type)), 0, 255),
        ])->values()->all();

        $session = $this->tabby->createSession([
            'amount' => $this->money((float) $order->total),
            'currency' => $order->currency,
            'description' => mb_substr(__('store.payments.item', ['number' => $order->number], 'en'), 0, 255),
            'buyer' => ['name' => $order->customer_name, 'email' => $order->customer_email, 'phone' => (string) $order->customer_phone],
            // Tabby asks for an address even for digital items: the customer's city when known.
            'shipping_address' => [
                'city' => (string) ($address['city'] ?? '') ?: 'N/A',
                'address' => trim(implode(' ', array_filter([$address['street'] ?? null, $address['building'] ?? null, $address['district'] ?? null]))) ?: 'N/A',
                'zip' => (string) ($address['postal_code'] ?? '') ?: '00000',
            ],
            'order' => [
                'reference_id' => $order->number,
                'items' => $items,
                'tax_amount' => $this->money($order->prices_include_tax ? 0 : (float) $order->tax_amount),
                'shipping_amount' => $this->money((float) $order->shipping_amount + (float) $order->cod_fee),
                'discount_amount' => '0.00',
            ],
            'buyer_history' => [
                'registered_since' => ($order->user?->created_at ?? $order->created_at)->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
                'loyalty_level' => $this->paidOrders($order)->count(),
            ],
            'meta' => ['order_id' => $order->number, 'customer' => $order->user_id !== null ? (string) $order->user_id : null],
        ], $order->locale, $this->returnUrls($order));

        if ($session['status'] !== 'created' || blank($session['web_url']) || blank($session['payment_id'])) {
            throw new InstalmentException('tabby', 'rejected', null, $session['rejection_reason']);
        }
        $payment->update([
            'transaction_id' => $session['payment_id'],
            'bill_id' => $session['session_id'],
            'payment_link' => $session['web_url'],
            'provider_status' => 'CREATED',
        ]);
    }

    private function startTamara(Order $order, Payment $payment): void
    {
        $address = (array) $order->shipping_address;
        $names = preg_split('/\s+/u', trim((string) $order->customer_name)) ?: [];
        $first = (string) ($names[0] ?? '') ?: 'NA';
        $last = trim(implode(' ', array_slice($names, 1))) ?: $first;
        $amount = fn (float $value) => ['amount' => round($value, 2), 'currency' => $order->currency];
        $paid = $this->paidOrders($order)->orderBy('paid_at')->get(['paid_at']);
        $country = in_array($address['country'] ?? null, ['SA', 'AE', 'BH', 'KW', 'OM'], true) ? $address['country'] : 'SA';

        $session = [
            'order_reference_id' => $order->number,
            'order_number' => $order->number,
            'total_amount' => $amount((float) $order->total),
            'description' => mb_substr(__('store.payments.item', ['number' => $order->number], 'en'), 0, 256),
            'country_code' => $country,
            'locale' => $order->locale === 'ar' ? 'ar_SA' : 'en_US',
            'items' => $order->items->map(fn (OrderItem $item) => [
                'reference_id' => (string) $item->id,
                'type' => $item->isDigital() ? 'Digital' : 'Physical',
                'name' => mb_substr($item->displayName($order->locale), 0, 255),
                'sku' => mb_substr((string) ($item->sku ?: 'ITEM-'.$item->id), 0, 128),
                'quantity' => (int) $item->quantity,
                'unit_price' => $amount((float) $item->unit_price),
                // After the line's share of the coupon, so the lines add up to the total.
                'total_amount' => $amount((float) $item->total),
            ])->values()->all(),
            'consumer' => ['first_name' => $first, 'last_name' => $last, 'phone_number' => (string) $order->customer_phone, 'email' => $order->customer_email],
            'tax_amount' => $amount($order->prices_include_tax ? 0 : (float) $order->tax_amount),
            'shipping_amount' => $amount((float) $order->shipping_amount + (float) $order->cod_fee),
            'merchant_url' => $this->returnUrls($order),
            'platform' => mb_substr((string) $this->branding->name(), 0, 100),
            'is_mobile' => false,
            'risk_assessment' => [
                'is_premium_customer' => false,
                'account_creation_date' => ($order->user?->created_at ?? $order->created_at)->format('d-m-Y'),
                'total_order_count' => $paid->count(),
                'date_first_paid' => $paid->first()?->paid_at?->format('d-m-Y'),
                'date_last_paid' => $paid->last()?->paid_at?->format('d-m-Y'),
            ],
        ];
        if ($order->requires_shipping) {
            $session['shipping_address'] = [
                'first_name' => $first, 'last_name' => $last,
                'line1' => trim(implode(' ', array_filter([$address['street'] ?? null, $address['building'] ?? null]))) ?: 'N/A',
                'line2' => (string) ($address['district'] ?? ''),
                'city' => (string) ($address['city'] ?? ''), 'region' => (string) ($address['district'] ?? $address['city'] ?? ''),
                'postal_code' => (string) ($address['postal_code'] ?? ''), 'country_code' => $country,
                'phone_number' => (string) ($address['phone'] ?? $order->customer_phone),
            ];
        }

        $created = $this->tamara->createCheckout($session);
        $payment->update([
            'transaction_id' => $created['order_id'],
            'bill_id' => $created['checkout_id'],
            'payment_link' => $created['checkout_url'],
            'provider_status' => 'new',
        ]);
    }

    /** Tabby's payment applied: paid once captured; returns our status, or "mismatch". */
    private function refreshTabby(Payment $payment): string
    {
        $data = $this->tabby->payment((string) $payment->transaction_id);
        $status = strtoupper((string) $data['status']);
        $payment->forceFill(['provider_status' => $status])->save();
        if (in_array($status, ['AUTHORIZED', 'CLOSED'], true)) {
            if ($this->mismatched($payment, (string) data_get($data, 'order.reference_id'), (float) ($data['amount'] ?? -1), (string) ($data['currency'] ?? ''))) {
                return 'mismatch';
            }
            $captured = (array) ($data['captures'] ?? []) !== [];
            if ($status === 'CLOSED' && ! $captured) {
                // Closed without a capture: cancelled on Tabby's side.
                return Payment::CANCELLED;
            }
            if (! $captured) {
                $this->tabby->capture((string) $payment->transaction_id, $this->money((float) $payment->amount), 'capture-'.$payment->merchant_transaction_id);
            }

            return Payment::PAID;
        }

        return match ($status) {
            'REJECTED' => Payment::FAILED,
            'EXPIRED' => Payment::EXPIRED,
            default => Payment::PENDING,
        };
    }

    /** Tamara's order applied: an approved order is authorised, an authorised one captured; returns our status, or "mismatch". */
    private function refreshTamara(Payment $payment): string
    {
        $orderId = (string) $payment->transaction_id;
        $data = $this->tamara->order($orderId);
        $status = strtolower((string) $data['status']);
        if (in_array($status, ['approved', 'authorised', 'partially_captured', 'fully_captured'], true)
            && $this->mismatched($payment, (string) ($data['order_reference_id'] ?? ''), (float) data_get($data, 'total_amount.amount', -1), (string) data_get($data, 'total_amount.currency', ''))) {
            $payment->forceFill(['provider_status' => $status])->save();

            return 'mismatch';
        }
        if ($status === 'approved') {
            $status = strtolower((string) ($this->tamara->authorise($orderId)['status'] ?? 'authorised'));
        }
        if ($status === 'authorised') {
            $company = $payment->order?->shipping_method_name ? (string) (collect((array) $payment->order->shipping_method_name)->first() ?? '') : '';
            $status = strtolower((string) ($this->tamara->capture($orderId, ['amount' => round((float) $payment->amount, 2), 'currency' => $payment->currency], $company ?: 'N/A')['status'] ?? 'fully_captured'));
        }
        $payment->forceFill(['provider_status' => $status])->save();

        return match ($status) {
            'fully_captured', 'partially_captured' => Payment::PAID,
            'declined' => Payment::FAILED,
            'expired' => Payment::EXPIRED,
            'canceled' => Payment::CANCELLED,
            default => Payment::PENDING,
        };
    }

    /** The provider's reference, amount or currency differs from ours: the payment fails, recorded. */
    private function mismatched(Payment $payment, string $reference, float $amount, string $currency): bool
    {
        $field = match (true) {
            $reference !== (string) $payment->order?->number => 'reference',
            abs($amount - (float) $payment->amount) > 0.009 => 'amount',
            strtoupper($currency) !== strtoupper((string) $payment->currency) => 'currency',
            default => null,
        };
        if ($field === null) {
            return false;
        }
        Log::error('payments.mismatch', ['payment' => $payment->id, 'field' => $field, 'provider' => $payment->provider]);
        $payment->update(['status' => Payment::FAILED, 'failure_reason' => 'mismatch_'.$field]);
        $this->audit->record('payments.mismatch', $payment, ['field' => $field, 'provider' => $payment->provider], result: 'failure');

        return true;
    }

    /** @return array{success: string, cancel: string, failure: string} */
    private function returnUrls(Order $order): array
    {
        $back = route('orders.paid', ['order' => $order->number, 'key' => $order->access_token]);

        return ['success' => $back, 'cancel' => $back, 'failure' => $back];
    }

    /**
     * The customer's earlier paid orders (by email), for the provider's risk check.
     *
     * @return Builder<Order>
     */
    private function paidOrders(Order $order): Builder
    {
        return Order::query()->whereKeyNot($order->id)->where('customer_email', $order->customer_email)->whereNotNull('paid_at')
            ->whereIn('payment_status', ['paid', 'partially_refunded']);
    }

    private function money(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }
}
