<?php

namespace App\Services\Chats;

use App\Enums\Permission;
use App\Models\ChatContact;
use App\Models\ChatMessage;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Knowledge\KnowledgeSettings;
use RuntimeException;

/**
 * A reply written by staff to someone's chat, sent on that chat's channel (Telegram or
 * WhatsApp), whether written in Admin → Chats or in the staff bot on Telegram. Logged with the
 * chat, and automatic answers wait for the pause set in Admin → Knowledge.
 */
class StaffReplies
{
    public function __construct(
        private readonly ChatSender $sender,
        private readonly KnowledgeSettings $knowledge,
        private readonly AuditLogger $audit,
    ) {}

    /** Staff who may read and answer chats. */
    public static function allowed(?User $user): bool
    {
        return $user !== null && $user->can(Permission::AdminAccess->value) && $user->can(Permission::ChatsInbox->value);
    }

    /**
     * @param  string  $via  where it was written: "website" or "telegram"
     *
     * @throws RuntimeException the channel's reason when it cannot go
     */
    public function send(ChatContact $contact, User $staff, string $text, string $via = 'website'): ChatMessage
    {
        $sentId = $this->sender->send($contact, $text);

        $message = $contact->messages()->create(['direction' => ChatMessage::OUT, 'kind' => 'staff', 'body' => $text, 'staff_id' => $staff->id, 'external_id' => $sentId]);
        $hours = $this->knowledge->get('pause_hours');
        $contact->update(['inbox_read_at' => now(), 'ai_paused_until' => $hours > 0 ? now()->addHours($hours) : null]);
        $this->audit->record('chats.staff_reply', $contact, $via === 'website' ? [] : ['via' => $via], actor: $staff);

        return $message;
    }
}
