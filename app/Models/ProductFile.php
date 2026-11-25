<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file a digital product delivers, kept on the private uploads disk (or R2): customers
 * reach it only through their own download link (DownloadGrant).
 */
#[Fillable(['product_id', 'product_variant_id', 'name', 'path', 'size', 'mime', 'sort_order'])]
class ProductFile extends Model
{
    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
