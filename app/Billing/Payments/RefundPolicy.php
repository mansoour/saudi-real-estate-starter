<?php

namespace App\Billing\Payments;

use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The refund policy's conditions (Refund policy page): a plan payment can be refunded within
 * 3 days of paying, while the plan's metered features have been used twice at most. The
 * member's latest paid plan payment is checked when they ask (Billing → Request a refund);
 * other cases (charged twice, a plan that never started) go through the contact form.
 */
class RefundPolicy
{
    /** Days after paying a refund can be asked for (the refund policy says 3). */
    public const DAYS = 3;

    /** Metered uses (AI requests and the like) a refundable plan may have had. */
    public const MAX_USES = 2;

    /** The member's latest paid plan payment whose plan is still running or starts later. */
    public function latestPayment(User $user): ?Payment
    {
        return Payment::query()->where('user_id', $user->id)->where('status', Payment::PAID)->whereNotNull('plan_id')
            ->whereHas('subscription', fn ($q) => $q->where('status', Subscription::ACTIVE)->where(fn ($e) => $e->whereNull('ends_at')->orWhere('ends_at', '>', now())))
            ->with('subscription.plan')->latest('paid_at')->first();
    }

    /** Until when a refund can be asked for this payment. */
    public function deadline(Payment $payment): CarbonInterface
    {
        return ($payment->paid_at ?? $payment->created_at)->copy()->addDays(self::DAYS);
    }

    /** Metered uses (AI help, extra uses) since the plan this payment bought started. */
    public function usesSincePlanStarted(Payment $payment): int
    {
        $subscription = $payment->subscription;
        if ($subscription === null || $subscription->starts_at->isFuture()) {
            return 0;
        }

        return DB::table('feature_usages')->where('user_id', $payment->user_id)
            ->where('created_at', '>=', $subscription->starts_at)->count();
    }

    /** Null when the payment can be refunded now; otherwise why not: too_late or too_many_uses. */
    public function problem(Payment $payment): ?string
    {
        return match (true) {
            $this->deadline($payment)->isPast() => 'too_late',
            $this->usesSincePlanStarted($payment) > self::MAX_USES => 'too_many_uses',
            default => null,
        };
    }
}
