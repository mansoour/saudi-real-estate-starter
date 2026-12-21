<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\PropertyRequest;
use App\Models\PropertyRequestImage;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\OptimizedImage;
use App\Support\RealEstateCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Visitors' requests for staff: viewings, interest in a property, properties wanted, properties
 * offered to list and valuations, by kind and status. Staff call or message the visitor, note
 * what was agreed, assign the request and close it; an owner's property is turned into a draft
 * property with its pictures.
 */
class PropertyRequestController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'kind' => ['nullable', Rule::in(config('real_estate.request_kinds'))],
            'status' => ['nullable', Rule::in([...config('real_estate.request_statuses'), 'open', 'all'])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $filters['status'] ?? 'open';
        $search = trim((string) ($filters['q'] ?? ''));

        $requests = PropertyRequest::query()->with(['property', 'assignee'])
            ->when($filters['kind'] ?? null, fn ($q, $kind) => $q->where('kind', $kind))
            ->when($status === 'open', fn ($q) => $q->open())
            ->when(! in_array($status, ['open', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $digits = preg_replace('/\D/', '', $search);
                $q->where(function ($w) use ($like, $search, $digits) {
                    $w->where('name', 'like', $like)->orWhere('email', 'like', $like);
                    if (strlen((string) $digits) >= 4) {
                        $w->orWhere('phone', 'like', '%'.ltrim((string) $digits, '0').'%');
                    }
                    if (preg_match('/^(?:R-?)?0*(\d+)$/i', $search, $match) === 1) {
                        $w->orWhere('id', (int) $match[1]);
                    }
                });
            })
            ->orderByRaw("case when status = 'new' then 0 else 1 end")->orderByDesc('id')
            ->paginate(30)->withQueryString();

        return view('admin.requests.index', [
            'requests' => $requests,
            'filters' => $filters,
            'status' => $status,
            // New requests by kind, for the tabs.
            'counts' => PropertyRequest::query()->where('status', 'new')->selectRaw('kind, count(*) as total')->groupBy('kind')
                ->pluck('total', 'kind')->map(fn ($n) => (int) $n)->all(),
        ]);
    }

    public function show(PropertyRequest $request): View
    {
        return view('admin.requests.show', [
            'item' => $request->load(['property', 'listedProperty', 'user', 'assignee', 'images']),
            'staff' => User::query()->permission('requests.manage')->orderBy('name')->get(['id', 'name'])
                ->merge(User::role('owner')->orderBy('name')->get(['id', 'name']))->unique('id')->values(),
        ]);
    }

    public function update(Request $httpRequest, PropertyRequest $request): RedirectResponse
    {
        $data = $httpRequest->validate([
            'status' => ['required', Rule::in(config('real_estate.request_statuses'))],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'staff_note' => ['nullable', 'string', 'max:5000'],
            // Only for a request that costs something: staff record a payment taken by hand, or waive it.
            'payment_status' => [Rule::excludeIf($request->payment_status === null), 'nullable', Rule::in(['pending', 'paid', 'waived'])],
        ]);
        $closed = in_array($data['status'], ['completed', 'cancelled'], true);
        $request->fill([
            ...$data,
            'handled_at' => $closed ? ($request->handled_at ?? now()) : null,
        ])->save();
        $this->audit->record('requests.updated', $request, ['reference' => $request->reference(), 'status' => $request->status]);

        return redirect()->route('admin.requests.show', $request)->with('status', 'saved');
    }

    public function destroy(PropertyRequest $request): RedirectResponse
    {
        foreach ($request->images as $image) {
            Storage::disk(Property::DISK)->delete($image->path);
        }
        $this->audit->record('requests.deleted', $request, ['reference' => $request->reference(), 'kind' => $request->kind]);
        $request->delete();

        return redirect()->route('admin.requests.index')->with('status', 'deleted');
    }

    /**
     * An owner's property becomes a draft property, with what they told us and their pictures,
     * for staff to complete and publish in Admin > Properties.
     */
    public function convert(Request $httpRequest, PropertyRequest $request): RedirectResponse
    {
        abort_unless($httpRequest->user()->can('properties.manage'), 403);
        abort_unless($request->kind === 'listing' && $request->listed_property_id === null, 404);

        $property = DB::transaction(function () use ($httpRequest, $request) {
            $d = fn (string $key) => $request->detail($key);
            $purpose = in_array($d('purpose'), config('real_estate.purposes'), true) ? $d('purpose') : 'sale';
            $catalog = app(RealEstateCatalog::class);
            $type = in_array($d('type'), $catalog->allTypeCodes(), true) ? $d('type') : ($catalog->typeCodes()[0] ?? 'apartment');
            $city = in_array($d('city'), $catalog->allCityCodes(), true) ? $d('city') : ($catalog->cityCodes()[0] ?? 'riyadh');
            $district = in_array($d('district'), $catalog->allDistrictCodes($city), true) ? $d('district') : null;
            $rooms = $catalog->typeHasRooms($type);

            $title = [];
            foreach (['en', 'ar'] as $locale) {
                $place = collect([$district ? $this->inLocale($locale, fn () => $catalog->districtName($city, $district)) : null, $this->inLocale($locale, fn () => $catalog->cityName($city))])
                    ->filter()->implode(__('properties.location_separator', [], $locale));
                $title[$locale] = __('requests.admin.convert_title', ['type' => $this->inLocale($locale, fn () => $catalog->typeName($type)), 'place' => $place], $locale);
            }

            $property = Property::query()->create([
                'slug' => 'new-'.Str::lower(Str::random(12)),
                'purpose' => $purpose,
                'type' => $type,
                'status' => 'draft',
                'title' => $title,
                'description' => $request->message ? [$request->locale ?: 'ar' => $request->message] : null,
                'address' => $d('address') ? [$request->locale ?: 'ar' => (string) $d('address')] : null,
                'city' => $city,
                'district' => $district,
                'latitude' => $d('latitude'),
                'longitude' => $d('longitude'),
                'price' => (int) ($d('price') ?? 0),
                'rent_period' => $purpose === 'rent' ? 'yearly' : null,
                'area' => $d('area'),
                'bedrooms' => $rooms ? $d('bedrooms') : null,
                'bathrooms' => $d('bathrooms'),
                'age_years' => $d('age_years'),
                'ad_license' => $d('ad_license'),
                'created_by' => $httpRequest->user()->id,
            ]);
            $property->refreshSlug();

            foreach ($request->images as $position => $image) {
                $path = 'properties/'.$property->id.'/'.basename($image->path);
                Storage::disk(Property::DISK)->copy($image->path, $path);
                $property->images()->create(['path' => $path, 'sort_order' => $position + 1]);
            }

            $request->forceFill(['listed_property_id' => $property->id, 'status' => 'completed', 'handled_at' => $request->handled_at ?? now()])->save();

            return $property;
        });

        $this->audit->record('properties.created', $property, ['reference' => $property->reference(), 'request' => $request->reference()]);

        return redirect()->route('admin.properties.edit', $property)->with('status', 'created');
    }

    /** Runs $read with the site in $locale, for names kept in every language. */
    private function inLocale(string $locale, \Closure $read): string
    {
        $current = app()->getLocale();
        app()->setLocale($locale);
        try {
            return (string) $read();
        } finally {
            app()->setLocale($current);
        }
    }

    /** A picture an owner sent (staff only). */
    public function image(Request $httpRequest, PropertyRequestImage $image): Response
    {
        abort_unless(Storage::disk(Property::DISK)->exists($image->path), 404);
        $width = in_array((int) $httpRequest->query('w'), [480, 800], true) ? (int) $httpRequest->query('w') : null;

        return app(OptimizedImage::class)->response(Storage::disk(Property::DISK), $image->path, ['Cache-Control' => 'private, max-age=3600'], $width);
    }
}
