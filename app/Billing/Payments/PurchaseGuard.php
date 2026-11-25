<?php

namespace App\Billing\Payments;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;

/**
 * Whether a member may start a payment now, and how a plan bought now starts. One order at
 * a time: an unpaid order (or a receipt waiting for staff) must be paid, confirmed or
 * cancelled first. With a paid plan running, a member may buy the same plan again or a
 * higher one, which starts when the payment is confirmed (with a fresh allowance) and gets
 * the days left on the current plan added to its end; or a lower one, which starts when the
 * current plan ends. One plan bought for later at a time. Extra-use packs only need no open
 * order. Checked when the checkout opens and again when paying; PaymentSync applies change().
 */
class PurchaseGuard
{
    /**
     * Null when the member may pay (for $plan, or for a pack without one); otherwise why
     * not, with the order or plan in the way.
     *
     * @return array{reason: 'pending'|'review'|'queued', payment?: Payment, subscription?: Subscription}|null
     */
    public function blocker(User $user, ?Plan $plan = null): ?array
    {
        $open = Payment::query()->where('user_id', $user->id)
            ->where(fn ($q) => $q->where('status', Payment::REVIEW)->orWhere(fn ($p) => $p->awaiting()))
            ->latest('id')->first();
        if ($open) {
            return ['reason' => $open->inReview() ? 'review' : 'pending', 'payment' => $open];
        }

        if ($plan === null) {
            return null;
        }

        $queued = Subscription::query()->where('user_id', $user->id)->where('status', Subscription::ACTIVE)
            ->where('starts_at', '>', now())->with('plan')->orderBy('starts_at')->first();

        return $queued ? ['reason' => 'queued', 'subscription' => $queued] : null;
    }

    /**
     * How $plan starts if bought now: "new" (no paid plan running), "now" (the same or a
     * higher plan: from confirmation, with the days left on the current plan added at the
     * end) or "later" (a lower plan: when the current one ends).
     *
     * @return array{mode: 'new'|'now'|'later', current: Subscription|null, days_left: int}
     */
    public function change(User $user, Plan $plan): array
    {
        // A free trial is not a plan bought: paying ends it, with no days carried.
        $current = Subscription::query()->current()->paid()->where('user_id', $user->id)
            ->whereHas('plan', fn ($q) => $q->where('is_free', false))
            ->with('plan')->latest('starts_at')->first();
        if ($current === null) {
            return ['mode' => 'new', 'current' => null, 'days_left' => 0];
        }

        $daysLeft = $current->ends_at ? (int) ceil(now()->diffInSeconds($current->ends_at) / 86400) : 0;
        $lower = $current->ends_at !== null && $plan->isNot($current->plan) && $plan->isLowerThan($current->plan);

        return ['mode' => $lower ? 'later' : 'now', 'current' => $current, 'days_left' => $daysLeft];
    }
}
