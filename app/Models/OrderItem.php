<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One line of an order, as it was bought: names in each language, price, quantity, its share
 * of the discount and, for digital items, how it is delivered and when it was.
 */
#[Fillable([
    'order_id', 'product_id', 'product_variant_id', 'type', 'name', 'variant_name', 'sku', 'unit_price', 'quantity', 'discount_amount', 'total',
    'is_taxable', 'weight_grams', 'delivery_mode', 'delivery_content', 'delivered_at', 'shipped_quantity', 'refunded_quantity',
])]
class OrderItem extends Model
{
    protected $hidden = ['delivery_content'];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'variant_name' => 'array',
            'unit_price' => 'decimal:2',
            'quantity' => 'integer',
            'discount_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'is_taxable' => 'boolean',
            'weight_grams' => 'integer',
            'delivery_content' => 'encrypted',
            'delivered_at' => 'datetime',
            'shipped_quantity' => 'integer',
            'refunded_quantity' => 'integer',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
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

    /** @return HasMany<LicenseKey, $this> */
    public function licenseKeys(): HasMany
    {
        return $this->hasMany(LicenseKey::class)->orderBy('id');
    }

    /** @return HasMany<DownloadGrant, $this> */
    public function downloads(): HasMany
    {
        return $this->hasMany(DownloadGrant::class)->orderBy('id');
    }

    public function isDigital(): bool
    {
        return $this->type === Product::DIGITAL;
    }

    public function isPhysical(): bool
    {
        return $this->type === Product::PHYSICAL;
    }

    public function displayName(?string $locale = null): string
    {
        return $this->pick($this->name, $locale) ?? '';
    }

    public function variantLabel(?string $locale = null): ?string
    {
        return $this->pick($this->variant_name, $locale);
    }

    /** Still to be put in a shipment. */
    public function toShip(): int
    {
        return $this->isPhysical() ? max(0, $this->quantity - $this->shipped_quantity - $this->refunded_quantity) : 0;
    }

    /** @param  array<string, string>|null  $values */
    private function pick(?array $values, ?string $locale): ?string
    {
        $values = array_filter((array) $values, fn ($v) => is_string($v) && $v !== '');

        return $values[$locale ?? app()->getLocale()] ?? $values['en'] ?? (reset($values) ?: null);
    }
}
