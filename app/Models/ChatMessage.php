<?php

namespace App\Models;

use App\Services\Chats\ChatAlerts;
use App\Services\Chats\ChatMedia;
use Database\Factories\ChatMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message of a chat (Telegram, WhatsApp), either way: what the person sent (a command,
 * text, a button) or what the bot answered or notified. Kept for staff, then removed after
 * the retention period. An answer staff found wrong is flagged, to write an auto-reply for it;
 * an answer from the knowledge base keeps its library question, sources, match and rating.
 * A staff alert sent on Telegram keeps its Telegram message id and the conversation it is
 * about, so staff can answer that conversation by replying to the alert.
 */
#[Fillable(['chat_contact_id', 'about_chat_contact_id', 'external_id', 'direction', 'kind', 'body', 'media_path', 'staff_id', 'flagged_at', 'flagged_by', 'knowledge_question_id', 'confidence', 'sources', 'feedback', 'took_ms'])]
class ChatMessage extends Model
{
    /** @use HasFactory<ChatMessageFactory> */
    use HasFactory, Prunable;

    public const IN = 'in';

    public const OUT = 'out';

    /** Days a private message is kept. */
    public const RETENTION_DAYS = 180;

    protected static function booted(): void
    {
        // Staff hear when someone writes (once per conversation).
        static::created(fn (ChatMessage $message) => ChatAlerts::incoming($message));
        // A file goes with its message (pruned one by one, so this also runs at the end of retention).
        static::deleted(fn (ChatMessage $message) => app(ChatMedia::class)->delete($message->media_path));
    }

    protected function casts(): array
    {
        return ['flagged_at' => 'datetime', 'confidence' => 'float', 'sources' => 'array', 'took_ms' => 'integer'];
    }

    /** The staff member who wrote a reply by hand. @return BelongsTo<User, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    /** The conversation a staff alert is about. @return BelongsTo<ChatContact, $this> */
    public function about(): BelongsTo
    {
        return $this->belongsTo(ChatContact::class, 'about_chat_contact_id');
    }

    /** @return BelongsTo<ChatContact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(ChatContact::class, 'chat_contact_id');
    }

    /** @return Builder<ChatMessage> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(self::RETENTION_DAYS));
    }
}
