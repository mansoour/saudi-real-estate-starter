<?php

namespace App\Services\Blog;

use App\Models\Post;
use App\Settings\SettingsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Publishes AI-drafted articles a few a day instead of all at once (Admin → Settings → Blog):
 * each day the next drafts in the queue get a publish time of their own, spread at random
 * within the hours chosen, and appear on the blog when it comes. The queue is the drafts
 * written from article ideas, oldest first, each original followed by its translation.
 * Posts written by staff are never published by this.
 */
class PublishingSchedule
{
    /** Articles the schedule may publish: drafted by AI from article ideas. */
    public const SOURCES = ['idea'];

    public function __construct(private readonly SettingsService $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('blog.enabled') && (bool) $this->settings->get('blog.auto_publish');
    }

    /** Drafts still waiting in the queue. */
    public function waiting(): int
    {
        return $this->queue()->count();
    }

    /** Posts given a publish time today (already published or still to come). */
    public function scheduledToday(): int
    {
        $timezone = config('saas.business_timezone');

        return Post::query()->whereIn('source', self::SOURCES)->where('status', 'published')
            ->whereBetween('published_at', [now($timezone)->startOfDay(), now($timezone)->endOfDay()])->count();
    }

    /**
     * Gives today's share of the queue its publish times. Run once a day; a second run the
     * same day adds nothing once the day's number is reached.
     *
     * @return Collection<int, Post> The posts scheduled now.
     */
    public function scheduleToday(): Collection
    {
        if (! $this->enabled()) {
            return collect();
        }

        $room = (int) $this->settings->get('blog.auto_publish_per_day') - $this->scheduledToday();
        if ($room <= 0) {
            return collect();
        }

        $posts = $this->queue()->take($room)->values();
        $times = $this->times($posts->count());

        return $posts->each(fn (Post $post, int $index) => $post->update(['status' => 'published', 'published_at' => $times[$index]]));
    }

    /**
     * The drafts in the order they go out: oldest first, each original followed by its
     * translation.
     *
     * @return Collection<int, Post>
     */
    public function queue(): Collection
    {
        $drafts = Post::query()->whereIn('source', self::SOURCES)->where('status', 'draft')->get(['id', 'locale', 'translation_of_id', 'status', 'published_at']);

        return $drafts->sortBy([
            fn (Post $a, Post $b) => ($a->translation_of_id ?? $a->id) <=> ($b->translation_of_id ?? $b->id),
            fn (Post $a, Post $b) => ($a->translation_of_id === null ? 0 : 1) <=> ($b->translation_of_id === null ? 0 : 1),
        ])->values();
    }

    /**
     * Distinct random times today within the chosen hours (business timezone), earliest first; never
     * in the past.
     *
     * @return list<Carbon>
     */
    private function times(int $count): array
    {
        $timezone = config('saas.business_timezone');
        $from = (int) $this->settings->get('blog.auto_publish_from');
        $until = max($from + 1, (int) $this->settings->get('blog.auto_publish_until'));
        $start = now($timezone)->startOfDay()->addHours($from)->max(now($timezone)->addMinutes(5));
        $end = now($timezone)->startOfDay()->addHours($until)->max($start->copy()->addHour());
        $span = (int) $start->diffInMinutes($end);

        // Even slots, each time at a random point of its slot: spread out, but never on the hour.
        $slot = max(1, intdiv($span, max(1, $count)));
        $times = [];
        for ($i = 0; $i < $count; $i++) {
            $times[] = $start->copy()->addMinutes($i * $slot + random_int(0, max(0, $slot - 1)))->setSecond(random_int(0, 59))->utc();
        }

        return $times;
    }
}
