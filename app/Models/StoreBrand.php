<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Who makes a product, shown on it and used to filter the shop. */
#[Fillable(['slug', 'name', 'logo_path', 'is_active', 'sort_order'])]
class StoreBrand extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['name'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'brand_id');
    }
}
