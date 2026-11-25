<?php

namespace App\Services\Chats;

use App\Models\ChatMessage;
use App\Notifications\StaffAlerts;
use Illuminate\Support\Str;

/**
 * Tells staff a message arrived on Telegram or WhatsApp (Admin → Staff alerts, "Chat
 * messages"), once per conversation: the first message after the chat was last opened, or
 * after an hour without one. Button presses and bot commands are not messages to staff; muted
 * people and the team never alert.
 */
class ChatAlerts
{
    /** Kinds of incoming message a person writes (not a button or a command). */
    private const KINDS = ['text', 'media'];

    private const QUIET_MINUTES = 60;

    public static function incoming(ChatMessage $message): void
    {
        if ($message->direction !== ChatMessage::IN || ! in_array($message->kind, self::KINDS, true)) {
            return;
        }
        $contact = $message->contact;
        if (! $contact || $contact->muted_at) {
            return;
        }
        // The team writing to the bots (the owner's WhatsApp, a staff member's Telegram): kept, read, no alert.
        if ($contact->isTeam()) {
            $contact->forceFill(['inbox_read_at' => now()])->saveQuietly();

            return;
        }

        $since = now()->subMinutes(self::QUIET_MINUTES);
        if ($contact->inbox_read_at?->greaterThan($since)) {
            $since = $contact->inbox_read_at;
        }
        $ongoing = $contact->messages()->where('direction', ChatMessage::IN)->whereIn('kind', self::KINDS)
            ->whereKeyNot($message->id)->where('created_at', '>', $since)->exists();
        if ($ongoing) {
            return;
        }

        StaffAlerts::send('staff_chat_message', [
            'name' => $contact->displayName(),
            'channel' => $contact->channel,
            'message' => Str::limit((string) $message->body, 90),
            // So staff can answer it by replying to the alert on Telegram.
            'chat_contact_id' => $contact->id,
            ...($message->media_path ? ['media' => $message->media_path] : []),
        ], route('admin.chats.show', $contact));
    }
}
