<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * One combination of a product's options (Medium · Blue) with its own stock and SKU; its
 * price and weight fall back to the product's when left empty.
 */
#[Fillable(['product_id', 'option_value_ids', 'sku', 'price', 'compare_at_price', 'stock', 'weight_grams', 'product_image_id', 'is_active', 'sort_order'])]
class ProductVariant extends Model
{
    protected static function booted(): void
    {
        // A variant's SKU finds its product in searches.
        static::saved(function (ProductVariant $variant): void {
            if ($variant->wasRecentlyCreated || $variant->wasChanged('sku')) {
                $variant->product?->refreshSearchText();
            }
        });
        static::deleted(fn (ProductVariant $variant) => $variant->product?->refreshSearchText());
    }

    protected function casts(): array
    {
        return [
            'option_value_ids' => 'array',
            'price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'stock' => 'integer',
            'weight_grams' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductImage, $this> */
    public function image(): BelongsTo
    {
        return $this->belongsTo(ProductImage::class, 'product_image_id');
    }

    public function effectivePrice(): float
    {
        return (float) ($this->price ?? $this->product->price);
    }

    /**
     * The chosen values in each language, e.g. ["en" => "Medium · Blue", "ar" => "وسط · أزرق"].
     *
     * @return array<string, string>
     */
    public function names(): array
    {
        /** @var Collection<int, ProductOptionValue> $values */
        $values = ProductOptionValue::query()->with('option')->whereIn('id', $this->option_value_ids ?? [])->get()
            ->sortBy(fn (ProductOptionValue $value) => [$value->option->sort_order, $value->option->id])->values();
        $locales = $values->flatMap(fn (ProductOptionValue $value) => array_keys((array) $value->value))->unique();

        return $locales->mapWithKeys(fn (string $locale) => [$locale => $values->map(fn (ProductOptionValue $value) => $value->localized('value', $locale))->implode(' · ')])->all();
    }

    public function name(?string $locale = null): string
    {
        $names = $this->names();

        return $names[$locale ?? app()->getLocale()] ?? $names['en'] ?? (reset($names) ?: '');
    }
}
