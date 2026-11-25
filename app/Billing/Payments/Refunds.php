<?php

namespace App\Billing\Payments;

use App\Billing\Promos;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\UsageCredit;
use App\Models\User;
use App\Services\Audit\AuditLogger;

/**
 * Records refunds staff made outside the site (Tuwaiq Pay has no refund API; transfers are
 * sent back by hand) and ends plans early. A pack can be refunded only while none of its uses
 * was spent, and its uses are then taken back; a refunded plan period ends too when staff say
 * so, and extra uses end with the paid plan. Used from a payment's page and when answering a
 * member's refund request.
 */
class Refunds
{
    public function __construct(private readonly AuditLogger $audit, private readonly PaymobClient $paymob) {}

    /** The money can be sent back through the provider that took it (Paymob, with its transaction). */
    public function canSendBack(Payment $payment): bool
    {
        return $payment->provider === 'paymob' && filled($payment->transaction_id) && $this->paymob->canRefund();
    }

    /**
     * Sends the whole amount back through Paymob, to the card it was paid with; returns the note
     * to record (Paymob's refund transaction). Nothing is recorded when Paymob refuses.
     *
     * @throws PaymobException
     */
    public function sendBack(Payment $payment, User $staff): string
    {
        $refund = $this->paymob->refund((string) $payment->transaction_id, (int) round((float) $payment->amount * 100));
        $this->audit->record('payments.refund_sent', $payment, ['provider' => 'paymob', 'refund_transaction' => (string) ($refund['id'] ?? ''), 'amount' => (string) $payment->amount], actor: $staff);

        return __('admin.payments.refunded_through', ['provider' => __('billing.providers.paymob'), 'id' => (string) ($refund['id'] ?? '—'), 'amount' => $payment->formattedAmount()]);
    }

    /** A pack some of whose uses were spent: it can no longer be refunded. */
    public function packUsed(Payment $payment): bool
    {
        return $payment->isPack() && UsageCredit::query()->where('payment_id', $payment->id)->where('used', '>', 0)->exists();
    }

    public function refund(Payment $payment, string $note, bool $endPlan, User $staff): void
    {
        $payment->update([
            'status' => Payment::REFUNDED,
            'refunded_at' => now(),
            'refund_note' => $note,
            'refunded_by' => $staff->id,
        ]);
        if ($endPlan) {
            $this->endPlan($payment->subscription);
        }
        UsageCredit::query()->where('payment_id', $payment->id)->delete();
        $this->audit->record('payments.refunded', $payment, ['amount' => (string) $payment->amount, 'end_plan' => $endPlan]);

        app(Promos::class)->refunded($payment);
    }

    /**
     * Ends a running plan now (one bought for later never starts). An upgrade gives back the plan it
     * replaced, with the time that was carried over from it; a plan bought for later starts now
     * instead of waiting. Otherwise the member is back on the free plan.
     */
    public function endPlan(?Subscription $subscription): void
    {
        if ($subscription === null || $subscription->status !== Subscription::ACTIVE) {
            return;
        }

        $wasRunning = ! $subscription->starts_at->isFuture();
        $subscription->update([
            'status' => Subscription::CANCELLED,
            'cancelled_at' => now(),
            'ends_at' => $subscription->starts_at->isFuture() ? $subscription->starts_at : now(),
        ]);

        $replaced = $subscription->replaced_subscription_id ? Subscription::query()->find($subscription->replaced_subscription_id) : null;
        if ($wasRunning && $replaced && $replaced->status === Subscription::ACTIVE && $subscription->carried_seconds > 0) {
            $replaced->update(['ends_at' => now()->addSeconds($subscription->carried_seconds)]);
        } elseif ($wasRunning) {
            // A plan bought for later starts now, keeping its length.
            Subscription::query()->where('user_id', $subscription->user_id)->where('status', Subscription::ACTIVE)->where('starts_at', '>', now())
                ->orderBy('starts_at')->limit(1)->get()
                ->each(fn (Subscription $later) => $later->update(['starts_at' => now(), 'ends_at' => $later->ends_at ? now()->addSeconds((int) $later->starts_at->diffInSeconds($later->ends_at)) : null]));
        }
        UsageCredit::followPlan($subscription->user_id);
    }
}
