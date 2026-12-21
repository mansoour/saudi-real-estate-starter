<?php

namespace App\Support;

use App\Models\City;
use App\Models\District;
use App\Models\PropertyType;
use Illuminate\Support\Facades\Cache;

/**
 * Property types, cities and districts as staff manage them (Admin > Properties), for every page
 * that lists or checks them: the search, the forms, the footer, the city pages. Kept as plain
 * arrays (every language's name) until staff change them.
 *
 * Switched-off entries are left out of lists and choices; their names still show on the
 * properties that use them.
 */
final class RealEstateCatalog
{
    private const CACHE_KEY = 'real_estate.catalog.v1';

    /** @var array{types: array<string, array{name: array<string, string>, has_rooms: bool, active: bool}>, cities: array<string, array{name: array<string, string>, active: bool, image: ?string, lat: ?float, lng: ?float, districts: array<string, array{name: array<string, string>, active: bool}>}>}|null */
    private ?array $data = null;

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        app(self::class)->data = null;
    }

    /** @return array{types: array<string, mixed>, cities: array<string, mixed>} */
    private function data(): array
    {
        return $this->data ??= Cache::rememberForever(self::CACHE_KEY, function (): array {
            $types = [];
            foreach (PropertyType::query()->orderBy('sort_order')->orderBy('id')->get() as $type) {
                $types[$type->code] = ['name' => (array) $type->name, 'has_rooms' => $type->has_rooms, 'active' => $type->is_active];
            }
            $districts = District::query()->orderBy('sort_order')->orderBy('id')->get()->groupBy('city_id');
            $cities = [];
            foreach (City::query()->orderBy('sort_order')->orderBy('id')->get() as $city) {
                $cities[$city->code] = [
                    'name' => (array) $city->name, 'active' => $city->is_active, 'image' => $city->image_path,
                    'lat' => $city->latitude, 'lng' => $city->longitude,
                    'districts' => collect($districts->get($city->id, []))->mapWithKeys(fn (District $d) => [$d->code => ['name' => (array) $d->name, 'active' => $d->is_active]])->all(),
                ];
            }

            return ['types' => $types, 'cities' => $cities];
        });
    }

    /** @param array<string, string> $names */
    private function pick(array $names, string $fallback): string
    {
        $names = array_filter($names, fn ($v) => is_string($v) && trim($v) !== '');

        return $names[app()->getLocale()] ?? $names[config('app.fallback_locale', 'en')] ?? (reset($names) ?: $fallback);
    }

    /** @return list<string> Every type's code (switched-off ones too, for checking stored values). */
    public function allTypeCodes(): array
    {
        return array_keys($this->data()['types']);
    }

    /** @return list<string> Types offered in lists and forms. */
    public function typeCodes(): array
    {
        return array_keys(array_filter($this->data()['types'], fn (array $type) => $type['active']));
    }

    /** @return array<string, string> code => name, offered types. */
    public function types(): array
    {
        return array_map(fn (array $type) => $this->pick($type['name'], ''), array_intersect_key($this->data()['types'], array_flip($this->typeCodes())));
    }

    public function typeName(?string $code): string
    {
        return $code === null ? '' : $this->pick($this->data()['types'][$code]['name'] ?? [], $code);
    }

    public function typeHasRooms(?string $code): bool
    {
        return (bool) ($this->data()['types'][$code]['has_rooms'] ?? true);
    }

    /** @return list<string> */
    public function typesWithoutRooms(): array
    {
        return array_keys(array_filter($this->data()['types'], fn (array $type) => ! $type['has_rooms']));
    }

    /** @return list<string> */
    public function allCityCodes(): array
    {
        return array_keys($this->data()['cities']);
    }

    /** @return list<string> Cities offered in lists and forms. */
    public function cityCodes(): array
    {
        return array_keys(array_filter($this->data()['cities'], fn (array $city) => $city['active']));
    }

    /** @return array<string, string> code => name, offered cities. */
    public function cities(): array
    {
        return array_map(fn (string $code) => $this->cityName($code), array_combine($this->cityCodes(), $this->cityCodes()) ?: []);
    }

    public function cityName(?string $code): string
    {
        return $code === null ? '' : $this->pick($this->data()['cities'][$code]['name'] ?? [], $code);
    }

    /** @return array{image: ?string, lat: ?float, lng: ?float}|null */
    public function city(string $code): ?array
    {
        $city = $this->data()['cities'][$code] ?? null;

        return $city ? ['image' => $city['image'], 'lat' => $city['lat'], 'lng' => $city['lng'], 'active' => $city['active']] : null;
    }

    /** @return list<string> Every district code of a city (switched-off ones too). */
    public function allDistrictCodes(?string $city): array
    {
        return array_keys($this->data()['cities'][$city]['districts'] ?? []);
    }

    /** @return array<string, string> code => name, a city's offered districts. */
    public function districts(?string $city): array
    {
        $districts = array_filter($this->data()['cities'][$city]['districts'] ?? [], fn (array $d) => $d['active']);

        return array_map(fn (array $d) => $this->pick($d['name'], ''), $districts);
    }

    public function districtName(?string $city, ?string $code): string
    {
        return $code === null ? '' : $this->pick($this->data()['cities'][$city]['districts'][$code]['name'] ?? [], $code);
    }

    /**
     * Offered districts by offered city, for the city-then-district pickers.
     *
     * @return array<string, list<array{code: string, name: string}>>
     */
    public function districtsByCity(): array
    {
        $out = [];
        foreach ($this->cityCodes() as $city) {
            $out[$city] = collect($this->districts($city))->map(fn (string $name, string $code) => ['code' => $code, 'name' => $name])->values()->all();
        }

        return $out;
    }
}
