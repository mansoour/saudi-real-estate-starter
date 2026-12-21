<?php

namespace App\Support;

use App\Models\Post;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * The live counts shown on the home page and About us: properties listed, the cities they
 * are in, members and blog posts, and listed properties by city. Kept for ten minutes as plain
 * arrays.
 */
final class SiteStats
{
    private const SECONDS = 600;

    /** @return array{years: int, deals: int, properties: int, cities: int, members: int, posts: int} */
    public static function all(): array
    {
        return Cache::remember('saas.home.stats.v3', self::SECONDS, fn (): array => [
            // Set by staff (Homepage > Statistics): nothing to count.
            'years' => 0,
            // Properties sold or rented through the site.
            'deals' => Property::query()->whereIn('status', ['sold', 'rented'])->count(),
            'properties' => Property::query()->listed()->count(),
            // The cities served (Admin > Properties > Cities, shown ones).
            'cities' => count(app(RealEstateCatalog::class)->cityCodes()),
            'members' => User::query()->whereDoesntHave('roles')->count(),
            'posts' => Post::query()->published()->count(),
        ]);
    }

    /**
     * Listed properties by city, the busiest first.
     *
     * @return array<string, int>
     */
    public static function byCity(): array
    {
        return Cache::remember('saas.home.cities.v1', self::SECONDS, fn (): array => Property::query()->listed()
            ->selectRaw('city, count(*) as total')->groupBy('city')->orderByDesc('total')->pluck('total', 'city')
            ->map(fn ($total) => (int) $total)->all());
    }
}
