<?php

namespace App\Services\Live;

use App\Models\Order;
use App\Models\Property;
use App\Models\PropertyRequest;
use App\Support\RealEstateCatalog;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Activity for the live cards: someone booked a viewing, showed interest in a property, saved
 * one to their favourites, asked for a valuation, or ordered from the shop.
 * Never who did it, never private text: only the property, the city or the product. Pages ask only
 * for what happened since they opened, so a card always means "just now". Cached briefly as
 * plain arrays.
 */
class LiveActivity
{
    /** How far back a page may ask: anything older is not "live" any more. */
    private const WINDOW_MINUTES = 10;

    private const LIMIT = 5;

    public const TYPES = ['viewing_booked', 'interest_shown', 'favorite_added', 'valuation_requested', 'order_placed'];

    /** The kinds a sample card can be: about one of the listed properties. */
    public const SAMPLE_TYPES = ['viewing_booked', 'interest_shown', 'favorite_added'];

    /** Which request kind makes which card, and what names it. */
    private const REQUEST_TYPES = ['viewing' => 'viewing_booked', 'interest' => 'interest_shown', 'valuation' => 'valuation_requested'];

    /**
     * Events after $since (at most ten minutes ago), oldest first, of the chosen kinds.
     *
     * @param  list<string>  $types
     * @return list<array{type: string, name: string, at: string}>
     */
    public function since(CarbonInterface $since, array $types): array
    {
        $floor = now()->subMinutes(self::WINDOW_MINUTES);
        $since = $since->greaterThan($floor) ? $since : $floor;

        return collect($this->window())
            ->filter(fn (array $event) => in_array($event['type'], $types, true) && $event['at'] > $since->toIso8601String())
            ->take(self::LIMIT)
            ->values()->all();
    }

    /**
     * The last two weeks of activity, newest first, for staff on the Live page.
     *
     * @return list<array{type: string, name: string, at: string, ago: string}>
     */
    public function recent(): array
    {
        $locale = app()->getLocale();

        return Cache::remember('live.activity.'.$locale, 60, fn () => $this->events(now()->subDays(14), 12)
            ->sortByDesc('at')->take(12)
            ->map(fn (array $event) => [...$event, 'ago' => $event['at']->locale($locale)->diffForHumans(), 'at' => $event['at']->toIso8601String()])
            ->values()->all());
    }

    /**
     * Names for the sample cards: listed properties, featured first.
     *
     * @return list<string>
     */
    public function sampleNames(): array
    {
        $locale = app()->getLocale();

        return Cache::remember('live.samples.'.$locale, 3600, fn () => Property::query()->listed()->orderByDesc('is_featured')->latest('published_at')->limit(12)->get()
            ->map(fn (Property $property) => (string) $property->localized('title', $locale))->filter()->values()->all());
    }

    /**
     * Everything in the last ten minutes, oldest first, shared by every page for a few seconds.
     *
     * @return list<array{type: string, name: string, at: string}>
     */
    private function window(): array
    {
        $locale = app()->getLocale();

        return Cache::remember('live.window.'.$locale, 10, fn () => $this->events(now()->subMinutes(self::WINDOW_MINUTES), 50)
            ->sortBy('at')
            ->map(fn (array $event) => [...$event, 'at' => $event['at']->toIso8601String()])
            ->values()->all());
    }

    /**
     * Requests (viewings, interest, valuations), favourites and paid orders since then, each named
     * by its property, its city or its first item.
     *
     * @return Collection<int, array{type: string, name: string, at: CarbonInterface}>
     */
    private function events(CarbonInterface $since, int $limit): Collection
    {
        $locale = app()->getLocale();
        $catalog = app(RealEstateCatalog::class);

        $requests = PropertyRequest::query()->with('property')->whereIn('kind', array_keys(self::REQUEST_TYPES))
            ->where('created_at', '>=', $since)->latest()->limit($limit)->get()
            ->map(fn (PropertyRequest $request) => [
                'type' => self::REQUEST_TYPES[$request->kind],
                'name' => $request->kind === 'valuation'
                    ? $catalog->cityName(is_string($request->details['city'] ?? null) ? $request->details['city'] : null)
                    : (string) $request->property?->localized('title', $locale),
                'at' => $request->created_at,
            ]);
        $favorites = DB::table('property_favorites')->join('properties', 'properties.id', '=', 'property_favorites.property_id')
            ->where('property_favorites.created_at', '>=', $since)->latest('property_favorites.created_at')->limit($limit)
            ->get(['property_favorites.property_id', 'property_favorites.created_at']);
        $properties = Property::query()->whereIn('id', $favorites->pluck('property_id'))->get()->keyBy('id');
        $saved = $favorites->map(fn (object $favorite) => [
            'type' => 'favorite_added',
            'name' => (string) $properties->get($favorite->property_id)?->localized('title', $locale),
            'at' => Carbon::parse($favorite->created_at),
        ]);
        $orders = Order::query()->with('items')->where('paid_at', '>=', $since)
            ->latest('paid_at')->limit($limit)->get()
            ->map(fn (Order $order) => ['type' => 'order_placed', 'name' => (string) $order->items->first()?->displayName($locale), 'at' => $order->paid_at]);

        return $requests->concat($saved)->concat($orders)
            ->filter(fn (array $event) => $event['name'] !== '')
            ->sortByDesc('at')->take($limit)
            ->values();
    }
}
