<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A review of the site: written by a member (one each, approved by staff before it shows) or
 * entered by staff from a customer's words with their consent. Shown on the reviews page once
 * approved, published and consented; on the home page only when staff pick it.
 */
#[Fillable(['user_id', 'plan_code', 'status', 'author_name', 'show_name', 'author_title', 'quote', 'rating', 'photo_path', 'consent_confirmed', 'is_published', 'on_home', 'sort_order', 'locale', 'reviewed_at', 'reviewed_by', 'updated_by'])]
class Testimonial extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['author_title', 'quote'];

    public const STATUSES = ['pending', 'approved', 'rejected'];

    /** Shown on the home page at most. */
    public const HOME_LIMIT = 6;

    protected function casts(): array
    {
        return ['rating' => 'integer', 'consent_confirmed' => 'boolean', 'is_published' => 'boolean', 'on_home' => 'boolean', 'show_name' => 'boolean', 'sort_order' => 'integer', 'reviewed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Approved, published and consented: on the reviews page.
     *
     * @param  Builder<Testimonial>  $query
     */
    public function scopeShown(Builder $query): void
    {
        $query->where('status', 'approved')->where('is_published', true)->where('consent_confirmed', true)->orderBy('sort_order')->latest('id');
    }

    /**
     * Shown, and picked for the home page.
     *
     * @param  Builder<Testimonial>  $query
     */
    public function scopeOnHome(Builder $query): void
    {
        // A review set to one language shows on the home page in that language only; the reviews page shows all.
        $query->shown()->where('on_home', true)->where(fn (Builder $language) => $language->whereNull('locale')->orWhere('locale', app()->getLocale()));
    }

    public function isMemberReview(): bool
    {
        return $this->user_id !== null;
    }

    /** The name shown with the review: the member's name when they agreed to it, else anonymous. */
    public function displayName(): string
    {
        return $this->show_name && filled($this->author_name) ? (string) $this->author_name : __('public.reviews.anonymous');
    }

    /** The plan the member was on when they wrote it, in the visitor's language. */
    public function planName(): ?string
    {
        return $this->plan_code ? Plan::query()->where('code', $this->plan_code)->first()?->localized('name') : null;
    }

    public function photoUrl(): ?string
    {
        if ($this->photo_path) {
            return route('media.testimonial', $this).'?v='.substr(md5($this->photo_path), 0, 8);
        }

        // A member's own review: their community profile photo, unless they post without their name.
        return $this->show_name ? $this->user?->avatarUrl() : null;
    }
}
