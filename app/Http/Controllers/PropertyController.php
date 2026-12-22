<?php

namespace App\Http\Controllers;

use App\Models\Property;
use App\Models\PropertyImage;
use App\Services\Properties\PropertySearch;
use App\Support\OptimizedImage;
use App\Support\Tracking;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public property pages: the list (all, for sale or for rent) as cards or on a map, with
 * filters, and each property's page. Pictures are served from the private media disk.
 */
class PropertyController extends Controller
{
    public function __construct(private readonly PropertySearch $search) {}

    public function index(Request $request): View
    {
        return $this->list($request, null);
    }

    public function sale(Request $request): View
    {
        return $this->list($request, 'sale');
    }

    public function rent(Request $request): View
    {
        return $this->list($request, 'rent');
    }

    public function show(Request $request, Property $property): View
    {
        abort_unless($property->isPublic() || $request->user()?->can('properties.manage'), 404);
        app(Tracking::class)->viewProperty($property);

        // Counted once per visitor session.
        $seen = (array) $request->session()->get('properties.viewed', []);
        if (! in_array($property->id, $seen, true) && $property->isPublic()) {
            $property->increment('views');
            $request->session()->put('properties.viewed', [...array_slice($seen, -49), $property->id]);
        }

        $property->load('images');

        return view('properties.show', [
            'property' => $property,
            'similar' => Property::query()->listed()->with('images')->whereKeyNot($property->id)
                ->where('purpose', $property->purpose)->where('city', $property->city)
                ->orderByRaw('type = ? desc', [$property->type])->latest('published_at')->limit(3)->get(),
            'mapsKey' => config('services.google_maps.key'),
        ]);
    }

    public function image(Request $request, PropertyImage $image, string $file): Response
    {
        abort_unless(basename($image->path) === $file && Storage::disk(Property::DISK)->exists($image->path), 404);
        abort_unless($image->property?->isPublic() || $request->user()?->can('properties.manage'), 404);
        $width = in_array((int) $request->query('w'), [480, 800], true) ? (int) $request->query('w') : null;

        return app(OptimizedImage::class)->response(Storage::disk(Property::DISK), $image->path, ['Cache-Control' => 'public, max-age=604800'], $width);
    }

    private function list(Request $request, ?string $purpose): View
    {
        $filters = $this->search->filters($request, $purpose);
        $map = $request->query('view') === 'map';
        $query = $this->search->apply(Property::query()->listed()->with('images'), $filters);
        $page = match ($purpose) {
            'sale' => 'sale',
            'rent' => 'rent',
            default => 'properties',
        };

        return view('properties.index', [
            'purpose' => $purpose,
            'page' => $page,
            'filters' => $filters,
            'view' => $map ? 'map' : 'list',
            'properties' => $map ? null : $query->paginate((int) config('real_estate.per_page'))->withQueryString(),
            'pins' => $map ? $this->search->pins($query->limit((int) config('real_estate.map_limit'))->get()) : [],
            'mapsKey' => config('services.google_maps.key'),
        ]);
    }
}
