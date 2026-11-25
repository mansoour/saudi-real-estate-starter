<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An anonymous browser, known by the random id in its "saas_vid" cookie, to count unique
 * and returning visitors. The member it belongs to once they sign in.
 */
#[Fillable(['uuid', 'user_id', 'sessions', 'first_seen_at', 'last_seen_at'])]
class AnalyticsVisitor extends Model
{
    use Prunable;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['first_seen_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    /**
     * @return HasMany<AnalyticsSession, $this>
     */
    public function visits(): HasMany
    {
        return $this->hasMany(AnalyticsSession::class, 'visitor_id');
    }

    /** Not seen for 12 months: removed with its sessions and journeys. */
    public function prunable(): Builder
    {
        return static::query()->where('last_seen_at', '<', now()->subMonths(12));
    }
}
