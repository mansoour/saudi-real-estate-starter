<?php

namespace App\Models;

use Database\Factories\SupportConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * One support conversation with a person: started from the contact form or by an email they sent,
 * with every message received, every reply and every internal note in order. Open: waiting for us;
 * waiting: we replied and wait for them; resolved: done (a new message reopens it).
 */
#[Fillable(['subject', 'email', 'name', 'user_id', 'topic', 'channel', 'mailbox', 'status', 'is_priority', 'is_unread', 'is_spam', 'assigned_to', 'locale', 'last_message_at', 'resolved_at', 'resolved_by'])]
class SupportConversation extends Model
{
    /** @use HasFactory<SupportConversationFactory> */
    use HasFactory, Prunable;

    public const TOPICS = ['general', 'account', 'billing', 'refund', 'privacy', 'other'];

    public const STATUSES = ['open', 'waiting', 'resolved'];

    protected static function booted(): void
    {
        static::creating(function (SupportConversation $conversation): void {
            $conversation->token ??= Str::random(32);
            $conversation->email = mb_strtolower(trim($conversation->email));
        });
    }

    protected function casts(): array
    {
        return [
            'is_priority' => 'boolean',
            'is_unread' => 'boolean',
            'is_spam' => 'boolean',
            'last_message_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * Resolved conversations are deleted after the retention period (privacy policy), with their files.
     */
    public function prunable(): Builder
    {
        return static::query()->where('status', 'resolved')->where('resolved_at', '<', now()->subDays(config('saas.operations.contact_retention_days')));
    }

    protected function pruning(): void
    {
        SupportAttachment::query()->whereIn('message_id', $this->messages()->select('id'))->get()->each->deleteFile();
    }

    /** @return HasMany<SupportMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class, 'conversation_id')->orderBy('id');
    }

    /** @return HasOne<SupportMessage, $this> */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(SupportMessage::class, 'conversation_id')->where('direction', '!=', 'note')->latestOfMany();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** The reference people see in subjects: "#1234". */
    public function reference(): string
    {
        return '#'.$this->id;
    }

    /** The subject our replies carry, so mail apps keep the thread and we can find it again. */
    public function replySubject(): string
    {
        $subject = preg_replace('/^\s*((re|fw|fwd|رد)\s*:\s*)+/iu', '', $this->subject) ?: $this->subject;

        return 'Re: '.trim(str_replace('['.$this->reference().']', '', $subject)).' ['.$this->reference().']';
    }

    public function isResolved(): bool
    {
        return $this->status === 'resolved';
    }

    /** A new message from the person: back to "open" (also from resolved), and unread. */
    public function receivedMessage(): void
    {
        $this->forceFill(['status' => 'open', 'is_unread' => true, 'last_message_at' => now(), 'resolved_at' => null, 'resolved_by' => null])->save();
    }
}
