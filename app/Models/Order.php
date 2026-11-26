<?php

namespace App\Models;

use App\Billing\PlanPresenter;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * An order placed in the shop, by a member or a guest. It keeps a copy of everything bought
 * and every amount (subtotal, discount, shipping, cash on delivery fee, tax, total), so it never
 * changes when the catalog does.
 *
 * Status: pending (waiting for payment) → processing (paid, or cash on delivery, being prepared)
 * → shipped → delivered → completed; or cancelled / refunded. Payment status and fulfilment
 * status are kept separately, as staff and customers read them on their own.
 */
#[Fillable([
    'number', 'access_token', 'user_id', 'locale', 'status', 'payment_status', 'fulfillment_status', 'payment_method',
    'customer_name', 'customer_email', 'customer_phone', 'whatsapp_updates', 'cod_confirmation', 'cod_confirmed_at', 'shipping_address', 'shipping_method_id', 'shipping_method_name',
    'subtotal', 'discount_amount', 'coupon_id', 'coupon_code', 'shipping_amount', 'cod_fee', 'tax_percent', 'prices_include_tax', 'tax_amount',
    'total', 'refunded_amount', 'currency', 'requires_shipping', 'has_digital', 'stock_reserved', 'customer_note', 'staff_note', 'cancel_reason',
    'expires_at', 'paid_at', 'shipped_at', 'delivered_at', 'completed_at', 'cancelled_at',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    public const PENDING = 'pending';

    public const PROCESSING = 'processing';

    public const SHIPPED = 'shipped';

    public const DELIVERED = 'delivered';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const REFUNDED = 'refunded';

    public const STATUSES = [self::PENDING, self::PROCESSING, self::SHIPPED, self::DELIVERED, self::COMPLETED, self::CANCELLED, self::REFUNDED];

    /** A cash on delivery order's confirmation on WhatsApp: sent, confirmed (by the customer or staff), declined, failed. */
    public const COD_CONFIRMATIONS = ['sent', 'confirmed', 'declined', 'failed'];

    /** Payment: unpaid (waiting), cod (to collect on delivery), paid, partially_refunded, refunded. */
    public const PAYMENT_STATUSES = ['unpaid', 'cod', 'paid', 'partially_refunded', 'refunded'];

    public const FULFILLMENT_STATUSES = ['unfulfilled', 'partial', 'fulfilled'];

    /**
     * How the customer pays: online (card, mada, Apple Pay), in instalments with Tabby or Tamara,
     * bank transfer or wallet, cash on delivery, or nothing to pay.
     */
    public const PAYMENT_METHODS = ['online', 'tabby', 'tamara', 'transfer', 'cod', 'free'];

    /** The ways to pay done on a provider's page (the customer is sent there, and can go back to pay again). */
    public const PROVIDER_METHODS = ['online', 'tabby', 'tamara'];

    /** Orders count up from here: the first is #1001. */
    private const FIRST_NUMBER = 1000;

    protected static function booted(): void
    {
        static::creating(function (Order $order): void {
            $order->access_token ??= Str::random(40);
        });
        static::created(function (Order $order): void {
            $order->forceFill(['number' => (string) (self::FIRST_NUMBER + $order->id)])->saveQuietly();
        });
    }

    protected function casts(): array
    {
        return [
            'shipping_address' => 'array',
            'shipping_method_name' => 'array',
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'shipping_amount' => 'decimal:2',
            'cod_fee' => 'decimal:2',
            'tax_percent' => 'decimal:2',
            'prices_include_tax' => 'boolean',
            'tax_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'requires_shipping' => 'boolean',
            'has_digital' => 'boolean',
            'stock_reserved' => 'boolean',
            'whatsapp_updates' => 'boolean',
            'cod_confirmed_at' => 'datetime',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    /** @return HasMany<OrderEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /** @return HasMany<Shipment, $this> */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class)->orderBy('id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('id');
    }

    /** The payment being made now, if any (the latest). */
    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    /** @return HasMany<OrderRequest, $this> */
    public function requests(): HasMany
    {
        return $this->hasMany(OrderRequest::class)->orderByDesc('id');
    }

    /** @return BelongsTo<Coupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /** @return BelongsTo<ShippingMethod, $this> */
    public function shippingMethod(): BelongsTo
    {
        return $this->belongsTo(ShippingMethod::class);
    }

    public function isPaid(): bool
    {
        return in_array($this->payment_status, ['paid', 'partially_refunded'], true);
    }

    /** Waiting for an online payment or a transfer receipt. */
    public function awaitsPayment(): bool
    {
        return $this->status === self::PENDING && $this->payment_status === 'unpaid';
    }

    /** Paid on a provider's page: by card online, or in instalments with Tabby or Tamara. */
    public function paysOnProviderPage(): bool
    {
        return in_array($this->payment_method, self::PROVIDER_METHODS, true);
    }

    public function isClosed(): bool
    {
        return in_array($this->status, [self::CANCELLED, self::REFUNDED, self::COMPLETED], true);
    }

    /** Still able to be cancelled by the customer: not shipped and nothing delivered yet. */
    public function cancellable(): bool
    {
        return in_array($this->status, [self::PENDING, self::PROCESSING], true) && $this->fulfillment_status === 'unfulfilled'
            && ! $this->items->contains(fn (OrderItem $item) => $item->delivered_at !== null);
    }

    public function shippingMethodLabel(?string $locale = null): ?string
    {
        $names = array_filter((array) $this->shipping_method_name);

        return $names[$locale ?? app()->getLocale()] ?? $names['en'] ?? (reset($names) ?: null);
    }

    public function money(float|string|null $amount): string
    {
        return PlanPresenter::amount((float) $amount, $this->currency);
    }

    /** The customer's own page for this order (no sign-in needed: the link carries its key). */
    public function customerUrl(): string
    {
        return route('orders.show', ['order' => $this->number, 'key' => $this->access_token]);
    }

    /** "#1001" */
    public function label(): string
    {
        return '#'.$this->number;
    }

    /**
     * Waiting to be shipped or delivered by staff.
     *
     * @param  Builder<Order>  $query
     */
    public function scopeToFulfil(Builder $query): void
    {
        $query->where('status', self::PROCESSING);
    }
}
