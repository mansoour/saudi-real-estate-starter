<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One code from a digital product's pool (a license key, a gift card, an account): stored
 * encrypted, given to one order item when it is paid, and never given twice.
 */
#[Fillable(['product_id', 'product_variant_id', 'code', 'code_hash', 'order_item_id', 'assigned_at', 'created_by'])]
class LicenseKey extends Model
{
    protected $hidden = ['code', 'code_hash'];

    protected function casts(): array
    {
        return ['code' => 'encrypted', 'assigned_at' => 'datetime'];
    }

    public static function hash(string $code): string
    {
        return hash('sha256', trim($code));
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<OrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /** The code with all but its last four characters hidden, for staff lists. */
    public function masked(): string
    {
        $code = (string) $this->code;

        return str_repeat('•', max(4, mb_strlen($code) - 4)).mb_substr($code, -4);
    }
}
