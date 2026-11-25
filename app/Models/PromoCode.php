<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A code members type at checkout for a discount on the price. It may be limited to plans,
 * periods, dates, a number of uses (in all and per member) and first payments; it may belong
 * to a partner, who then earns a commission on every paid payment made with it.
 */
#[Fillable(['code', 'description', 'discount_percent', 'partner_id', 'commission_percent', 'plan_ids', 'periods', 'starts_at', 'ends_at', 'max_uses', 'max_uses_per_member', 'first_payment_only', 'is_active', 'created_by'])]
class PromoCode extends Model
{
    /** The most a code can take off. */
    public const MAX_PERCENT = 90;

    protected static function booted(): void
    {
        static::saving(fn (PromoCode $code) => $code->code = self::normalize($code->code));
    }

    protected function casts(): array
    {
        return [
            'discount_percent' => 'integer',
            'commission_percent' => 'integer',
            'plan_ids' => 'array',
            'periods' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'max_uses' => 'integer',
            'max_uses_per_member' => 'integer',
            'first_payment_only' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** Codes are matched in capitals, without spaces. */
    public static function normalize(?string $code): string
    {
        return mb_strtoupper(preg_replace('/\s+/', '', (string) $code) ?? '');
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** What the partner earns on a payment: their own rate, else the discount's. */
    public function commissionPercent(): int
    {
        return (int) ($this->commission_percent ?? $this->discount_percent);
    }
}
