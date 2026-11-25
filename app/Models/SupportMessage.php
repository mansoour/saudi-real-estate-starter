<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One item of a support conversation: received ("in"), our reply ("out") or an internal note ("note",
 * never sent). Replies keep the email's Message-ID and the Resend id, so answers find their thread and
 * delivery events show beside the reply.
 */
#[Fillable(['conversation_id', 'direction', 'user_id', 'from_email', 'from_name', 'to', 'cc', 'subject', 'body_text', 'body_html', 'message_id', 'in_reply_to', 'references', 'resend_id', 'email_log_id', 'authentication'])]
class SupportMessage extends Model
{
    public const DIRECTIONS = ['in', 'out', 'note'];

    protected function casts(): array
    {
        return ['to' => 'array', 'cc' => 'array', 'authentication' => 'array'];
    }

    /** @return BelongsTo<SupportConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(SupportConversation::class, 'conversation_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<EmailLog, $this> */
    public function emailLog(): BelongsTo
    {
        return $this->belongsTo(EmailLog::class);
    }

    /** @return HasMany<SupportAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(SupportAttachment::class, 'message_id');
    }

    /** Whether the sender's server vouched for it: any of SPF, DKIM or DMARC reported as failed. */
    public function failedAuthentication(): bool
    {
        return in_array('fail', array_values($this->authentication ?? []), true);
    }
}
