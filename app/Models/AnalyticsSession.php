<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One visit: a run of page views with no gap longer than 30 minutes. Where it came from
 * (source, referrer, campaign), the country (Cloudflare's header), device, browser, language,
 * its pages and how long it lasted. Kept 12 months.
 */
#[Fillable([
    'uuid', 'visitor_id', 'user_id', 'day', 'started_at', 'last_seen_at', 'duration', 'page_views', 'landing_path', 'exit_path',
    'source', 'referrer_host', 'referrer', 'utm_source', 'utm_medium', 'utm_campaign', 'country', 'device', 'browser', 'os',
    'locale', 'browser_language', 'returning',
])]
class AnalyticsSession extends Model
{
    use Prunable;

    /** Where a visit came from. */
    public const SOURCES = ['direct', 'search', 'ai', 'social', 'referral', 'campaign'];

    public const DEVICES = ['desktop', 'mobile', 'tablet'];

    public $timestamps = false;

    protected function casts(): array
    {
        // `day` stays a plain Y-m-d (Riyadh) string, so it compares and groups the same in every database.
        return ['started_at' => 'datetime', 'last_seen_at' => 'datetime', 'returning' => 'boolean'];
    }

    /**
     * @return BelongsTo<AnalyticsVisitor, $this>
     */
    public function visitor(): BelongsTo
    {
        return $this->belongsTo(AnalyticsVisitor::class, 'visitor_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<AnalyticsPageView, $this>
     */
    public function pages(): HasMany
    {
        return $this->hasMany(AnalyticsPageView::class, 'session_id')->orderBy('viewed_at');
    }

    public function prunable(): Builder
    {
        return static::query()->where('last_seen_at', '<', now()->subMonths(12));
    }
}
