<?php

namespace App\Store\Orders;

use App\Billing\Payments\Checkout;
use App\Billing\Payments\CheckoutException;
use App\Billing\Payments\InstalmentException;
use App\Billing\Payments\PaymobClient;
use App\Billing\Payments\PaymobException;
use App\Billing\Payments\TuwaiqPayClient;
use App\Billing\Payments\TuwaiqPayException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Notifications\StaffAlerts;
use App\Services\Audit\AuditLogger;
use App\Settings\SettingsService;
use App\Support\UploadStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * An order's payment, through the same providers and transfer review as plans: an online
 * payment (Paymob or Tuwaiq Pay) whose link the customer is sent to, or a bank transfer or
 * wallet payment waiting for their receipt. PaymentSync confirms it (webhook, return page or
 * the scheduled check) and calls paid() here, which marks the order paid once.
 */
class OrderPayments
{
    public function __construct(
        private readonly Checkout $checkout,
        private readonly PaymobClient $paymob,
        private readonly TuwaiqPayClient $tuwaiqPay,
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The online payment for the order, reusing one still open (so going back never makes a
     * second bill).
     *
     * @throws CheckoutException when online payment is off or the provider refuses
     */
    public function online(Order $order, ?string $only = null): Payment
    {
        if (! $this->checkout->available()) {
            throw new CheckoutException('unavailable');
        }
        $open = $order->payments()->awaiting()->whereIn('provider', Payment::ONLINE)->whereNotNull('payment_link')->where('amount', $order->total)->first();
        if ($open) {
            return $open;
        }
        $provider = $this->checkout->provider();
        if ($provider === 'tuwaiqpay' && ! isset(TuwaiqPayClient::CURRENCIES[$order->currency])) {
            throw new CheckoutException('currency');
        }
        $payment = Payment::query()->create($this->base($order) + ['provider' => $provider, 'status' => Payment::PENDING]);
        $description = __('store.payments.item', ['number' => $order->number], 'en');

        return $provider === 'paymob' ? $this->paymob($order, $payment, $description, $only) : $this->tuwaiq($order, $payment, $description, $only);
    }

    /**
     * The payment for an order paid on a provider's page (card online, Tabby or Tamara), with
     * the page to send the customer to.
     *
     * @throws CheckoutException|InstalmentException when the provider is off or refuses
     */
    public function start(Order $order): Payment
    {
        return in_array($order->payment_method, Payment::INSTALMENTS, true) ? app(InstalmentPayments::class)->start($order) : $this->online($order);
    }

    /** A payment by bank transfer or wallet into $account, waiting for the receipt (an open one is reused). */
    public function transfer(Order $order, PaymentAccount $account): Payment
    {
        $open = $order->payments()->awaiting()->where('provider', Payment::TRANSFER)->where('payment_account_id', $account->id)->where('amount', $order->total)->first();
        if ($open) {
            return $open;
        }
        $payment = Payment::query()->create($this->base($order) + [
            'provider' => Payment::TRANSFER,
            'payment_account_id' => $account->id,
            'payment_method' => $account->kind === 'bank' ? 'BANK_TRANSFER' : 'WALLET',
            'status' => Payment::PENDING,
            'expires_at' => $order->expires_at ?? now()->addDays((int) $this->settings->get('payments.transfer_days')),
        ]);
        $this->audit->record('payments.transfer_started', $payment, ['order' => $order->number, 'amount' => (string) $order->total, 'account' => $account->id]);

        return $payment;
    }

    /** The customer's transfer receipt, kept privately for staff to check. */
    public function receipt(Order $order, Payment $payment, UploadedFile $file): void
    {
        abort_unless($payment->order_id === $order->id && $payment->isTransfer() && in_array($payment->status, [Payment::PENDING, Payment::REVIEW], true), 404);
        $path = 'payment-receipts/orders/'.$order->id.'/'.Str::random(24).'.'.strtolower($file->getClientOriginalExtension() ?: 'jpg');
        UploadStorage::disk()->put($path, (string) file_get_contents($file->getRealPath()));
        if ($payment->receipt_path) {
            UploadStorage::disk()->delete($payment->receipt_path);
        }
        $payment->update(['receipt_path' => $path, 'receipt_type' => $file->getMimeType(), 'receipt_uploaded_at' => now(), 'status' => Payment::REVIEW]);
        $this->audit->record('payments.receipt_uploaded', $payment, ['order' => $order->number]);
        StaffAlerts::send('staff_payment_receipt', ['name' => $order->customer_name, 'amount' => $payment->formattedAmount(), 'reference' => $payment->reference()], route('admin.payments.show', $payment));
    }

    /** PaymentSync found the order's payment paid: the order is marked paid (once). */
    public function paid(Payment $payment): Payment
    {
        $first = DB::transaction(function () use ($payment): bool {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($locked->isPaid() || $locked->status === Payment::REFUNDED) {
                return false;
            }
            $locked->update(['status' => Payment::PAID, 'paid_at' => $locked->paid_at ?? now()]);

            return true;
        });
        $payment->refresh();
        if ($first && ($order = $payment->order)) {
            app(OrderManager::class)->markPaid($order, $payment);
        }

        return $payment;
    }

    /** Open payments of an order that will not be paid now (it was cancelled) are closed. */
    public function closeOpen(Order $order): void
    {
        $order->payments()->whereIn('status', [Payment::PENDING, Payment::REVIEW])->update(['status' => Payment::CANCELLED]);
    }

    /** @return array<string, mixed> */
    private function base(Order $order): array
    {
        return [
            'order_id' => $order->id,
            'user_id' => $order->user_id,
            'amount' => $order->total,
            'currency' => $order->currency,
            'customer_name' => $order->customer_name,
            'customer_email' => $order->customer_email,
            'customer_mobile' => $order->customer_phone,
        ];
    }

    /** @throws CheckoutException */
    private function paymob(Order $order, Payment $payment, string $description, ?string $only): Payment
    {
        $reference = $payment->reference().'-'.Str::lower(Str::random(6));
        $cents = (int) round((float) $order->total * 100);
        $names = preg_split('/\s+/u', trim((string) $order->customer_name)) ?: [];
        $first = (string) ($names[0] ?? '') ?: 'NA';
        $last = trim(implode(' ', array_slice($names, 1))) ?: $first;
        $address = (array) $order->shipping_address;

        try {
            $intention = $this->paymob->createIntention([
                'amount' => $cents,
                'currency' => $order->currency,
                'payment_methods' => $this->paymob->integrations($only),
                'items' => [['name' => mb_substr($description, 0, 50), 'amount' => $cents, 'description' => $description.' ('.$payment->reference().')', 'quantity' => 1]],
                'billing_data' => [
                    'first_name' => $first, 'last_name' => $last, 'email' => (string) $order->customer_email, 'phone_number' => (string) ($order->customer_phone ?: 'NA'),
                    'apartment' => 'NA', 'floor' => 'NA', 'street' => (string) ($address['street'] ?? 'NA') ?: 'NA', 'building' => (string) ($address['building'] ?? 'NA') ?: 'NA',
                    'city' => (string) ($address['city'] ?? 'NA') ?: 'NA', 'state' => (string) ($address['district'] ?? 'NA') ?: 'NA', 'country' => ($address['country'] ?? 'SA') === 'SA' ? 'SAU' : (string) $address['country'],
                ],
                'special_reference' => $reference,
                'notification_url' => route('webhooks.paymob'),
                'redirection_url' => route('orders.paid', ['order' => $order->number, 'key' => $order->access_token]),
                'extras' => ['payment' => $payment->id, 'order' => $order->id],
            ]);
        } catch (PaymobException $exception) {
            $payment->update(['status' => Payment::FAILED, 'failure_reason' => $exception->reason]);
            $this->audit->record('payments.bill_failed', $payment, ['reason' => $exception->reason, 'provider' => 'paymob', 'order' => $order->number], result: 'failure');

            throw new CheckoutException('provider', $exception->reason);
        }

        $payment->update([
            'merchant_transaction_id' => $reference,
            'bill_id' => isset($intention['intention_order_id']) ? (string) $intention['intention_order_id'] : null,
            'payment_link' => $this->paymob->checkoutUrl((string) $intention['client_secret']),
            'provider_status' => 'PENDING',
            'expires_at' => $order->expires_at ?? now()->addDays(max(1, (int) $this->settings->get('payments.bill_days'))),
        ]);
        $this->audit->record('payments.bill_created', $payment, ['order' => $order->number, 'amount' => (string) $order->total, 'provider' => 'paymob']);

        return $payment;
    }

    /** @throws CheckoutException */
    private function tuwaiq(Order $order, Payment $payment, string $description, ?string $only): Payment
    {
        $days = max(1, (int) $this->settings->get('payments.bill_days'));
        $mobile = Checkout::normalizeMobile((string) $order->customer_phone) ?? '+966500000000';
        try {
            $bill = $this->tuwaiqPay->createBill([
                'amount' => (float) $order->total,
                'actionDateInDays' => $days,
                'currencyId' => TuwaiqPayClient::CURRENCIES[$order->currency],
                'supportedPaymentMethods' => $only !== null && in_array($only, TuwaiqPayClient::METHODS, true) ? [$only] : ['MADA', 'VISA', 'MASTER'],
                'description' => $description.' ('.$payment->reference().')',
                'customerName' => $order->customer_name,
                'customerMobilePhone' => $mobile,
                'customerEmail' => $order->customer_email,
                'includeVat' => false,
            ]);
        } catch (TuwaiqPayException $exception) {
            $payment->update(['status' => Payment::FAILED, 'failure_reason' => $exception->reason]);
            $this->audit->record('payments.bill_failed', $payment, ['reason' => $exception->reason, 'order' => $order->number], result: 'failure');

            throw new CheckoutException('provider', $exception->reason);
        }
        $payment->update([
            'transaction_id' => $bill['transactionId'] ?? null,
            'merchant_transaction_id' => $bill['merchantTransactionId'] ?? null,
            'bill_id' => isset($bill['billId']) ? (string) $bill['billId'] : null,
            'payment_link' => $bill['link'] ?? null,
            'provider_status' => $bill['status'] ?? 'PENDING',
            'expires_at' => $this->tuwaiqPay->environment() === 'production' ? now()->addDays($days) : now()->addHours(3),
        ]);
        $this->audit->record('payments.bill_created', $payment, ['order' => $order->number, 'amount' => (string) $order->total]);

        return $payment;
    }
}
