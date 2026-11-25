<?php

namespace App\Store\Shipping;

use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use Illuminate\Support\Collection;

/**
 * The shipping methods offered for an address: those of the first active zone that covers
 * its country and city (zones are tried in their order), each with its price for the
 * parcel's weight and the order's subtotal.
 */
class ShippingRates
{
    public function zoneFor(string $country, ?string $city): ?ShippingZone
    {
        return ShippingZone::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->first(fn (ShippingZone $zone) => $zone->covers($country, $city));
    }

    /**
     * @return Collection<int, array{method: ShippingMethod, cost: float}>
     */
    public function methodsFor(string $country, ?string $city, int $grams, float $subtotal): Collection
    {
        $zone = $this->zoneFor($country, $city);
        if ($zone === null) {
            return collect();
        }

        return $zone->methods()->with('carrier')->where('is_active', true)->get()
            ->map(fn (ShippingMethod $method) => ['method' => $method, 'cost' => $method->cost($grams, $subtotal)])
            ->values();
    }

    /**
     * The countries the store ships to, from its active zones.
     *
     * @return list<string>
     */
    public function countries(): array
    {
        return ShippingZone::query()->where('is_active', true)->get()->flatMap(fn (ShippingZone $zone) => array_map('strtoupper', $zone->countries ?? []))->unique()->values()->all();
    }
}
