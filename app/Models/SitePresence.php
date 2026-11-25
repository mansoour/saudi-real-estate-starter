<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One browser session on the site and the page it was last on.
 */
#[Fillable(['session_key', 'user_id', 'path', 'device', 'locale', 'started_at', 'last_seen_at', 'analytics_session'])]
class SitePresence extends Model
{
    use Prunable;

    /** Seen within this many seconds counts as online now. */
    public const ONLINE_SECONDS = 120;

    protected $table = 'site_presence';

    protected $primaryKey = 'session_key';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<SitePresence>  $query
     */
    public function scopeOnline(Builder $query): void
    {
        $query->where('last_seen_at', '>=', now()->subSeconds(self::ONLINE_SECONDS));
    }

    /**
     * Its visit in the statistics: country, where it came from.
     *
     * @return BelongsTo<AnalyticsSession, $this>
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(AnalyticsSession::class, 'analytics_session', 'uuid');
    }

    public function prunable(): Builder
    {
        return static::query()->where('last_seen_at', '<', now()->subDay());
    }
}
