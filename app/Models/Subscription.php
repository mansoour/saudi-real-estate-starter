<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member on a plan for a period. Assigned by staff ("manual") or bought online
 * ("tuwaiqpay", activated only after the provider's API confirms the payment). Auto-renew
 * only takes effect once recurring payments are switched on (App\Billing\Payments\Renewals).
 */
#[Fillable(['user_id', 'plan_id', 'status', 'source', 'billing_period', 'payment_id', 'auto_renew', 'starts_at', 'ends_at', 'renewal_reminded_at', 'cancelled_at', 'replaced_subscription_id', 'carried_seconds', 'notes', 'created_by'])]
class Subscription extends Model
{
    public const ACTIVE = 'active';

    /** The source of a paid plan's free trial (App\Billing\Trials). */
    public const TRIAL = 'trial';

    public const CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'renewal_reminded_at' => 'datetime', 'cancelled_at' => 'datetime', 'auto_renew' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** current, upcoming (starts later), ended or cancelled. */
    public function state(): string
    {
        return match (true) {
            $this->status === self::CANCELLED => 'cancelled',
            $this->starts_at->isFuture() => 'upcoming',
            $this->ends_at !== null && ! $this->ends_at->isFuture() => 'ended',
            default => 'current',
        };
    }

    /**
     * In effect now: active, started, not yet ended.
     *
     * @param  Builder<Subscription>  $query
     */
    public function isTrial(): bool
    {
        return $this->source === self::TRIAL;
    }

    /** Leaves out free trials, for what counts paying members. */
    public function scopePaid(Builder $query): void
    {
        $query->where('source', '!=', self::TRIAL);
    }

    public function scopeCurrent(Builder $query): void
    {
        $query->where('status', self::ACTIVE)->where('starts_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }
}
