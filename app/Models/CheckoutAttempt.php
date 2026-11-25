<?php

namespace App\Models;

use Database\Factories\CheckoutAttemptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone at checkout for a plan, signed in or not (App\Billing\Checkouts\CheckoutTracker): where
 * they came from, what is chosen now, each change they made there, how far they got and the
 * payment it led to. Open (not completed) ones are the abandoned checkouts in Admin → Billing,
 * and the members among them can be reminded. Kept 12 months.
 */
#[Fillable(['token', 'user_id', 'visitor_uuid', 'visit_uuid', 'plan_id', 'period', 'method', 'payment_account_id', 'promo', 'mobile', 'entry', 'stage', 'payment_id', 'events', 'started_at', 'last_seen_at', 'completed_at', 'reminders_sent', 'last_reminded_at', 'locale'])]
class CheckoutAttempt extends Model
{
    /** @use HasFactory<CheckoutAttemptFactory> */
    use HasFactory, Prunable;

    /** How far they got, in order: checkout opened, sent to sign up or sign in, payment started, paid. */
    public const STAGES = ['checkout', 'signup', 'payment', 'paid'];

    /** The changes recorded on the checkout page. */
    public const EVENTS = ['period', 'method', 'account', 'mobile', 'accept', 'promo', 'submit'];

    /** Where they opened checkout from. */
    public const ENTRIES = ['pricing', 'site', 'outside'];

    /** Changes kept per checkout, the latest. */
    public const MAX_EVENTS = 150;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'events' => 'array',
            'started_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'completed_at' => 'datetime',
            'last_reminded_at' => 'datetime',
            'reminders_sent' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<AnalyticsSession, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(AnalyticsSession::class, 'visit_uuid', 'uuid');
    }

    /** @return BelongsTo<PaymentAccount, $this> */
    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(PaymentAccount::class);
    }

    /**
     * Left before paying.
     *
     * @param  Builder<CheckoutAttempt>  $query
     */
    public function scopeAbandoned(Builder $query): void
    {
        $query->whereNull('completed_at');
    }

    /** Where it stands: its stage, or how its payment ended (failed, expired, cancelled). */
    public function outcome(): string
    {
        $status = $this->payment?->status;

        return match (true) {
            $this->completed_at !== null => 'paid',
            in_array($status, [Payment::FAILED, Payment::EXPIRED, Payment::CANCELLED], true) => 'payment_'.$status,
            $status === Payment::REVIEW => 'payment_review',
            default => $this->stage,
        };
    }

    /** @return Builder<CheckoutAttempt> */
    public function prunable(): Builder
    {
        return static::query()->where('last_seen_at', '<', now()->subYear());
    }
}
