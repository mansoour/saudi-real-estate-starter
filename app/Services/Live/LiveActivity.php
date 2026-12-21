<?php

namespace App\Services\Live;

use App\Models\Order;
use App\Models\Product;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Activity for the live cards: someone ordered from the shop.
 * Never who did it, never private text: only the name of a product they bought. Pages ask only
 * for what happened since they opened, so a card always means "just now". Cached briefly as
 * plain arrays.
 */
class LiveActivity
{
    /** How far back a page may ask: anything older is not "live" any more. */
    private const WINDOW_MINUTES = 10;

    private const LIMIT = 5;

    public const TYPES = ['order_placed'];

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
     * Names for the sample cards: products on sale.
     *
     * @return list<string>
     */
    public function sampleNames(): array
    {
        $locale = app()->getLocale();

        return Cache::remember('live.samples.'.$locale, 3600, fn () => Product::query()->visible()->latest('id')->limit(12)->get()
            ->map(fn (Product $product) => (string) $product->localized('name', $locale))->filter()->values()->all());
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
     * Paid orders since then, each named by its first item.
     *
     * @return Collection<int, array{type: string, name: string, at: CarbonInterface}>
     */
    private function events(CarbonInterface $since, int $limit): Collection
    {
        $locale = app()->getLocale();

        return Order::query()->with('items')->where('paid_at', '>=', $since)
            ->latest('paid_at')->limit($limit)->get()
            ->map(fn (Order $order) => ['type' => 'order_placed', 'name' => (string) $order->items->first()?->displayName($locale), 'at' => $order->paid_at])
            ->filter(fn (array $event) => $event['name'] !== '')
            ->values();
    }
}
