<?php

namespace App\Billing\Payments;

use App\Models\Payment;
use App\Services\Audit\AuditLogger;
use App\Store\Orders\InstalmentPayments;
use App\Store\Orders\OrderPayments;
use Illuminate\Support\Facades\Log;

/**
 * Brings a payment up to date from Tuwaiq Pay's API, the only source trusted for its
 * status: a webhook, the member's waiting page and the scheduled check all just ask for a
 * refresh. A paid transaction must match the bill's reference, amount and currency; then
 * its shop order is marked paid once (App\Store\Orders\OrderPayments::paid() is idempotent).
 */
class PaymentSync
{
    /** Tuwaiq Pay transaction status => our status. */
    private const STATUSES = [
        'SETTLED' => Payment::PAID,
        'APPROVED' => Payment::PAID,
        'PENDING_SETTLEMENT' => Payment::PAID,
        'FAILED' => Payment::FAILED,
        'DECLINED' => Payment::FAILED,
        'CANCELLED' => Payment::CANCELLED,
        'PENDING' => Payment::PENDING,
    ];

    public function __construct(
        private readonly TuwaiqPayClient $tuwaiqPay,
        private readonly PaymobClient $paymob,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Payments still waiting (webhooks can be missed): asks the provider about each, and lets
     * old ones lapse. Returns how many were looked at.
     */
    public function checkPending(): int
    {
        $pending = Payment::query()->where('status', Payment::PENDING)
            ->where(fn ($q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', now()->subMinutes(2)))
            ->orderBy('id')->limit(100)->get();

        foreach ($pending as $payment) {
            if ($payment->isTransfer()) {
                // A transfer waits for its receipt until its own date; there is nothing to ask the provider.
                if ($payment->expires_at?->isPast()) {
                    $payment->update(['status' => Payment::EXPIRED]);
                }

                continue;
            }
            if (! $payment->transaction_id) {
                // The bill was never created; nothing to ask the provider about.
                if ($payment->created_at->lte(now()->subHour())) {
                    $payment->update(['status' => Payment::EXPIRED]);
                }

                continue;
            }
            $this->refresh($payment);
        }

        return $pending->count();
    }

    /**
     * Asks Tuwaiq Pay about a pending payment and applies what it says. An order the member
     * cancelled, or that lapsed, can still be paid on Tuwaiq Pay's page (its bill stays open):
     * if it was, the order is marked paid all the same, so no one pays without getting it.
     */
    public function refresh(Payment $payment): Payment
    {
        $closedUnpaid = in_array($payment->status, [Payment::CANCELLED, Payment::EXPIRED], true);
        if ($payment->provider === 'paymob') {
            return $this->refreshPaymob($payment, $closedUnpaid);
        }
        // Tabby and Tamara (shop orders): asked through their own APIs.
        if (in_array($payment->provider, Payment::INSTALMENTS, true)) {
            return app(InstalmentPayments::class)->refresh($payment);
        }
        if ((! $payment->isPending() && ! $closedUnpaid) || ! $payment->transaction_id || $payment->isTransfer()) {
            return $payment;
        }

        try {
            $transaction = $this->tuwaiqPay->transaction($payment->transaction_id);
        } catch (TuwaiqPayException $exception) {
            $payment->forceFill(['last_checked_at' => now()])->save();
            if (! $closedUnpaid && $payment->expires_at?->isPast() && $exception->reason === 'not_found') {
                $payment->update(['status' => Payment::EXPIRED]);
            }

            return $payment;
        }

        $providerStatus = strtoupper((string) ($transaction['transactionStatus'] ?? 'PENDING'));
        $status = self::STATUSES[$providerStatus] ?? Payment::PENDING;
        $payment->forceFill([
            'provider_status' => $providerStatus,
            'payment_method' => $transaction['paymentMethod']['code'] ?? $payment->payment_method,
            'last_checked_at' => now(),
        ])->save();

        // A cancelled or lapsed order changes only if it was paid after all.
        if ($closedUnpaid && $status !== Payment::PAID) {
            return $payment;
        }

        if ($status === Payment::PAID) {
            $mismatch = $this->mismatch($payment, $transaction);
            if ($mismatch !== null) {
                Log::error('payments.mismatch', ['payment' => $payment->id, 'field' => $mismatch]);
                $payment->update(['status' => Payment::FAILED, 'failure_reason' => 'mismatch_'.$mismatch]);
                $this->audit->record('payments.mismatch', $payment, ['field' => $mismatch], result: 'failure');

                return $payment;
            }

            return $this->activate($payment);
        }

        if ($status !== Payment::PENDING) {
            $payment->update(['status' => $status]);
            $this->audit->record('payments.'.$status, $payment, ['provider_status' => $providerStatus]);
        } elseif ($payment->expires_at?->isPast()) {
            $payment->update(['status' => Payment::EXPIRED]);
        }

        return $payment;
    }

    /**
     * A Paymob payment: read back with the API key when it has a transaction, else it waits for
     * Paymob's signed callback; one past its time and never paid lapses.
     */
    private function refreshPaymob(Payment $payment, bool $closedUnpaid): Payment
    {
        if ((! $payment->isPending() && ! $closedUnpaid)) {
            return $payment;
        }
        if ($payment->transaction_id && $this->paymob->canInquire()) {
            try {
                return $this->applyPaymob($payment, $this->paymob->transaction($payment->transaction_id));
            } catch (PaymobException) {
                // Asked again at the next check; the callback may come first.
            }
        }
        $payment->forceFill(['last_checked_at' => now()])->save();
        if (! $closedUnpaid && $payment->isPending() && $payment->expires_at?->isPast()) {
            $payment->update(['status' => Payment::EXPIRED]);
        }

        return $payment;
    }

    /**
     * Paymob's transaction (its signed callback's "obj", or read back) applied to our payment:
     * paid only when Paymob says success, not pending, voided or refunded, and the amount,
     * currency and our reference match what was asked. A failed try leaves an open payment
     * open, so the member can try again on the same page.
     *
     * @param  array<string, mixed>  $transaction
     */
    public function applyPaymob(Payment $payment, array $transaction): Payment
    {
        $closedUnpaid = in_array($payment->status, [Payment::CANCELLED, Payment::EXPIRED], true);
        $paid = ($transaction['success'] ?? false) === true && ($transaction['pending'] ?? false) !== true
            && ($transaction['is_voided'] ?? false) !== true && ($transaction['is_refunded'] ?? false) !== true;
        $payment->forceFill([
            'transaction_id' => isset($transaction['id']) ? (string) $transaction['id'] : $payment->transaction_id,
            'provider_status' => $paid ? 'SUCCESS' : (($transaction['pending'] ?? false) === true ? 'PENDING' : 'DECLINED'),
            'payment_method' => strtoupper((string) (data_get($transaction, 'source_data.sub_type') ?: data_get($transaction, 'source_data.type') ?: $payment->payment_method)),
            'last_checked_at' => now(),
        ])->save();
        if (! $paid || (! $payment->isPending() && ! $closedUnpaid)) {
            return $payment;
        }

        $mismatch = match (true) {
            (string) data_get($transaction, 'order.merchant_order_id') !== (string) $payment->merchant_transaction_id => 'reference',
            (int) ($transaction['amount_cents'] ?? -1) !== (int) round((float) $payment->amount * 100) => 'amount',
            strtoupper((string) ($transaction['currency'] ?? '')) !== strtoupper((string) $payment->currency) => 'currency',
            default => null,
        };
        if ($mismatch !== null) {
            Log::error('payments.mismatch', ['payment' => $payment->id, 'field' => $mismatch, 'provider' => 'paymob']);
            $payment->update(['status' => Payment::FAILED, 'failure_reason' => 'mismatch_'.$mismatch]);
            $this->audit->record('payments.mismatch', $payment, ['field' => $mismatch, 'provider' => 'paymob'], result: 'failure');

            return $payment;
        }

        return $this->activate($payment);
    }

    /**
     * Applies a paid payment: its shop order is marked paid (and its digital items delivered)
     * by the store. Safe to call more than once.
     */
    public function activate(Payment $payment): Payment
    {
        if ($payment->isOrder()) {
            return app(OrderPayments::class)->paid($payment);
        }

        return $payment;
    }

    /**
     * The field that does not match the bill, if any: reference, amount or currency.
     *
     * @param  array<string, mixed>  $transaction
     */
    private function mismatch(Payment $payment, array $transaction): ?string
    {
        $reference = $transaction['merchantTransactionId'] ?? null;
        if ($payment->merchant_transaction_id && $reference && $reference !== $payment->merchant_transaction_id) {
            return 'reference';
        }
        $amount = $transaction['bill']['amount'] ?? null;
        if ($amount === null || abs((float) $amount - (float) $payment->amount) > 0.009) {
            return 'amount';
        }
        $currency = $transaction['bill']['currency'] ?? null;
        $currency = is_array($currency) ? ($currency['nameEn'] ?? null) : $currency;
        // Compared only when given as a code ("SAR"); their docs also show names such as "Saudi Riyal".
        if (is_string($currency) && preg_match('/^[A-Za-z]{3}$/', $currency) === 1 && strtoupper($currency) !== $payment->currency) {
            return 'currency';
        }

        return null;
    }
}
