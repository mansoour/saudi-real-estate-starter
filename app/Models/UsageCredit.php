<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Extra uses a member bought (an extra-use pack): a balance spent once the month's allowance
 * is used up (App\Billing\FeatureUsage), kept from month to month, lasting until the member's
 * paid plan ends and carried on to a renewal, upgrade or plan bought for later (followPlan).
 * A pack none of whose uses were spent can be refunded; it is then removed. Staff can also give
 * extra uses (Admin → Members): those have no payment, and keep who gave them and their note.
 */
#[Fillable(['user_id', 'feature_code', 'amount', 'used', 'payment_id', 'granted_by', 'note', 'granted_at', 'expires_at'])]
class UsageCredit extends Model
{
    protected function casts(): array
    {
        return ['amount' => 'integer', 'used' => 'integer', 'granted_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The staff member who gave these extra uses. @return BelongsTo<User, $this> */
    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * When the member's paid plans run out: the end of the last one running or bought for
     * later; null when one has no end; false when there is no paid plan.
     */
    public static function planEnd(int $userId): CarbonInterface|false|null
    {
        $plans = Subscription::query()->paid()->where('user_id', $userId)->where('status', Subscription::ACTIVE)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->whereHas('plan', fn ($q) => $q->where('is_free', false))->get(['ends_at']);

        if ($plans->isEmpty()) {
            return false;
        }

        return $plans->contains(fn (Subscription $plan) => $plan->ends_at === null) ? null : $plans->max('ends_at');
    }

    /**
     * The member's extra uses that have not ended follow their paid plan: carried to its new
     * end after a renewal, upgrade or plan bought for later; ended now when no paid plan is left.
     */
    public static function followPlan(int $userId): void
    {
        $end = self::planEnd($userId);

        self::query()->where('user_id', $userId)->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->update(['expires_at' => $end === false ? now() : $end]);
    }
}
