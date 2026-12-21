<?php

namespace App\Models;

use App\Billing\Money;
use App\Settings\SettingsService;
use App\Support\HasLocalizedFields;
use App\Support\RealEstateCatalog;
use Database\Factories\PropertyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A property for sale or rent, published by staff. Its lists (type, city, district, amenities,
 * ...) are codes from config/real_estate.php, named in lang/{locale}/properties.php. Only
 * available and reserved properties are listed; sold and rented ones keep their page with a
 * badge; drafts and archived ones are for staff only.
 */
#[Fillable([
    'slug', 'purpose', 'type', 'status', 'title', 'description', 'city', 'district', 'address', 'latitude', 'longitude',
    'price', 'rent_period', 'negotiable', 'area', 'bedrooms', 'bathrooms', 'living_rooms', 'floor', 'age_years',
    'street_width', 'facing', 'furnishing', 'amenities', 'ad_license', 'is_featured', 'created_by', 'published_at',
    'utilities', 'usage', 'condition', 'streets_count', 'fal_licence', 'ad_license_expires_on',
])]
class Property extends Model
{
    /** @use HasFactory<PropertyFactory> */
    use HasFactory, HasLocalizedFields;

    public const LOCALIZED = ['title', 'description', 'address'];

    /** Where pictures are kept (the same private media disk as the shop's). */
    public const DISK = 'media';

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'area' => 'decimal:2',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'negotiable' => 'boolean',
            'is_featured' => 'boolean',
            'amenities' => 'array',
            'utilities' => 'array',
            'published_at' => 'datetime',
            'ad_license_expires_on' => 'date',
        ];
    }

    /** @return HasMany<PropertyImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(PropertyImage::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * In the public lists: available or reserved, and published.
     *
     * @param  Builder<Property>  $query
     */
    public function scopeListed(Builder $query): void
    {
        $query->whereIn('status', config('real_estate.listed_statuses'))->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /** Whether visitors may open its page (sold and rented ones too, with a badge). */
    public function isPublic(): bool
    {
        return in_array($this->status, config('real_estate.public_statuses'), true)
            && $this->published_at !== null && $this->published_at->lte(now());
    }

    public function isListed(): bool
    {
        return $this->isPublic() && in_array($this->status, config('real_estate.listed_statuses'), true);
    }

    public function forRent(): bool
    {
        return $this->purpose === 'rent';
    }

    /** Types without rooms (land, warehouse, farm): no bedrooms or floor. */
    public function hasRooms(): bool
    {
        return app(RealEstateCatalog::class)->typeHasRooms($this->type);
    }

    /** A number people can quote on the phone: P-00042. */
    public function reference(): string
    {
        return 'P-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function url(): string
    {
        return route('properties.show', $this->slug);
    }

    /** "SAR 1,250,000", or "SAR 60,000 / year" for a rent. */
    public function priceLabel(): string
    {
        $amount = Money::amount((float) $this->price, (string) config('saas.currency', 'SAR'));

        return $this->forRent() && $this->rent_period
            ? __('properties.price_per', ['price' => $amount, 'period' => __('properties.rent_periods_short.'.$this->rent_period)])
            : $amount;
    }

    /** The broker's FAL licence on this listing: its own, else the office's (Admin > Settings > Contact). */
    public function falLicence(): ?string
    {
        return $this->fal_licence ?: app(SettingsService::class)->get('contact.fal_licence');
    }

    /**
     * Listed properties whose advertising licence has ended or ends within the warning days.
     *
     * @param  Builder<Property>  $query
     */
    public function scopeLicenceNeedsAttention(Builder $query): void
    {
        $query->whereIn('status', config('real_estate.listed_statuses'))->whereNotNull('ad_license_expires_on')
            ->whereDate('ad_license_expires_on', '<=', now(config('saas.business_timezone'))->addDays((int) config('real_estate.ad_license_warning_days'))->toDateString());
    }

    /** Where its advertising licence stands: null (no end date), expired, expiring (within the warning days) or valid. */
    public function adLicenseState(): ?string
    {
        if (! $this->ad_license_expires_on) {
            return null;
        }
        $today = now(config('saas.business_timezone'))->startOfDay();

        return match (true) {
            $this->ad_license_expires_on->lt($today) => 'expired',
            $this->ad_license_expires_on->lte($today->copy()->addDays((int) config('real_estate.ad_license_warning_days'))) => 'expiring',
            default => 'valid',
        };
    }

    /** "Al Malqa, Riyadh", in the current language. */
    public function locationLabel(): string
    {
        return collect([
            $this->district ? app(RealEstateCatalog::class)->districtName($this->city, $this->district) : null,
            app(RealEstateCatalog::class)->cityName($this->city),
        ])->filter()->implode(__('properties.location_separator'));
    }

    public function hasLocation(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    /** The pin on Google Maps, without any key: for a link that opens the map app. */
    public function mapLink(): ?string
    {
        return $this->hasLocation() ? 'https://www.google.com/maps/search/?api=1&query='.((float) $this->latitude).','.((float) $this->longitude) : null;
    }

    /** Gives the property a readable, unique address (/properties/villa-in-al-malqa-42). */
    public function refreshSlug(): void
    {
        $base = Str::slug((string) ($this->title['en'] ?? '')) ?: Str::slug($this->type.' '.$this->city);
        $this->slug = Str::limit($base, 150, '').'-'.$this->id;
        $this->saveQuietly();
    }
}
