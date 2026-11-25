<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A code customers type in the cart: a percentage or a fixed amount off, or free shipping.
 * It may need a minimum subtotal, apply only to some products or categories, cap the amount
 * it takes off, run between dates, and be limited in uses (in all and per customer email).
 */
#[Fillable(['code', 'description', 'type', 'value', 'min_subtotal', 'max_discount', 'product_ids', 'category_ids', 'starts_at', 'ends_at', 'max_uses', 'max_uses_per_customer', 'is_active', 'created_by'])]
class Coupon extends Model
{
    public const TYPES = ['percent', 'fixed', 'free_shipping'];

    protected static function booted(): void
    {
        static::saving(fn (Coupon $coupon) => $coupon->code = self::normalize($coupon->code));
    }

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'min_subtotal' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'product_ids' => 'array',
            'category_ids' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'max_uses' => 'integer',
            'max_uses_per_customer' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public static function normalize(?string $code): string
    {
        return strtoupper(trim((string) $code));
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** Limited to some products or categories. */
    public function isLimited(): bool
    {
        return ! empty($this->product_ids) || ! empty($this->category_ids);
    }

    public function appliesTo(Product $product): bool
    {
        if (! $this->isLimited()) {
            return true;
        }

        return in_array($product->id, array_map('intval', $this->product_ids ?? []), true)
            || ($product->category_id !== null && in_array($product->category_id, $this->categoryFamily(), true));
    }

    /**
     * The chosen categories and their sub-categories.
     *
     * @return list<int>
     */
    private function categoryFamily(): array
    {
        $ids = array_map('intval', $this->category_ids ?? []);

        return $ids === [] ? [] : array_values(array_unique([...$ids, ...StoreCategory::query()->whereIn('parent_id', $ids)->pluck('id')->all()]));
    }
}
