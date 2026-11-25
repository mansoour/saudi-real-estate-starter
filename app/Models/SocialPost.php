<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * An idea for a social media post in Admin → Studio, from finding it to posting it.
 */
#[Fillable(['kind', 'source_type', 'source_id', 'label', 'template', 'status', 'text_ar', 'text_en', 'images', 'scheduled_at', 'channels', 'post_locale', 'results', 'notes', 'posted_at', 'posted_url', 'created_by'])]
class SocialPost extends Model
{
    /** Where an idea stands: found, written, approved to post, waiting for its time, posted, or set aside. */
    /** Archived: done with, out of the to-do list, and not found again as a new idea. */
    public const STATUSES = ['idea', 'draft', 'ready', 'scheduled', 'posted', 'dismissed', 'archived'];

    /** Where an approved post can go out on its own (App\Services\Studio\Publisher). */
    public const CHANNELS = ['x', 'telegram'];

    /** What an idea is about. */
    public const KINDS = ['blog_post', 'announcement', 'promotion', 'plan', 'custom'];

    /** Picture sizes in pixels: square and portrait (Instagram, Facebook), wide (X, LinkedIn), story (Snapchat, TikTok, stories). */
    public const SIZES = ['square' => [1080, 1080], 'portrait' => [1080, 1350], 'wide' => [1200, 675], 'story' => [1080, 1920]];

    /** Platforms with a share link (the post is opened ready to send, by hand). */
    public const PLATFORMS = ['x', 'linkedin', 'whatsapp', 'telegram', 'facebook'];

    protected function casts(): array
    {
        return ['posted_at' => 'datetime', 'images' => 'array', 'scheduled_at' => 'datetime', 'channels' => 'array', 'results' => 'array'];
    }

    /**
     * The saved picture for a language, in the first of the preferred sizes that exists.
     *
     * @param  list<string>  $sizes
     */
    public function imageFor(string $locale, array $sizes): ?string
    {
        // A carousel's first slide stands for the post.
        $images = collect($this->images ?? [])->where('locale', $locale)->filter(fn (array $image) => ($image['slide'] ?? 1) === 1);
        foreach ($sizes as $size) {
            if ($image = $images->firstWhere('size', $size)) {
                return $image['file'];
            }
        }

        return $images->first()['file'] ?? null;
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
