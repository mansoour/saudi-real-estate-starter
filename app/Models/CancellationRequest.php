<?php

namespace App\Models;

use Database\Factories\CancellationRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member asks for a refund of their plan payment (Billing → Request a refund), offered only
 * while the refund policy allows it (App\Billing\Payments\RefundPolicy). Staff answer it under
 * Admin → Billing → Refund requests: once the money is sent back they confirm it, and the
 * payment is recorded as refunded and the plan ends; or they decline it with a note. The member
 * can withdraw it while it is open. (Older rows may say "ended": a plan ended without a refund.)
 */
#[Fillable(['user_id', 'subscription_id', 'payment_id', 'reason', 'details', 'uses_at_request', 'status', 'staff_note', 'handled_by', 'handled_at'])]
class CancellationRequest extends Model
{
    /** @use HasFactory<CancellationRequestFactory> */
    use HasFactory;

    public const OPEN = 'open';

    public const REFUNDED = 'refunded';

    public const ENDED = 'ended';

    public const DECLINED = 'declined';

    public const WITHDRAWN = 'withdrawn';

    public const STATUSES = [self::OPEN, self::REFUNDED, self::ENDED, self::DECLINED, self::WITHDRAWN];

    /** What staff can answer. */
    public const OUTCOMES = [self::REFUNDED, self::DECLINED];

    public const REASONS = ['not_needed', 'too_expensive', 'missing_feature', 'technical', 'other'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /** The payment for the plan, while it can still be refunded (paid, not refunded yet). */
    public function refundablePayment(): ?Payment
    {
        $payment = $this->payment ?? $this->subscription?->payment;

        return $payment?->isPaid() ? $payment : null;
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    /**
     * Waiting for staff.
     *
     * @param  Builder<CancellationRequest>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', self::OPEN);
    }
}
