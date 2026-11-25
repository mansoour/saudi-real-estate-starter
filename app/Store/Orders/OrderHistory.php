<?php

namespace App\Store\Orders;

use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\User;
use App\Services\Audit\AuditLogger;

/**
 * Writes an order's history (OrderEvent) and the audit log in one step. Public events show
 * on the customer's order page.
 */
class OrderHistory
{
    /** Events the customer sees on their order page. */
    public const PUBLIC = ['placed', 'paid', 'shipped', 'shipment_updated', 'delivered', 'digital_delivered', 'completed', 'cancelled', 'refunded', 'message', 'request_answered'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array<string, scalar|null>  $data */
    public function record(Order $order, string $type, array $data = [], ?User $actor = null, ?bool $public = null): OrderEvent
    {
        $event = $order->events()->create([
            'type' => $type,
            'data' => $data === [] ? null : $data,
            'is_public' => $public ?? in_array($type, self::PUBLIC, true),
            'actor_id' => $actor?->id,
            'created_at' => now(),
        ]);
        $this->audit->record('orders.'.$type, $order, ['number' => $order->number, ...array_filter($data, fn ($value) => is_scalar($value))], actor: $actor);

        return $event;
    }
}
