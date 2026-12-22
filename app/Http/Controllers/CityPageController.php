<?php

namespace App\Http\Controllers;

use App\Models\Property;
use App\Support\RealEstateCatalog;
use App\Support\SiteStats;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Properties by place: every city with its picture and how many properties it has, a city's page
 * (its districts and its properties), and a district's page. Cities and districts switched off
 * in Admin > Properties > Cities answer "not found".
 */
class CityPageController extends Controller
{
    public function __construct(private readonly RealEstateCatalog $catalog) {}

    public function index(): View
    {
        $counts = SiteStats::byCity();

        return view('cities.index', [
            // In the order staff set (Admin > Properties > Cities).
            'cities' => collect($this->catalog->cityCodes())->map(fn (string $code) => [...$this->catalog->city($code), 'code' => $code, 'count' => $counts[$code] ?? 0])
                ->values()->all(),
        ]);
    }

    public function show(Request $request, string $city): View
    {
        $place = $this->catalog->city($city);
        abort_unless($place && $place['active'], 404);

        return view('cities.show', [
            'code' => $city,
            'place' => $place,
            'district' => null,
            ...$this->listing($request, $city, null),
        ]);
    }

    public function district(Request $request, string $city, string $district): View
    {
        $place = $this->catalog->city($city);
        abort_unless($place && $place['active'] && $this->catalog->districtIsOffered($city, $district), 404);

        return view('cities.show', [
            'code' => $city,
            'place' => $place,
            'district' => $district,
            ...$this->listing($request, $city, $district),
        ]);
    }

    /** The listed properties of the place (sale, rent or both) and how many each district has. */
    private function listing(Request $request, string $city, ?string $district): array
    {
        $purpose = in_array($request->query('purpose'), config('real_estate.purposes'), true) ? (string) $request->query('purpose') : null;
        $byDistrict = Property::query()->listed()->where('city', $city)->selectRaw('district, count(*) as total')->groupBy('district')
            ->pluck('total', 'district')->map(fn ($n) => (int) $n)->all();

        return [
            'purpose' => $purpose,
            'districtCounts' => $byDistrict,
            'total' => array_sum($byDistrict),
            'properties' => Property::query()->listed()->with('images')->where('city', $city)
                ->when($district, fn ($q) => $q->where('district', $district))
                ->when($purpose, fn ($q) => $q->where('purpose', $purpose))
                ->orderByDesc('is_featured')->orderByDesc('published_at')->orderByDesc('id')
                ->paginate((int) config('real_estate.per_page'))->withQueryString(),
        ];
    }
}
