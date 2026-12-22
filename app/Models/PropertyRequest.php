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
    'kind', 'status', 'payment_status', 'payment_mode', 'payment_amount', 'payment_total', 'paid_amount', 'payment_reference', 'payment_account_id', 'receipt_path', 'receipt_type', 'receipt_uploaded_at', 'receipt_note', 'paid_at', 'refunded_amount', 'refunded_at', 'property_id', 'user_id', 'name', 'phone', 'email', 'preferred_date', 'preferred_time',
    'message', 'details', 'locale', 'assigned_to', 'staff_note', 'handled_at', 'listed_property_id',
])]
class PropertyRequest extends Model
{
    /** @use HasFactory<PropertyRequestFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'details' => 'array', 'preferred_date' => 'date', 'handled_at' => 'datetime', 'payment_amount' => 'decimal:2', 'payment_total' => 'decimal:2', 'receipt_uploaded_at' => 'datetime',
            'paid_amount' => 'decimal:2', 'paid_at' => 'datetime', 'refunded_amount' => 'decimal:2', 'refunded_at' => 'datetime',
        ];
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

    /** The bank or wallet account the visitor paid into. @return BelongsTo<PaymentAccount, $this> */
    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(PaymentAccount::class);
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

    /** @return HasMany<PropertyRequestEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(PropertyRequestEvent::class)->latest('id');
    }

    /** Writes a line in the request's history. */
    public function record(string $type, array $data = [], ?User $by = null): void
    {
        $this->events()->create(['type' => $type, 'data' => $data ?: null, 'user_id' => $by?->id, 'created_at' => now()]);
    }

    /** What can still be paid back: what was paid, less what was refunded already. */
    public function refundable(): float
    {
        return max(0, (float) ($this->paid_amount ?? 0) - (float) ($this->refunded_amount ?? 0));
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

    /** Where the payment page sends the transfer receipt. */
    public function receiptUrl(): string
    {
        return URL::signedRoute('requests.payment.receipt', $this);
    }

    /** What kind of request it is, in words: a built-in kind, or the name of a form staff made. */
    public function kindLabel(): string
    {
        return in_array($this->kind, config('real_estate.request_kinds'), true)
            ? __('requests.kinds.'.$this->kind)
            : (RequestForm::nameOf($this->kind) ?? $this->kind);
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
