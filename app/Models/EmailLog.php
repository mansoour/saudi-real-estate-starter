<?php

namespace App\Models;

use Database\Factories\EmailLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One sent email and the delivery events Resend reported for it.
 */
#[Fillable(['provider_id', 'mailer', 'user_id', 'to', 'subject', 'kind', 'status', 'events', 'error', 'sent_at', 'last_event_at'])]
class EmailLog extends Model
{
    /** @use HasFactory<EmailLogFactory> */
    use HasFactory, Prunable;

    public const SENT = 'sent';

    /** Statuses, in the order the filter lists them. */
    public const STATUSES = ['sent', 'delivered', 'delivery_delayed', 'opened', 'clicked', 'bounced', 'complained', 'failed'];

    /** Statuses that need someone's attention. */
    public const PROBLEMS = ['bounced', 'complained', 'failed', 'delivery_delayed'];

    protected function casts(): array
    {
        return ['events' => 'array', 'sent_at' => 'datetime', 'last_event_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Records the event and moves the status forward. Opened and clicked never replace a
     * problem, and a later "delivered" never hides a bounce.
     *
     * @param  array<string, mixed>  $details
     */
    public function recordEvent(string $status, \DateTimeInterface $at, array $details = []): void
    {
        $events = $this->events ?? [];
        $events[] = array_filter(['status' => $status, 'at' => $at->format(DATE_ATOM)] + $details, fn ($value) => $value !== null);

        $keep = in_array($this->status, self::PROBLEMS, true) && in_array($status, ['delivered', 'opened', 'clicked'], true);

        $this->forceFill([
            'events' => $events,
            'status' => $keep ? $this->status : $status,
            'error' => $details['reason'] ?? $this->error,
            'last_event_at' => $at,
        ])->save();
    }

    /**
     * Email history is kept for the retention period, then removed.
     */
    public function prunable(): Builder
    {
        return static::query()->where('sent_at', '<', now()->subDays(config('saas.operations.email_log_retention_days')));
    }
}
