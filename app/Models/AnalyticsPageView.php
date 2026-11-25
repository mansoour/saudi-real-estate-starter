<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A page a visit opened, and how long it stayed there (until the next page or the last
 * heartbeat). Removed with its visit.
 */
#[Fillable(['session_id', 'path', 'viewed_at', 'seconds'])]
class AnalyticsPageView extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['viewed_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<AnalyticsSession, $this>
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(AnalyticsSession::class, 'session_id');
    }
}
