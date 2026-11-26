<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something the store sells: a physical item that is shipped, or a digital one delivered
 * once paid (download links, a license key from the product's pool, a fixed text such as an
 * access link, or by hand by staff). A product may have options (size, colour) whose
 * combinations are its variants, each with its own stock and, optionally, price.
 */
#[Fillable([
    'type', 'status', 'slug', 'name', 'summary', 'description', 'category_id', 'brand_id', 'sku', 'price', 'compare_at_price', 'cost_price',
    'is_taxable', 'track_stock', 'stock', 'allow_backorder', 'low_stock_threshold', 'weight_grams', 'max_per_order',
    'delivery_mode', 'delivery_text', 'download_limit', 'download_days', 'is_featured', 'seo_title', 'seo_description', 'sort_order', 'published_at',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasLocalizedFields;

    public const PHYSICAL = 'physical';

    public const DIGITAL = 'digital';

    public const TYPES = [self::PHYSICAL, self::DIGITAL];

    public const STATUSES = ['draft', 'active', 'archived'];

    /** How a digital product reaches the customer: files to download, a license key, a fixed text, or by staff. */
    public const DELIVERY_MODES = ['download', 'keys', 'text', 'manual'];

    public const LOCALIZED = ['name', 'summary', 'description', 'delivery_text', 'seo_title', 'seo_description'];

    public const DISK = 'media';

    /**
     * Arabic letters searched as one: the forms of alef, taa marbuta and haa, alef maqsura
     * and yaa; Arabic and Persian digits as Western ones.
     */
    private const SEARCH_LETTERS = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    protected static function booted(): void
    {
        // Names, summaries and codes in every language as plain searchable text, for the shop's search.
        static::saving(function (Product $product): void {
            $variantSkus = $product->exists ? $product->variants()->pluck('sku')->all() : [];
            $product->search_text = self::searchTextFrom((array) $product->name, (array) $product->summary, $product->sku, $variantSkus);
        });
    }

    /**
     * The text a product is found by: its names and summaries in every language, its SKU and
     * its variants' SKUs.
     *
     * @param  array<string, mixed>  $name
     * @param  array<string, mixed>  $summary
     * @param  list<string|null>  $variantSkus
     */
    public static function searchTextFrom(array $name, array $summary, ?string $sku, array $variantSkus = []): string
    {
        $words = collect([...array_values($name), ...array_values($summary), $sku, ...$variantSkus])
            ->filter(fn ($value) => is_string($value) && trim($value) !== '')->implode(' ');

        return self::searchable(mb_substr($words, 0, 5000));
    }

    /**
     * Text as it is compared in searches: lower case, without Arabic diacritics or tatweel,
     * and with the letters people type interchangeably made one (so أحمر finds احمر).
     */
    public static function searchable(string $text): string
    {
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', mb_strtolower($text)) ?? $text;

        return strtr($text, self::SEARCH_LETTERS);
    }

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'is_taxable' => 'boolean',
            'track_stock' => 'boolean',
            'stock' => 'integer',
            'allow_backorder' => 'boolean',
            'low_stock_threshold' => 'integer',
            'weight_grams' => 'integer',
            'max_per_order' => 'integer',
            'download_limit' => 'integer',
            'download_days' => 'integer',
            'is_featured' => 'boolean',
            'rating_average' => 'decimal:2',
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<StoreCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(StoreCategory::class, 'category_id');
    }

    /** @return BelongsTo<StoreBrand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(StoreBrand::class, 'brand_id');
    }

    /** @return HasMany<ProductImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<ProductOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(ProductOption::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<ProductFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(ProductFile::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<LicenseKey, $this> */
    public function licenseKeys(): HasMany
    {
        return $this->hasMany(LicenseKey::class);
    }

    /** @return HasMany<ProductReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class);
    }

    /** @return HasMany<StockMovement, $this> */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * On sale in the shop: active and published (now or earlier).
     *
     * @param  Builder<Product>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->where('status', 'active')->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    /**
     * Products whose names, summaries or SKU contain $search, in any language and however
     * its Arabic is spelled.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeSearch(Builder $query, string $search): void
    {
        $term = self::searchable(trim($search));
        if ($term === '') {
            return;
        }
        $query->where('search_text', 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%');
    }

    /** Rebuilds the search text without touching the product (a variant's SKU changed). */
    public function refreshSearchText(): void
    {
        $text = self::searchTextFrom((array) $this->name, (array) $this->summary, $this->sku, $this->variants()->pluck('sku')->all());
        static::query()->whereKey($this->id)->toBase()->update(['search_text' => $text]);
        $this->setRawAttributes(['search_text' => $text] + $this->getAttributes(), true);
    }

    /**
     * Products that can be bought for a price between $min and $max: their own price, or,
     * for products with options, the price of any active variant (its own, else the product's).
     *
     * @param  Builder<Product>  $query
     */
    public function scopePricedBetween(Builder $query, ?float $min, ?float $max): void
    {
        if ($min === null && $max === null) {
            return;
        }
        // Cast, so the price compares as a number on every database (SQLite gives COALESCE no type).
        $inRange = function ($q, string $price) use ($min, $max): void {
            if ($min !== null) {
                $q->whereRaw('CAST('.$price.' AS DECIMAL(10,2)) >= ?', [$min]);
            }
            if ($max !== null) {
                $q->whereRaw('CAST('.$price.' AS DECIMAL(10,2)) <= ?', [$max]);
            }
        };
        $query->where(fn ($any) => $any
            ->where(function ($plain) use ($inRange): void {
                $plain->whereDoesntHave('variants', fn ($v) => $v->where('is_active', true));
                $inRange($plain, 'products.price');
            })
            ->orWhereHas('variants', function ($variant) use ($inRange): void {
                $variant->where('is_active', true);
                $inRange($variant, 'COALESCE(product_variants.price, products.price)');
            }));
    }

    public function isVisible(): bool
    {
        return $this->status === 'active' && ($this->published_at === null || $this->published_at->isPast());
    }

    public function isDigital(): bool
    {
        return $this->type === self::DIGITAL;
    }

    public function isPhysical(): bool
    {
        return $this->type === self::PHYSICAL;
    }

    /** Has options to choose from: the customer picks a variant. */
    public function hasVariants(): bool
    {
        return $this->relationLoaded('variants') ? $this->variants->isNotEmpty() : $this->variants()->exists();
    }

    /**
     * How many can still be sold: null when stock is not counted. License keys are the stock
     * of a product delivered by key.
     */
    public function available(?ProductVariant $variant = null): ?int
    {
        if ($this->isDigital() && $this->delivery_mode === 'keys') {
            return $this->licenseKeys()->whereNull('order_item_id')->when($variant, fn ($q) => $q->where(fn ($w) => $w->whereNull('product_variant_id')->orWhere('product_variant_id', $variant->id)))->count();
        }
        if (! $this->track_stock || $this->allow_backorder) {
            return null;
        }

        return max(0, $variant ? $variant->stock : $this->stock);
    }

    public function inStock(?ProductVariant $variant = null): bool
    {
        if ($variant === null && $this->hasVariants()) {
            return $this->variants->where('is_active', true)->contains(fn (ProductVariant $v) => ($this->available($v) ?? 1) > 0);
        }

        return ($this->available($variant) ?? 1) > 0;
    }

    /** Stock at or under the product's warning level (or the store's). */
    public function isLowStock(int $threshold): bool
    {
        return $this->track_stock && ! $this->hasVariants() && $this->stock <= ($this->low_stock_threshold ?? $threshold);
    }

    /** The lowest and highest price across its variants (or its own price twice). */
    public function priceRange(): array
    {
        $prices = $this->relationLoaded('variants') && $this->variants->isNotEmpty()
            ? $this->variants->where('is_active', true)->map(fn (ProductVariant $v) => (float) ($v->price ?? $this->price))
            : collect([(float) $this->price]);

        return [(float) $prices->min(), (float) $prices->max()];
    }

    public function onSale(?ProductVariant $variant = null): bool
    {
        $compare = $variant?->compare_at_price ?? $this->compare_at_price;

        return $compare !== null && (float) $compare > (float) ($variant?->price ?? $this->price);
    }

    public function coverImage(): ?ProductImage
    {
        return $this->relationLoaded('images') ? $this->images->first() : $this->images()->first();
    }

    public function url(): string
    {
        return route('shop.product', $this->slug);
    }
}
