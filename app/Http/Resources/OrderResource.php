<?php

namespace App\Http\Resources;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Shipment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A member's order: its status, amounts, items and parcels (no staff notes, no delivery
 * contents: those are on the order's page).
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'number' => $this->number,
            'status' => $this->status,
            'payment_status' => $this->payment_status,
            'payment_method' => $this->payment_method,
            'fulfillment_status' => $this->fulfillment_status,
            'currency' => $this->currency,
            'subtotal' => (float) $this->subtotal,
            'discount' => (float) $this->discount_amount,
            'shipping' => (float) $this->shipping_amount,
            'cod_fee' => (float) $this->cod_fee,
            'tax' => (float) $this->tax_amount,
            'total' => (float) $this->total,
            'refunded' => (float) $this->refunded_amount,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (OrderItem $item) => [
                'name' => $item->displayName(),
                'variant' => $item->variantLabel(),
                'type' => $item->type,
                'quantity' => $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'total' => (float) $item->total,
                'delivered' => $item->isDigital() ? $item->delivered_at !== null : null,
            ])->values()),
            'shipments' => $this->whenLoaded('shipments', fn () => $this->shipments->map(fn (Shipment $shipment) => [
                'status' => $shipment->status,
                'carrier' => $shipment->carrier_name,
                'tracking_number' => $shipment->tracking_number,
                'tracking_url' => $shipment->tracking_url,
                'shipped_at' => $shipment->shipped_at?->toIso8601String(),
                'delivered_at' => $shipment->delivered_at?->toIso8601String(),
            ])->values()),
            'url' => route('orders.show', $this->resource),
            'placed_at' => $this->created_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
        ];
    }
}
