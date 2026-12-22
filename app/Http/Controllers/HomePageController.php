<?php

namespace App\Http\Controllers;

use App\Branding\Hero;
use App\Branding\Homepage;
use App\Models\Product;
use App\Models\Property;
use App\Models\StoreCategory;
use App\Models\Testimonial;
use App\Store\Store;
use App\Support\RealEstateCatalog;
use App\Support\SiteStats;
use Illuminate\Contracts\View\View;

/**
 * The home page: the property search (or the animated hero when staff switch it on), featured
 * properties, what visitors can ask for (a property, a listing, a valuation), properties by
 * city, the shop, live counts, why us, how it works, reviews, common questions and a closing
 * call. Each section can be switched off and reworded in Admin -> Homepage.
 */
class HomePageController extends Controller
{
    /** Properties in the featured section. */
    private const FEATURED = 6;

    /** Cities in the "by city" section. */
    private const CITIES = 4;

    public function __invoke(Hero $hero, Homepage $homepage): View
    {
        return view('public.home', [
            'homepage' => $homepage,
            'hero' => $hero->forPage(app()->getLocale()),
            'heroLogo' => $hero->all()['logo'],
            'banner' => $homepage->enabled('banner') ? $homepage->banner(app()->getLocale()) : null,
            // Featured properties first, then the newest.
            'featuredProperties' => $homepage->enabled('properties')
                ? Property::query()->listed()->with('images')->orderByDesc('is_featured')->orderByDesc('published_at')->orderByDesc('id')->limit(self::FEATURED)->get() : collect(),
            'homeCities' => $homepage->enabled('cities') ? $this->cities() : [],
            // The shop's shelves and featured products, while the shop is open.
            'storeCategories' => $homepage->enabled('categories') && app(Store::class)->enabled()
                ? StoreCategory::query()->where('is_active', true)->whereNull('parent_id')->ordered()->limit(8)->get() : collect(),
            'featuredProducts' => $homepage->enabled('products') && app(Store::class)->enabled()
                ? Product::query()->visible()->with(['images', 'variants' => fn ($q) => $q->where('is_active', true)])->orderByDesc('is_featured')->orderByDesc('sold_count')->orderByDesc('id')->limit(8)->get() : collect(),
            'testimonials' => $homepage->enabled('testimonials') ? Testimonial::query()->onHome()->with('user.memberProfile')->limit(Testimonial::HOME_LIMIT)->get() : collect(),
            'stats' => $homepage->enabled('stats') ? SiteStats::all() : [],
        ]);
    }

    /**
     * The first cities in the order staff set (Admin > Properties > Cities), those with listings
     * first, each with its picture and count; none while nothing is listed.
     *
     * @return list<array{code: string, name: string, description: ?string, image: ?string, count: int}>
     */
    private function cities(): array
    {
        $catalog = app(RealEstateCatalog::class);
        $counts = SiteStats::byCity();
        if (array_sum($counts) === 0) {
            return [];
        }

        return collect($catalog->cityCodes())
            ->map(fn (string $code): ?array => ($city = $catalog->city($code)) && $city['active'] ? ['code' => $code, 'name' => $city['name'], 'description' => $city['description'], 'image' => $city['image'], 'count' => $counts[$code] ?? 0] : null)
            ->filter()
            ->sortBy([fn (array $a, array $b): int => ($b['count'] > 0) <=> ($a['count'] > 0)])
            ->take(self::CITIES)->values()->all();
    }
}
