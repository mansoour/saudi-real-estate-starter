<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer asking to cancel an order, or to return items they received (order item id =>
 * quantity), for staff to approve or decline.
 */
#[Fillable(['order_id', 'type', 'reason', 'details', 'items', 'status', 'staff_note', 'decided_by', 'decided_at'])]
class OrderRequest extends Model
{
    public const TYPES = ['cancel', 'return'];

    public const REASONS = ['changed_mind', 'wrong_item', 'damaged', 'not_as_described', 'late', 'other'];

    public const STATUSES = ['open', 'approved', 'declined'];

    protected function casts(): array
    {
        return ['items' => 'array', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
