<?php

namespace App\Http\Resources;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A product on sale, in the request's language; the full page (description, options and
 * variants) only when loaded for one product.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        [$low, $high] = $this->priceRange();

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'type' => $this->type,
            'name' => $this->localized('name'),
            'summary' => $this->localized('summary'),
            'price' => $low,
            'price_max' => $high,
            'compare_at_price' => $this->compare_at_price !== null ? (float) $this->compare_at_price : null,
            'currency' => (string) config('saas.currency'),
            'in_stock' => $this->inStock(),
            'rating' => $this->rating_count > 0 ? ['average' => (float) $this->rating_average, 'count' => $this->rating_count] : null,
            'category' => $this->whenLoaded('category', fn () => $this->category ? ['slug' => $this->category->slug, 'name' => $this->category->localized('name')] : null),
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn (ProductImage $image) => ['url' => $image->url(), 'thumbnail' => $image->url(480), 'alt' => $image->localized('alt')])->values()),
            'url' => $this->url(),
            'description' => $this->when($request->routeIs('api.v1.store.products.show'), fn () => $this->localized('description')),
            'options' => $this->when($request->routeIs('api.v1.store.products.show') && $this->relationLoaded('options'), fn () => $this->options->map(fn ($option) => [
                'name' => $option->localized('name'),
                'values' => $option->values->map(fn ($value) => ['id' => $value->id, 'name' => $value->localized('value')])->values(),
            ])->values()),
            'variants' => $this->when($request->routeIs('api.v1.store.products.show') && $this->relationLoaded('variants'), fn () => $this->variants->map(fn (ProductVariant $variant) => [
                'id' => $variant->id,
                'values' => array_map('intval', $variant->option_value_ids ?? []),
                'name' => $variant->name(),
                'sku' => $variant->sku,
                'price' => $variant->effectivePrice(),
                'in_stock' => ($this->available($variant) ?? 1) > 0,
            ])->values()),
        ];
    }
}
