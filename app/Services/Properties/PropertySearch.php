<?php

namespace App\Services\Properties;

use App\Models\Property;
use App\Support\RealEstateCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The property lists' filters: purpose, type, city and district, price and area ranges,
 * bedrooms, furnishing and a search word (title, description or reference), with the sort
 * orders. Unknown values are dropped rather than refused, so a stale link still opens.
 */
class PropertySearch
{
    public const SORTS = ['newest', 'price_asc', 'price_desc', 'area_desc'];

    /**
     * The filters from the address, cleaned.
     *
     * @return array<string, mixed>
     */
    public function filters(Request $request, ?string $purpose = null): array
    {
        $catalog = app(RealEstateCatalog::class);
        $cities = $catalog->allCityCodes();
        $city = in_array($request->query('city'), $cities, true) ? (string) $request->query('city') : null;
        $districts = $city ? $catalog->allDistrictCodes($city) : [];
        $number = fn (string $key, int $max) => is_numeric($request->query($key)) && (float) $request->query($key) >= 0 ? min((float) $request->query($key), $max) : null;

        return array_filter([
            'purpose' => $purpose ?? (in_array($request->query('purpose'), config('real_estate.purposes'), true) ? (string) $request->query('purpose') : null),
            'type' => in_array($request->query('type'), $catalog->allTypeCodes(), true) ? (string) $request->query('type') : null,
            'city' => $city,
            'district' => in_array($request->query('district'), $districts, true) ? (string) $request->query('district') : null,
            'min_price' => $number('min_price', 999999999),
            'max_price' => $number('max_price', 999999999),
            'min_area' => $number('min_area', 9999999),
            'max_area' => $number('max_area', 9999999),
            'bedrooms' => in_array((string) $request->query('bedrooms'), ['1', '2', '3', '4', '5'], true) ? (int) $request->query('bedrooms') : null,
            'furnishing' => in_array($request->query('furnishing'), config('real_estate.furnishing'), true) ? (string) $request->query('furnishing') : null,
            'q' => mb_substr(trim((string) $request->query('q')), 0, 100) ?: null,
            'sort' => in_array($request->query('sort'), self::SORTS, true) && $request->query('sort') !== 'newest' ? (string) $request->query('sort') : null,
        ], fn ($value) => $value !== null);
    }

    /**
     * @param  Builder<Property>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Property>
     */
    public function apply(Builder $query, array $filters): Builder
    {
        $search = $filters['q'] ?? null;

        $query
            ->when($filters['purpose'] ?? null, fn (Builder $q, $purpose) => $q->where('purpose', $purpose))
            ->when($filters['type'] ?? null, fn (Builder $q, $type) => $q->where('type', $type))
            ->when($filters['city'] ?? null, fn (Builder $q, $city) => $q->where('city', $city))
            ->when($filters['district'] ?? null, fn (Builder $q, $district) => $q->where('district', $district))
            ->when(isset($filters['min_price']), fn (Builder $q) => $q->where('price', '>=', $filters['min_price']))
            ->when(isset($filters['max_price']), fn (Builder $q) => $q->where('price', '<=', $filters['max_price']))
            ->when(isset($filters['min_area']), fn (Builder $q) => $q->where('area', '>=', $filters['min_area']))
            ->when(isset($filters['max_area']), fn (Builder $q) => $q->where('area', '<=', $filters['max_area']))
            ->when($filters['bedrooms'] ?? null, fn (Builder $q, $bedrooms) => $q->where('bedrooms', '>=', $bedrooms))
            ->when($filters['furnishing'] ?? null, fn (Builder $q, $furnishing) => $q->where('furnishing', $furnishing))
            ->when($search !== null, function (Builder $q) use ($search) {
                $like = '%'.addcslashes((string) $search, '%_\\').'%';
                $q->where(function (Builder $w) use ($like, $search) {
                    $w->where('title', 'like', $like)->orWhere('description', 'like', $like);
                    // A reference such as P-00042 (or just 42).
                    if (preg_match('/^(?:P-?)?0*(\d+)$/i', (string) $search, $match) === 1) {
                        $w->orWhere('id', (int) $match[1]);
                    }
                });
            });

        return match ($filters['sort'] ?? 'newest') {
            'price_asc' => $query->orderBy('price')->orderByDesc('id'),
            'price_desc' => $query->orderByDesc('price')->orderByDesc('id'),
            'area_desc' => $query->orderByRaw('area is null')->orderByDesc('area')->orderByDesc('id'),
            default => $query->orderByDesc('is_featured')->orderByDesc('published_at')->orderByDesc('id'),
        };
    }

    /**
     * Validation rules for a filter form posted by staff (the admin list), all optional.
     *
     * @return array<string, mixed>
     */
    public static function adminRules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(config('real_estate.statuses'))],
            'purpose' => ['nullable', Rule::in(config('real_estate.purposes'))],
            'type' => ['nullable', Rule::in(app(RealEstateCatalog::class)->allTypeCodes())],
            'city' => ['nullable', Rule::in(app(RealEstateCatalog::class)->allCityCodes())],
            // Listed properties whose advertising licence has ended or ends soon.
            'licence' => ['nullable', Rule::in(['attention'])],
        ];
    }

    /**
     * Pins for the map: each property with a location, its price and where its page is.
     *
     * @param  iterable<Property>  $properties
     * @return list<array{id: int, lat: float, lng: float, title: string, price: string, location: string, url: string, image: string|null}>
     */
    public function pins(iterable $properties): array
    {
        $pins = [];
        foreach ($properties as $property) {
            if (! $property->hasLocation()) {
                continue;
            }
            $pins[] = [
                'id' => $property->id,
                'lat' => (float) $property->latitude,
                'lng' => (float) $property->longitude,
                'title' => (string) $property->localized('title'),
                'price' => $property->priceLabel(),
                'location' => $property->locationLabel(),
                'url' => $property->url(),
                'image' => $property->images->first()?->url(480),
            ];
        }

        return $pins;
    }
}
