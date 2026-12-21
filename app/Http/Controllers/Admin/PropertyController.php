<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\PropertyImage;
use App\Services\Audit\AuditLogger;
use App\Services\Properties\PropertySearch;
use App\Support\RealEstateCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Properties for staff: the list (search, status, purpose, type, city) and each property's
 * details in every language, its price, rooms, amenities and location, and its pictures. A
 * property is published by choosing "Available"; it leaves the lists when sold, rented or
 * archived.
 */
class PropertyController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(PropertySearch::adminRules());
        $search = trim((string) ($filters['q'] ?? ''));

        $properties = Property::query()->with('images')
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['purpose'] ?? null, fn ($q, $purpose) => $q->where('purpose', $purpose))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['city'] ?? null, fn ($q, $city) => $q->where('city', $city))
            ->when(($filters['licence'] ?? null) === 'attention', fn ($q) => $q->licenceNeedsAttention()->orderBy('ad_license_expires_on'))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(function ($w) use ($like, $search) {
                    $w->where('title', 'like', $like)->orWhere('ad_license', 'like', $like);
                    if (preg_match('/^(?:P-?)?0*(\d+)$/i', $search, $match) === 1) {
                        $w->orWhere('id', (int) $match[1]);
                    }
                });
            })
            ->orderByDesc('id')->paginate(30)->withQueryString();

        return view('admin.properties.index', [
            'properties' => $properties,
            'filters' => $filters,
            'licenceAttention' => Property::query()->licenceNeedsAttention()->count(),
            'counts' => Property::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n)->all(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.properties.form', ['property' => new Property([
            'purpose' => $request->query('purpose') === 'rent' ? 'rent' : 'sale',
            'type' => 'apartment',
            'status' => 'draft',
            'city' => 'riyadh',
            'rent_period' => $request->query('purpose') === 'rent' ? 'yearly' : null,
        ])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $property = new Property(['created_by' => $request->user()->id, 'slug' => 'new-'.Str::lower(Str::random(12))]);
        $this->save($request, $property);
        $property->refreshSlug();
        $this->audit->record('properties.created', $property, ['reference' => $property->reference()]);

        return redirect()->route('admin.properties.edit', $property)->with('status', 'created');
    }

    public function edit(Property $property): View
    {
        return view('admin.properties.form', ['property' => $property->load('images')]);
    }

    public function update(Request $request, Property $property): RedirectResponse
    {
        $titleBefore = $property->title['en'] ?? null;
        $this->save($request, $property);
        if (($property->title['en'] ?? null) !== $titleBefore) {
            $property->refreshSlug();
        }
        $this->audit->record('properties.updated', $property, ['reference' => $property->reference(), 'status' => $property->status]);

        return redirect()->route('admin.properties.edit', $property)->with('status', 'saved');
    }

    public function destroy(Property $property): RedirectResponse
    {
        foreach ($property->images as $image) {
            Storage::disk(Property::DISK)->delete($image->path);
        }
        $this->audit->record('properties.deleted', $property, ['reference' => $property->reference()]);
        $property->delete();

        return redirect()->route('admin.properties.index')->with('status', 'deleted');
    }

    public function uploadImages(Request $request, Property $property): RedirectResponse
    {
        $request->validate(['images' => ['required', 'array', 'max:20'], 'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192']]);
        $next = (int) $property->images()->max('sort_order');
        foreach ($request->file('images') as $file) {
            $path = Storage::disk(Property::DISK)->putFileAs('properties/'.$property->id, $file, Str::lower(Str::random(24)).'.'.strtolower($file->extension() ?: 'jpg'));
            $property->images()->create(['path' => $path, 'sort_order' => ++$next]);
        }

        return redirect()->to(route('admin.properties.edit', $property).'#images')->with('status', 'images-added');
    }

    /** New order of the pictures (the first is the cover). */
    public function sortImages(Request $request, Property $property): RedirectResponse
    {
        $ids = $request->validate(['order' => ['required', 'array'], 'order.*' => ['integer']])['order'];
        foreach (array_values($ids) as $position => $id) {
            $property->images()->whereKey($id)->update(['sort_order' => $position + 1]);
        }

        return redirect()->to(route('admin.properties.edit', $property).'#images')->with('status', 'saved');
    }

    public function deleteImage(Property $property, PropertyImage $image): RedirectResponse
    {
        abort_unless($image->property_id === $property->id, 404);
        Storage::disk(Property::DISK)->delete($image->path);
        $image->delete();

        return redirect()->to(route('admin.properties.edit', $property).'#images')->with('status', 'image-removed');
    }

    private function save(Request $request, Property $property): void
    {
        $city = (string) $request->input('city');
        $catalog = app(RealEstateCatalog::class);
        $districts = $catalog->allDistrictCodes($city);
        $data = $request->validate([
            'purpose' => ['required', Rule::in(config('real_estate.purposes'))],
            'type' => ['required', Rule::in($catalog->allTypeCodes())],
            'status' => ['required', Rule::in(config('real_estate.statuses'))],
            // A title in at least one language (checked below): staff may write in one language only.
            ...Property::localizedRules('title', required: false, max: 200),
            ...Property::localizedRules('description', required: false, max: 10000),
            ...Property::localizedRules('address', required: false, max: 255),
            'city' => ['required', Rule::in($catalog->allCityCodes())],
            'district' => ['nullable', Rule::in($districts)],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:16,33'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:34,56'],
            'price' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'rent_period' => ['nullable', Rule::requiredIf($request->input('purpose') === 'rent'), Rule::in(config('real_estate.rent_periods'))],
            'negotiable' => ['boolean'],
            'area' => ['nullable', 'numeric', 'min:1', 'max:9999999'],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:50'],
            'bathrooms' => ['nullable', 'integer', 'min:0', 'max:50'],
            'living_rooms' => ['nullable', 'integer', 'min:0', 'max:50'],
            'floor' => ['nullable', 'integer', 'min:-5', 'max:200'],
            'age_years' => ['nullable', 'integer', 'min:0', 'max:200'],
            'street_width' => ['nullable', 'integer', 'min:1', 'max:200'],
            'facing' => ['nullable', Rule::in(config('real_estate.facings'))],
            'furnishing' => ['nullable', Rule::in(config('real_estate.furnishing'))],
            'amenities' => ['nullable', 'array'],
            'amenities.*' => [Rule::in(config('real_estate.amenities'))],
            'ad_license' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9-]+$/'],
            'ad_license_expires_on' => ['nullable', 'date'],
            'fal_licence' => ['nullable', 'string', 'regex:/^[0-9]{6,15}$/'],
            'usage' => ['nullable', Rule::in(config('real_estate.usages'))],
            'condition' => ['nullable', Rule::in(config('real_estate.conditions'))],
            'streets_count' => ['nullable', 'integer', 'min:1', 'max:4'],
            'utilities' => ['nullable', 'array'],
            'utilities.*' => [Rule::in(config('real_estate.utilities'))],
            'is_featured' => ['boolean'],
            'published_at' => ['nullable', 'date'],
        ]);

        if (array_filter((array) ($data['title'] ?? []), 'filled') === []) {
            throw ValidationException::withMessages(['title' => __('properties.admin.title_required')]);
        }

        $listed = in_array($data['status'], config('real_estate.public_statuses'), true);
        $rooms = $catalog->typeHasRooms($data['type']);
        $property->fill([
            ...$data,
            'rent_period' => $data['purpose'] === 'rent' ? $data['rent_period'] : null,
            'negotiable' => $request->boolean('negotiable'),
            'is_featured' => $request->boolean('is_featured'),
            'amenities' => array_values(array_unique($data['amenities'] ?? [])) ?: null,
            'utilities' => array_values(array_unique($data['utilities'] ?? [])) ?: null,
            'title' => array_filter((array) $data['title'], 'filled'),
            'description' => array_filter((array) ($data['description'] ?? []), 'filled') ?: null,
            'address' => array_filter((array) ($data['address'] ?? []), 'filled') ?: null,
            'bedrooms' => $rooms ? ($data['bedrooms'] ?? null) : null,
            'living_rooms' => $rooms ? ($data['living_rooms'] ?? null) : null,
            'floor' => $rooms ? ($data['floor'] ?? null) : null,
            // Published when first made public (or at the time staff chose).
            'published_at' => filled($data['published_at'] ?? null)
                ? Carbon::parse($data['published_at'], config('saas.business_timezone'))->utc()
                : ($property->published_at ?? ($listed ? now() : null)),
        ])->save();
    }
}
