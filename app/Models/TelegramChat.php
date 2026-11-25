<?php

namespace App\Models;

use Database\Factories\TelegramChatFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A channel or group a bot was added to. It receives nothing until staff approve it; then
 * it gets the events it was set to, in its language, at once or after staff approve each
 * post.
 */
#[Fillable(['telegram_bot_id', 'chat_id', 'type', 'title', 'username', 'member_count', 'status', 'language', 'events', 'requires_approval', 'approved_by', 'approved_at'])]
class TelegramChat extends Model
{
    /** @use HasFactory<TelegramChatFactory> */
    use HasFactory;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    /** The bot was removed from the chat (or lost its rights there). */
    public const REMOVED = 'removed';

    /** Events a chat can receive, in the order staff see them. */
    public const EVENTS = ['announcement', 'blog_post', 'promotion', 'studio'];

    /** ar, en, or both (Arabic, then English, in one post). */
    public const LANGUAGES = ['ar', 'en', 'both'];

    protected function casts(): array
    {
        return ['chat_id' => 'integer', 'events' => 'array', 'requires_approval' => 'boolean', 'approved_at' => 'datetime', 'member_count' => 'integer'];
    }

    /** @return BelongsTo<TelegramBot, $this> */
    public function bot(): BelongsTo
    {
        return $this->belongsTo(TelegramBot::class, 'telegram_bot_id');
    }

    /** @return HasMany<TelegramPost, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(TelegramPost::class);
    }

    /**
     * Approved chats of active bots.
     *
     * @param  Builder<TelegramChat>  $query
     */
    public function scopeDeliverable(Builder $query): void
    {
        $query->where('status', self::APPROVED)->whereHas('bot', fn (Builder $bot) => $bot->where('is_active', true));
    }

    public function wants(string $event): bool
    {
        return in_array($event, $this->events ?? [], true);
    }

    /** The languages a post is written in for this chat. @return list<string> */
    public function locales(): array
    {
        return $this->language === 'both' ? ['ar', 'en'] : [$this->language];
    }
}
