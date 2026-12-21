<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\District;
use App\Services\Audit\AuditLogger;
use App\Support\OptimizedImage;
use App\Support\RealEstateCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cities and their districts: names in every language, order, whether they are offered, and for a
 * city its page (picture, description, place on the map). Every list, search, form and city page
 * reads them. A city or district used by a property cannot be deleted: switch it off instead.
 */
class CityController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        $cities = City::query()->withCount('districts')->orderBy('sort_order')->orderBy('id')->get();

        return view('admin.cities.index', ['cities' => $cities, 'usage' => $cities->mapWithKeys(fn (City $city) => [$city->id => $city->usage()])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('cities', 'code')]])['code'];
        $city = City::query()->create([...$this->validated($request), 'code' => $code]);
        $this->saved('cities.created', $city);

        return redirect()->route('admin.cities.edit', $city)->with('status', 'created');
    }

    public function edit(City $city): View
    {
        $districts = $city->districts()->get();

        return view('admin.cities.edit', [
            'city' => $city,
            'districts' => $districts,
            'usage' => $districts->mapWithKeys(fn (District $district) => [$district->id => $district->usage()]),
            'mapsKey' => config('services.google_maps.key'),
        ]);
    }

    public function update(Request $request, City $city): RedirectResponse
    {
        $data = $this->validated($request);
        $request->validate([
            ...City::localizedRules('description', required: false, max: 2000),
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:16,33'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:34,56'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ]);
        $data['description'] = array_filter((array) $request->input('description', []), 'filled') ?: null;
        $data['latitude'] = $request->filled('latitude') ? (float) $request->input('latitude') : null;
        $data['longitude'] = $request->filled('longitude') ? (float) $request->input('longitude') : null;
        if ($request->hasFile('image') || $request->boolean('remove_image')) {
            if ($city->image_path) {
                Storage::disk(City::DISK)->delete($city->image_path);
            }
            $data['image_path'] = $request->hasFile('image')
                ? Storage::disk(City::DISK)->putFileAs('cities', $request->file('image'), $city->code.'-'.Str::lower(Str::random(8)).'.'.strtolower($request->file('image')->extension() ?: 'jpg'))
                : null;
        }
        $city->update($data);
        $this->saved('cities.updated', $city);

        return redirect()->route('admin.cities.edit', $city)->with('status', 'saved');
    }

    public function destroy(City $city): RedirectResponse
    {
        if ($city->usage() > 0 || $city->districts->contains(fn (District $district) => $district->usage() > 0)) {
            return redirect()->route('admin.cities.index')->with('status', 'in-use');
        }
        if ($city->image_path) {
            Storage::disk(City::DISK)->delete($city->image_path);
        }
        $city->delete();
        $this->saved('cities.deleted', $city);

        return redirect()->route('admin.cities.index')->with('status', 'deleted');
    }

    public function storeDistrict(Request $request, City $city): RedirectResponse
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('districts', 'code')->where('city_id', $city->id)]])['code'];
        $city->districts()->create([...$this->validated($request), 'code' => $code]);
        $this->saved('cities.updated', $city);

        return redirect()->to(route('admin.cities.edit', $city).'#districts')->with('status', 'district-created');
    }

    public function updateDistrict(Request $request, District $district): RedirectResponse
    {
        $district->update($this->validated($request));
        $this->saved('cities.updated', $district->city);

        return redirect()->to(route('admin.cities.edit', $district->city).'#districts')->with('status', 'saved');
    }

    public function destroyDistrict(District $district): RedirectResponse
    {
        $city = $district->city;
        if ($district->usage() > 0) {
            return redirect()->to(route('admin.cities.edit', $city).'#districts')->with('status', 'in-use');
        }
        $district->delete();
        $this->saved('cities.updated', $city);

        return redirect()->to(route('admin.cities.edit', $city).'#districts')->with('status', 'deleted');
    }

    /** A city's picture, for its page. */
    public function image(City $city): Response
    {
        abort_unless($city->image_path && Storage::disk(City::DISK)->exists($city->image_path), 404);
        $width = in_array((int) request()->query('w'), [480, 800], true) ? (int) request()->query('w') : null;

        return app(OptimizedImage::class)->response(Storage::disk(City::DISK), $city->image_path, ['Cache-Control' => 'public, max-age=604800'], $width);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            ...City::localizedRules('name', max: 80),
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        return ['name' => array_filter($data['name'], 'filled'), 'sort_order' => (int) ($data['sort_order'] ?? 0), 'is_active' => $request->boolean('is_active')];
    }

    private function saved(string $action, City $city): void
    {
        RealEstateCatalog::forget();
        $this->audit->record($action, $city, ['code' => $city->code]);
    }
}
