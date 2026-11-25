<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Where the store ships: one or more countries, optionally only some of their cities, each
 * with its own shipping methods. The first active zone that covers an address applies.
 */
#[Fillable(['name', 'countries', 'cities', 'is_active', 'sort_order'])]
class ShippingZone extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['name'];

    protected function casts(): array
    {
        return ['countries' => 'array', 'cities' => 'array', 'is_active' => 'boolean'];
    }

    /** @return HasMany<ShippingMethod, $this> */
    public function methods(): HasMany
    {
        return $this->hasMany(ShippingMethod::class)->orderBy('sort_order')->orderBy('id');
    }

    /** Covers this country and city (cities compared without case or extra spaces). */
    public function covers(string $country, ?string $city): bool
    {
        if (! in_array(strtoupper($country), array_map('strtoupper', $this->countries ?? []), true)) {
            return false;
        }
        $cities = array_filter(array_map(fn ($c) => self::normalizeCity((string) $c), $this->cities ?? []));

        return $cities === [] || in_array(self::normalizeCity((string) $city), $cities, true);
    }

    public static function normalizeCity(string $city): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $city)));
    }
}
