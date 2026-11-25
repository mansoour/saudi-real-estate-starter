<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One picture of a product; the first is its cover. */
#[Fillable(['product_id', 'path', 'alt', 'sort_order'])]
class ProductImage extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['alt'];

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** The picture's address, optionally as a lighter copy at most $width pixels wide (480 or 800). */
    public function url(?int $width = null): string
    {
        return route('media.product-image', ['image' => $this->id, 'file' => basename($this->path), ...($width ? ['w' => $width] : [])]);
    }
}
