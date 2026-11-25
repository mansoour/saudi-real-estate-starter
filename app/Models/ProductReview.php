<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's rating and words about a product they bought; shown once staff approve it,
 * optionally with the store's reply.
 */
#[Fillable(['product_id', 'user_id', 'order_id', 'rating', 'title', 'body', 'status', 'reply'])]
class ProductReview extends Model
{
    public const STATUSES = ['pending', 'approved', 'rejected'];

    protected function casts(): array
    {
        return ['rating' => 'integer'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
