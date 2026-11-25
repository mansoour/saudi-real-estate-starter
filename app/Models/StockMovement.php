<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change to a product's (or variant's) stock and why: an order, a cancelled or refunded
 * order giving it back, a delivery from a supplier, or a count by staff.
 */
#[Fillable(['product_id', 'product_variant_id', 'change', 'stock_after', 'reason', 'order_id', 'actor_id', 'note', 'created_at'])]
class StockMovement extends Model
{
    public const UPDATED_AT = null;

    public const REASONS = ['order', 'released', 'returned', 'restock', 'correction'];

    protected function casts(): array
    {
        return ['change' => 'integer', 'stock_after' => 'integer', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
