<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A parcel sent for an order: which items (order item id => quantity), the carrier and its
 * tracking number and link; delivered when staff (or the carrier's update) say so.
 */
#[Fillable(['order_id', 'store_carrier_id', 'carrier_name', 'tracking_number', 'tracking_url', 'status', 'items', 'note', 'shipped_at', 'delivered_at', 'created_by'])]
class Shipment extends Model
{
    public const STATUSES = ['shipped', 'in_transit', 'out_for_delivery', 'delivered', 'returned'];

    protected function casts(): array
    {
        return ['items' => 'array', 'shipped_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<StoreCarrier, $this> */
    public function carrier(): BelongsTo
    {
        return $this->belongsTo(StoreCarrier::class, 'store_carrier_id');
    }
}
