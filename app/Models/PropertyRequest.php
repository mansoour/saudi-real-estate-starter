<?php

namespace App\Models;

use Database\Factories\PropertyRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\URL;

/**
 * A request from a visitor, followed up by staff (Admin > Requests): a viewing of or interest in
 * a property, a property they want found ("wanted"), a property they offer to list ("listing",
 * with pictures), or a valuation. What it is about is in `details`, by kind.
 */
#[Fillable([
    'kind', 'status', 'payment_status', 'payment_mode', 'payment_amount', 'property_id', 'user_id', 'name', 'phone', 'email', 'preferred_date', 'preferred_time',
    'message', 'details', 'locale', 'assigned_to', 'staff_note', 'handled_at', 'listed_property_id',
])]
class PropertyRequest extends Model
{
    /** @use HasFactory<PropertyRequestFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['details' => 'array', 'preferred_date' => 'date', 'handled_at' => 'datetime', 'payment_amount' => 'decimal:2'];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<Property, $this> */
    public function listedProperty(): BelongsTo
    {
        return $this->belongsTo(Property::class, 'listed_property_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return HasMany<PropertyRequestImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(PropertyRequestImage::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Still waiting for staff: new or being followed up.
     *
     * @param  Builder<PropertyRequest>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', ['new', 'in_progress']);
    }

    /** Its payment page (a signed address, so a visitor without an account can open it). */
    public function paymentUrl(): ?string
    {
        return $this->payment_status ? URL::signedRoute('requests.payment', $this) : null;
    }

    /** A number to quote: R-00012. */
    public function reference(): string
    {
        return 'R-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function detail(string $key): mixed
    {
        return ($this->details ?? [])[$key] ?? null;
    }

    /** The phone as WhatsApp wants it (digits with the country code), for a chat link. */
    public function whatsappNumber(): string
    {
        return ltrim($this->phone, '+');
    }
}
