<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer's own link to one file of a digital product they bought, optionally limited
 * in downloads and days. Staff can reset or revoke it.
 */
#[Fillable(['order_item_id', 'product_file_id', 'token', 'downloads', 'max_downloads', 'expires_at', 'last_downloaded_at', 'is_revoked'])]
class DownloadGrant extends Model
{
    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'downloads' => 'integer',
            'max_downloads' => 'integer',
            'expires_at' => 'datetime',
            'last_downloaded_at' => 'datetime',
            'is_revoked' => 'boolean',
        ];
    }

    /** @return BelongsTo<OrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /** @return BelongsTo<ProductFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(ProductFile::class, 'product_file_id');
    }

    /** Why it can't be used now (revoked, expired, used_up), or null. */
    public function problem(): ?string
    {
        return match (true) {
            $this->is_revoked => 'revoked',
            $this->expires_at !== null && $this->expires_at->isPast() => 'expired',
            $this->max_downloads !== null && $this->downloads >= $this->max_downloads => 'used_up',
            default => null,
        };
    }

    public function remaining(): ?int
    {
        return $this->max_downloads === null ? null : max(0, $this->max_downloads - $this->downloads);
    }

    public function url(): string
    {
        return route('downloads.show', $this->token);
    }
}
