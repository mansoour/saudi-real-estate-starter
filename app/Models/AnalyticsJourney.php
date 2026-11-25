<?php

namespace App\Models;

use App\Onboarding\OnboardingSteps;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A visitor's way through the start journey (/app/start): each step reached with when and
 * how long it took, the answers given so far, where they stopped, whether they finished,
 * and the member they became. Kept 12 months.
 */
#[Fillable(['visitor_id', 'session_id', 'user_id', 'journey', 'started_at', 'last_seen_at', 'last_step', 'steps', 'answers', 'completed_at', 'country', 'device', 'locale'])]
class AnalyticsJourney extends Model
{
    use Prunable;

    /** The start journey's steps, in order (as in the member app). */
    public const STEPS = OnboardingSteps::ORDER;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'last_seen_at' => 'datetime', 'completed_at' => 'datetime', 'steps' => 'array', 'answers' => 'array'];
    }

    /**
     * @return BelongsTo<AnalyticsVisitor, $this>
     */
    public function visitor(): BelongsTo
    {
        return $this->belongsTo(AnalyticsVisitor::class, 'visitor_id');
    }

    /**
     * @return BelongsTo<AnalyticsSession, $this>
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(AnalyticsSession::class, 'session_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Seconds from the first step to the last one reached. */
    public function duration(): int
    {
        return max(0, (int) $this->started_at->diffInSeconds($this->last_seen_at));
    }

    public function prunable(): Builder
    {
        return static::query()->where('last_seen_at', '<', now()->subMonths(12));
    }
}
