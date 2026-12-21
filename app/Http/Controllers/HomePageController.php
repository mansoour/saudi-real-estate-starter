<?php

namespace App\Http\Controllers;

use App\Branding\Hero;
use App\Branding\Homepage;
use App\Models\Product;
use App\Models\Property;
use App\Models\StoreCategory;
use App\Models\Testimonial;
use App\Store\Store;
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
    private const CITIES = 8;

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
            'cityCounts' => $homepage->enabled('cities') ? array_slice(SiteStats::byCity(), 0, self::CITIES, true) : [],
            // The shop's shelves and featured products, while the shop is open.
            'storeCategories' => $homepage->enabled('categories') && app(Store::class)->enabled()
                ? StoreCategory::query()->where('is_active', true)->whereNull('parent_id')->ordered()->limit(8)->get() : collect(),
            'featuredProducts' => $homepage->enabled('products') && app(Store::class)->enabled()
                ? Product::query()->visible()->with(['images', 'variants' => fn ($q) => $q->where('is_active', true)])->orderByDesc('is_featured')->orderByDesc('sold_count')->orderByDesc('id')->limit(8)->get() : collect(),
            'testimonials' => $homepage->enabled('testimonials') ? Testimonial::query()->onHome()->with('user.memberProfile')->limit(Testimonial::HOME_LIMIT)->get() : collect(),
            'stats' => $homepage->enabled('stats') ? SiteStats::all() : [],
        ]);
    }
}
