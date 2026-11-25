<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One way of getting an order to an address in a zone: a flat price, a price plus an amount
 * per kilogram, or free; optionally free above an order subtotal. Cash on delivery can be
 * allowed, with its own fee. A pickup method needs no address.
 */
#[Fillable(['shipping_zone_id', 'store_carrier_id', 'name', 'description', 'rate_type', 'price', 'per_kg', 'free_over', 'min_days', 'max_days', 'cod_allowed', 'cod_fee', 'is_pickup', 'is_active', 'sort_order'])]
class ShippingMethod extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['name', 'description'];

    public const RATE_TYPES = ['flat', 'weight', 'free'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'per_kg' => 'decimal:2',
            'free_over' => 'decimal:2',
            'cod_fee' => 'decimal:2',
            'cod_allowed' => 'boolean',
            'is_pickup' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<ShippingZone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class, 'shipping_zone_id');
    }

    /** @return BelongsTo<StoreCarrier, $this> */
    public function carrier(): BelongsTo
    {
        return $this->belongsTo(StoreCarrier::class, 'store_carrier_id');
    }

    /** The price for a parcel of this weight and an order of this subtotal (after discounts). */
    public function cost(int $grams, float $subtotal): float
    {
        if ($this->rate_type === 'free' || ($this->free_over !== null && $subtotal >= (float) $this->free_over)) {
            return 0.0;
        }
        $price = (float) $this->price;
        if ($this->rate_type === 'weight') {
            // Each started kilogram counts.
            $price += (float) $this->per_kg * (int) ceil(max(0, $grams) / 1000);
        }

        return round($price, 2);
    }
}
