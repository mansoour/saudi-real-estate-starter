<?php

namespace App\Store;

use App\Models\Coupon;
use App\Models\Order;
use App\Store\Cart\CartLine;
use Illuminate\Support\Collection;

/**
 * Whether a coupon can be used on a cart, and how much it takes off. Uses are counted from
 * orders that were not cancelled; per customer, by email (and member, when signed in).
 */
class Coupons
{
    public function find(?string $code): ?Coupon
    {
        $code = Coupon::normalize($code);

        return $code === '' ? null : Coupon::query()->where('code', $code)->first();
    }

    /**
     * Why the coupon can't be used now (inactive, not_started, ended, used_up, used_by_you,
     * minimum, no_items), or null when it can.
     *
     * @param  Collection<int, CartLine>  $lines
     */
    public function problem(Coupon $coupon, Collection $lines, ?string $email = null, ?int $userId = null): ?string
    {
        if (! $coupon->is_active) {
            return 'inactive';
        }
        if ($coupon->starts_at?->isFuture()) {
            return 'not_started';
        }
        if ($coupon->ends_at?->isPast()) {
            return 'ended';
        }
        $used = $this->uses($coupon);
        if ($coupon->max_uses !== null && $used >= $coupon->max_uses) {
            return 'used_up';
        }
        if ($coupon->max_uses_per_customer !== null && ($email !== null || $userId !== null) && $this->uses($coupon, $email, $userId) >= $coupon->max_uses_per_customer) {
            return 'used_by_you';
        }
        $eligible = $this->eligibleSubtotal($coupon, $lines);
        if ($coupon->isLimited() && $eligible <= 0) {
            return 'no_items';
        }
        if ($coupon->min_subtotal !== null && (float) $lines->sum(fn (CartLine $line) => $line->total()) < (float) $coupon->min_subtotal) {
            return 'minimum';
        }

        return null;
    }

    /**
     * The amount taken off the items (not shipping; free shipping is applied to the shipping price).
     *
     * @param  Collection<int, CartLine>  $lines
     */
    public function discount(Coupon $coupon, Collection $lines): float
    {
        $eligible = $this->eligibleSubtotal($coupon, $lines);
        $amount = match ($coupon->type) {
            'percent' => $eligible * min(100, (float) $coupon->value) / 100,
            'fixed' => min($eligible, (float) $coupon->value),
            default => 0.0,
        };
        if ($coupon->max_discount !== null) {
            $amount = min($amount, (float) $coupon->max_discount);
        }

        return round(max(0, $amount), 2);
    }

    /** @param  Collection<int, CartLine>  $lines */
    public function eligibleSubtotal(Coupon $coupon, Collection $lines): float
    {
        return round((float) $lines->filter(fn (CartLine $line) => $coupon->appliesTo($line->product))->sum(fn (CartLine $line) => $line->total()), 2);
    }

    public function uses(Coupon $coupon, ?string $email = null, ?int $userId = null): int
    {
        return Order::query()->where('coupon_id', $coupon->id)->whereNotIn('status', [Order::CANCELLED])
            ->when($email !== null || $userId !== null, fn ($q) => $q->where(fn ($w) => $w
                ->when($email !== null, fn ($e) => $e->orWhere('customer_email', mb_strtolower((string) $email)))
                ->when($userId !== null, fn ($u) => $u->orWhere('user_id', $userId))))
            ->count();
    }
}
