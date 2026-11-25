<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One answer to an option: "Medium" for size, "Blue" for colour. */
#[Fillable(['product_option_id', 'value', 'sort_order'])]
class ProductOptionValue extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['value'];

    /** @return BelongsTo<ProductOption, $this> */
    public function option(): BelongsTo
    {
        return $this->belongsTo(ProductOption::class, 'product_option_id');
    }
}
