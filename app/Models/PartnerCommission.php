<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a partner earns on one paid payment made with their code. "earned": counted, and payable
 * once the refund window has passed (available_at); "paid": included in a payout; "reversed": the
 * payment was refunded before the payout. A refund after the payout adds a negative "earned"
 * row, taken off the next payout.
 */
#[Fillable(['partner_id', 'payment_id', 'promo_code_id', 'base_amount', 'percent', 'amount', 'currency', 'status', 'available_at', 'payout_id', 'note'])]
class PartnerCommission extends Model
{
    protected function casts(): array
    {
        return ['base_amount' => 'decimal:2', 'amount' => 'decimal:2', 'percent' => 'integer', 'available_at' => 'datetime'];
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<PromoCode, $this> */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    /** The state people see: waiting for the refund window, ready to pay, paid or cancelled. */
    public function state(): string
    {
        return match (true) {
            $this->status === 'earned' && $this->available_at->isFuture() => 'pending',
            $this->status === 'earned' => 'available',
            default => $this->status,
        };
    }
}
