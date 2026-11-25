<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A shelf of the shop, optionally inside another (one level of sub-categories). */
#[Fillable(['parent_id', 'slug', 'name', 'description', 'image_path', 'is_active', 'sort_order'])]
class StoreCategory extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['name', 'description'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<StoreCategory, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<StoreCategory, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }

    /** @param  Builder<StoreCategory>  $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * This category and its sub-categories' ids, for listing everything on its shelf.
     *
     * @return list<int>
     */
    public function familyIds(): array
    {
        return [$this->id, ...self::query()->where('parent_id', $this->id)->pluck('id')->all()];
    }
}
