<?php

namespace App\Models;

use Database\Factories\TelegramPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One message to one channel or group: what it says, what it was about, and whether it went.
 * The log of everything the site posts on Telegram. A key per subject keeps the same news from
 * being posted twice in a chat.
 */
#[Fillable(['telegram_chat_id', 'telegram_broadcast_id', 'event', 'subject_type', 'subject_id', 'dedupe_key', 'text', 'button_label', 'button_url', 'image_path', 'status', 'scheduled_at', 'message_id', 'error', 'attempts', 'decided_by', 'sent_at'])]
class TelegramPost extends Model
{
    /** @use HasFactory<TelegramPostFactory> */
    use HasFactory;

    /** Waiting for staff, in a chat that asks to approve each post. */
    public const AWAITING = 'awaiting_approval';

    public const QUEUED = 'queued';

    /** Waiting for its time (spaced from the chat's other posts, or chosen by staff). */
    public const SCHEDULED = 'scheduled';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const REJECTED = 'rejected';

    public const STATUSES = [self::AWAITING, self::SCHEDULED, self::QUEUED, self::SENT, self::FAILED, self::REJECTED];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'scheduled_at' => 'datetime', 'message_id' => 'integer', 'attempts' => 'integer'];
    }

    /** @return BelongsTo<TelegramChat, $this> */
    public function chat(): BelongsTo
    {
        return $this->belongsTo(TelegramChat::class, 'telegram_chat_id');
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** The message on Telegram, when the chat has a public @username. */
    public function link(): ?string
    {
        $username = $this->chat?->username;

        return $username && $this->message_id ? "https://t.me/{$username}/{$this->message_id}" : null;
    }
}
