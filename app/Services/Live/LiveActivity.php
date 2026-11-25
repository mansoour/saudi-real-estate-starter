<?php

namespace App\Services\Live;

use App\Models\ForumThread;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\SitePages;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Activity for the live cards: someone started a paid plan, or started a community thread.
 * Never who did it, never private text: only a plan's name or a public thread's title. Pages
 * ask only for what happened since they opened, so a card always means "just now". Cached
 * briefly as plain arrays.
 */
class LiveActivity
{
    /** How far back a page may ask: anything older is not "live" any more. */
    private const WINDOW_MINUTES = 10;

    private const LIMIT = 5;

    public const TYPES = ['plan_started', 'thread_started'];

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
     * Names for the sample cards: the public plans' names.
     *
     * @return list<string>
     */
    public function sampleNames(): array
    {
        $locale = app()->getLocale();

        return Cache::remember('live.samples.'.$locale, 3600, fn () => Plan::query()->where('is_public', true)->where('is_free', false)->ordered()->get()
            ->map(fn (Plan $plan) => (string) $plan->localized('name', $locale))->filter()->values()->all());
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
     * @return Collection<int, array{type: string, name: string, at: CarbonInterface}>
     */
    private function events(CarbonInterface $since, int $limit): Collection
    {
        $locale = app()->getLocale();

        $plans = Subscription::query()->with('plan')->paid()->where('created_at', '>=', $since)
            ->whereHas('plan', fn ($query) => $query->where('is_free', false))
            ->latest()->limit($limit)->get()
            ->map(fn (Subscription $subscription) => ['type' => 'plan_started', 'name' => (string) $subscription->plan?->localized('name', $locale), 'at' => $subscription->created_at]);

        $threads = ForumThread::query()->where('created_at', '>=', $since)->when(! app(SitePages::class)->communityOn(), fn ($query) => $query->whereRaw('1 = 0'))
            ->latest()->limit($limit)->get(['id', 'title', 'created_at'])
            ->map(fn (ForumThread $thread) => ['type' => 'thread_started', 'name' => (string) $thread->title, 'at' => $thread->created_at]);

        return $plans->concat($threads);
    }
}
