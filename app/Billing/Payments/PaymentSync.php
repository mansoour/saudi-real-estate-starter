<?php

namespace App\Billing\Payments;

use App\Billing\Entitlements;
use App\Billing\FeatureUsage;
use App\Billing\Promos;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\UsageCredit;
use App\Notifications\MemberNotification;
use App\Notifications\StaffAlerts;
use App\Services\Audit\AuditLogger;
use App\Store\Orders\InstalmentPayments;
use App\Store\Orders\OrderPayments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Brings a payment up to date from Tuwaiq Pay's API, the only source trusted for its
 * status: a webhook, the member's waiting page and the scheduled check all just ask for a
 * refresh. A paid transaction must match the bill's reference, amount and currency; then
 * the plan starts once (activation is idempotent and locked).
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
        private readonly PurchaseGuard $guard,
        private readonly FeatureUsage $usage,
        private readonly Entitlements $entitlements,
    ) {}

    /**
     * Asks Tuwaiq Pay about a pending payment and applies what it says. An order the member
     * cancelled, or that lapsed, can still be paid on Tuwaiq Pay's page (its bill stays open):
     * if it was, the plan starts all the same, so no one pays without getting it.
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
     * Starts the member's plan (or adds the extra uses of a pack) for a paid payment. Safe to
     * call more than once: a payment already applied is left as it is. How a plan starts
     * (PurchaseGuard::change): the same or a higher plan straight away, with the days left on
     * the current one added to its end; a lower plan, or an automatic renewal, when the
     * current one ends.
     */
    public function activate(Payment $payment): Payment
    {
        // A shop order: marked paid (and its digital items delivered) by the store.
        if ($payment->isOrder()) {
            return app(OrderPayments::class)->paid($payment);
        }
        if ($payment->isPack()) {
            return $this->grantPack($payment);
        }

        $activated = DB::transaction(function () use ($payment): ?Subscription {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($locked->subscription_id !== null || $locked->user_id === null) {
                return null;
            }

            $change = $this->guard->change($locked->user, $locked->plan);
            $current = $change['current'];
            $starts = now();
            $carried = 0;
            if ($current && $current->ends_at !== null && ($change['mode'] === 'later' || ($locked->is_renewal && $current->plan_id === $locked->plan_id))) {
                $starts = $current->ends_at;
            } elseif ($current) {
                $oldEnd = $current->ends_at;
                $carried = $oldEnd ? (int) now()->diffInSeconds($oldEnd) : 0;
                $current->update(['ends_at' => now()]);
            } else {
                // A free plan given by staff ends now.
                Subscription::query()->current()->where('user_id', $locked->user_id)->update(['ends_at' => now()]);
            }

            // As long as the period bought (a month, 6 months or a year), plus the days carried over.
            $ends = $starts->copy()->addMonthsNoOverflow(Plan::PERIODS[$locked->period] ?? 1)->addSeconds($carried);
            if ($carried > 0) {
                // A plan bought for later now follows the new period.
                $shift = (int) $oldEnd->diffInSeconds($ends);
                Subscription::query()->where('user_id', $locked->user_id)->where('status', Subscription::ACTIVE)->where('starts_at', '>', now())->get()
                    ->each(fn (Subscription $later) => $later->update(['starts_at' => $later->starts_at->addSeconds($shift), 'ends_at' => $later->ends_at?->addSeconds($shift)]));
            }

            $subscription = Subscription::query()->create([
                'user_id' => $locked->user_id,
                'plan_id' => $locked->plan_id,
                'status' => Subscription::ACTIVE,
                'source' => $locked->isTransfer() ? Payment::TRANSFER : (in_array($locked->provider, Payment::ONLINE, true) ? $locked->provider : 'tuwaiqpay'),
                'billing_period' => $locked->period,
                'payment_id' => $locked->id,
                'auto_renew' => (bool) ($current?->auto_renew),
                'starts_at' => $starts,
                'ends_at' => $ends,
                // Upgraded now: what it replaced and the time carried over, so a refund can give it back.
                'replaced_subscription_id' => $carried > 0 ? $current?->id : null,
                'carried_seconds' => $carried,
            ]);
            $locked->update(['status' => Payment::PAID, 'paid_at' => $locked->paid_at ?? now(), 'subscription_id' => $subscription->id]);
            // Extra uses left are carried on to the new plan.
            UsageCredit::followPlan($locked->user_id);
            $this->audit->record('payments.plan_started', $subscription, ['mode' => $change['mode'], 'replaced' => $current?->id, 'carried_days' => round($carried / 86400, 1)]);

            return $subscription;
        });

        $payment->refresh();
        if ($activated) {
            $member = $payment->user;
            $this->usage->forget($member);
            $this->entitlements->forget($member);
            $plan = $payment->plan->localized('name', $member->preferredLocale());
            $member->notify(new MemberNotification('payment_received', [
                'payment' => $payment->id,
                'plan' => $plan,
                'amount' => number_format((float) $payment->amount, 2).' '.$payment->currency,
                'until' => $activated->ends_at->timezone(config('saas.business_timezone'))->locale($member->preferredLocale() ?? config('app.locale'))->translatedFormat('j F Y'),
            ], route('billing.index')));
            app(Promos::class)->paid($payment);
            StaffAlerts::send('staff_new_subscription', ['name' => $member->name, 'plan' => (string) $payment->plan->localized('name')], route('admin.payments.show', $payment));
            $this->audit->record('payments.paid', $payment, ['plan' => $payment->plan->code, 'period' => $payment->period, 'amount' => (string) $payment->amount, 'subscription' => $activated->id]);
        }

        return $payment;
    }

    /**
     * Adds the extra uses of a paid payment's packs to the member's balance, once: they last
     * as long as the paid plan (a month if it ended before the payment was confirmed).
     */
    private function grantPack(Payment $payment): Payment
    {
        $credits = DB::transaction(function () use ($payment): array {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($locked->user_id === null || $locked->packLines() === [] || UsageCredit::query()->where('payment_id', $locked->id)->exists()) {
                return [];
            }
            $locked->update(['status' => Payment::PAID, 'paid_at' => $locked->paid_at ?? now()]);
            $until = UsageCredit::planEnd($locked->user_id);

            return array_map(fn (array $line) => UsageCredit::query()->create([
                'user_id' => $locked->user_id, 'feature_code' => $line['feature'], 'amount' => $line['amount'], 'payment_id' => $locked->id,
                'granted_at' => now(), 'expires_at' => $until === false ? now()->addMonthNoOverflow() : $until,
            ]), $locked->packLines());
        });

        $payment->refresh();
        if ($credits !== []) {
            $member = $payment->user;
            $this->usage->forget($member);
            $member->notify(new MemberNotification('pack_received', [
                'payment' => $payment->id,
                'pack' => $payment->itemLabel($member->preferredLocale()),
                'amount' => number_format((float) $payment->amount, 2).' '.$payment->currency,
            ], route('usage.index')));
            StaffAlerts::send('staff_new_subscription', ['name' => $member->name, 'plan' => $payment->itemLabel()], route('admin.payments.show', $payment));
            $this->audit->record('payments.paid', $payment, ['packs' => $payment->packLines(), 'amount' => (string) $payment->amount]);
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
