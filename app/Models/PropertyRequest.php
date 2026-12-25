<?php

namespace App\Models;

use App\Billing\Money;
use App\Services\Properties\PropertyRequests;
use App\Support\RealEstateCatalog;
use Database\Factories\PropertyRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\URL;

/**
 * A request from a visitor, followed up by staff (Admin > Requests): a viewing of or interest in
 * a property, a property they want found ("wanted"), a property they offer to list ("listing",
 * with pictures), or a valuation. What it is about is in `details`, by kind.
 */
#[Fillable([
    'kind', 'status', 'payment_status', 'payment_mode', 'payment_amount', 'payment_total', 'paid_amount', 'payment_reference', 'payment_account_id', 'receipt_path', 'receipt_type', 'receipt_uploaded_at', 'receipt_note', 'paid_at', 'invoice_number', 'invoiced_at', 'refunded_amount', 'refunded_at', 'property_id', 'user_id', 'name', 'phone', 'email', 'preferred_date', 'preferred_time',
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
            'paid_amount' => 'decimal:2', 'paid_at' => 'datetime', 'invoiced_at' => 'datetime', 'refunded_amount' => 'decimal:2', 'refunded_at' => 'datetime',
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

    /** The Tabby or Tamara payment that settled it, when it was paid that way. @return HasOne<InstalmentPayment, $this> */
    public function paidInstalment(): HasOne
    {
        return $this->hasOne(InstalmentPayment::class)->where('status', InstalmentPayment::PAID);
    }

    /** What it was paid with or into, in words: Tabby, Tamara, or the bank or wallet account. */
    public function paidInto(): ?string
    {
        return $this->paidInstalment?->providerName() ?? $this->paymentAccount?->name();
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

    /**
     * What the request is about, in words, in the current language: each detail given (location
     * pins aside) as [label, value, written left to right].
     *
     * @return list<array{0: string, 1: string, 2: bool}>
     */
    public function describedDetails(): array
    {
        $catalog = app(RealEstateCatalog::class);
        $currency = (string) config('saas.currency', 'SAR');
        $city = $this->detail('city');
        $details = [];
        foreach (PropertyRequests::DETAILS[$this->kind] ?? [] as $key) {
            $value = $this->detail($key);
            if ($value === null || $value === '' || $value === false || $value === [] || in_array($key, ['latitude', 'longitude'], true)) {
                continue;
            }
            $details[] = match ($key) {
                'purpose' => [__('requests.fields.purpose_'.$this->kind), __('requests.purposes_'.$this->kind.'.'.$value), false],
                'type' => [__('requests.fields.type'), $catalog->typeName($value), false],
                'city' => [__('requests.fields.city'), $catalog->cityName($value), false],
                'district' => [__('requests.fields.district'), $catalog->districtName($city, $value), false],
                'reason' => [__('requests.fields.reason'), __('requests.reasons.'.$value), false],
                'budget_min', 'budget_max', 'price' => [__('requests.fields.'.$key), Money::amount((float) $value, $currency), false],
                'area', 'area_min' => [__('requests.fields.'.$key), __('properties.area_value', ['area' => number_format((float) $value)]), false],
                'bedrooms' => [__($this->kind === 'wanted' ? 'requests.fields.bedrooms_min' : 'requests.fields.bedrooms'), (string) $value, false],
                'ad_license' => [__('requests.fields.ad_license'), (string) $value, true],
                'title' => [__('requests.fields.listing_title'), (string) $value, false],
                'rent_period' => [__('properties.admin.fields.rent_period'), __('properties.rent_periods.'.$value), false],
                'negotiable' => [__('properties.admin.fields.negotiable'), __('requests.admin.yes'), false],
                'living_rooms', 'floor', 'street_width', 'streets_count' => [__('properties.admin.fields.'.$key), (string) $value, false],
                'facing' => [__('properties.admin.fields.facing'), __('properties.facings.'.$value), false],
                'furnishing' => [__('properties.admin.fields.furnishing'), __('properties.furnishing.'.$value), false],
                'usage' => [__('properties.admin.fields.usage'), __('properties.usages.'.$value), false],
                'condition' => [__('properties.admin.fields.condition'), __('properties.conditions.'.$value), false],
                'amenities', 'utilities' => [__('requests.listing.'.$key), collect((array) $value)->map(fn ($code) => __('properties.'.$key.'.'.$code))->implode(__('requests.admin.list_separator')), false],
                'ad_license_expires_on' => [__('properties.admin.fields.ad_license_expires_on'), (string) $value, true],
                'fal_licence' => [__('properties.admin.fields.fal_licence'), (string) $value, true],
                default => [__('requests.fields.'.$key), is_array($value) ? implode(', ', $value) : (string) $value, false],
            };
        }

        return $details;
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

    /** The invoice of a confirmed payment, as a PDF anyone with the link can open (?download=1 saves it). */
    public function invoiceUrl(bool $download = false, ?string $locale = null): ?string
    {
        if (! $this->invoice_number) {
            return null;
        }

        return URL::signedRoute('invoices.show', array_filter(['request' => $this, 'in' => $locale, 'download' => $download ? 1 : null]));
    }

    /** Where the payment page sends the transfer receipt. */
    public function receiptUrl(): string
    {
        return URL::signedRoute('requests.payment.receipt', $this);
    }

    /** Where the payment page starts a Tabby or Tamara payment. */
    public function instalmentsUrl(): string
    {
        return URL::signedRoute('requests.instalments.start', $this);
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
