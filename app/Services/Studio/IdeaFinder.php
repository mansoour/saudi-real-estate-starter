<?php

namespace App\Services\Studio;

use App\Models\Announcement;
use App\Models\Post;
use App\Models\PromoCode;
use App\Models\SocialPost;
use Illuminate\Database\Eloquent\Model;

/**
 * Finds what is worth a social media post in the site's own content, as ideas in Admin →
 * Studio: blog posts and announcements published lately, and promo codes running now.
 * Staff add ideas of their own too (custom, or about a plan). Each piece of news is
 * suggested once; staff decide what becomes a post.
 */
class IdeaFinder
{
    /** How recent a post or announcement must be to be suggested. */
    private const RECENT_DAYS = 14;

    /** @return int how many new ideas were added */
    public function find(): int
    {
        $added = 0;
        $locale = (string) config('saas.default_locale', 'en');

        Post::query()->published()->where('published_at', '>=', now()->subDays(self::RECENT_DAYS))->get()
            ->each(function (Post $post) use (&$added) {
                $added += $this->add('blog_post', $post, $post->title);
            });

        Announcement::query()->whereNotNull('sent_at')->where('sent_at', '>=', now()->subDays(self::RECENT_DAYS))->get()
            ->each(function (Announcement $announcement) use (&$added, $locale) {
                $added += $this->add('announcement', $announcement, (string) $announcement->localized('title', $locale));
            });

        PromoCode::query()->where('is_active', true)->whereNull('partner_id')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))->get()
            ->each(function (PromoCode $code) use (&$added, $locale) {
                $added += $this->add('promotion', $code, __('studio.design.promo_headline', ['percent' => $code->discount_percent.'%'], $locale).' · '.$code->code);
            });

        return $added;
    }

    private function add(string $kind, Model $source, string $label): int
    {
        $idea = SocialPost::query()->firstOrCreate(
            ['kind' => $kind, 'source_type' => $source->getMorphClass(), 'source_id' => $source->getKey()],
            ['label' => mb_substr($label, 0, 250), 'status' => 'idea'],
        );

        return $idea->wasRecentlyCreated ? 1 : 0;
    }
}
