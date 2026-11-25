<?php

namespace App\Services\Chats;

use App\Models\ChatContact;
use App\Models\ChatMessage;
use App\Services\Telegram\TelegramClient;
use App\Services\Telegram\TelegramError;
use App\Services\WhatsApp\WhatsAppError;
use App\Services\WhatsApp\YCloudClient;
use RuntimeException;

/**
 * Sends a staff reply on the contact's own channel (ADR-016): Telegram through the bot they
 * wrote to; WhatsApp through YCloud, only within 24 hours of their last message (WhatsApp's
 * rule for anything but paid templates). Throws a RuntimeException with the channel's reason
 * when the message cannot go, after marking someone who blocked the bot.
 */
class ChatSender
{
    /** Hours after a person's last message in which WhatsApp lets us reply freely. */
    public const WHATSAPP_WINDOW_HOURS = 24;

    public function __construct(private readonly TelegramClient $telegram, private readonly YCloudClient $ycloud, private readonly ChatChannels $channels) {}

    public function canReply(ChatContact $contact): bool
    {
        return match ($contact->channel) {
            ChatContact::TELEGRAM => $contact->bot !== null && $contact->blocked_at === null,
            ChatContact::WHATSAPP => $this->channels->on(ChatContact::WHATSAPP) && $this->ycloud->configured() && $this->withinWindow($contact),
            default => false,
        };
    }

    /** WhatsApp: the person wrote in the last 24 hours. */
    public function withinWindow(ChatContact $contact): bool
    {
        $last = $contact->messages()->where('direction', ChatMessage::IN)->max('created_at');

        return $last !== null && now()->subHours(self::WHATSAPP_WINDOW_HOURS)->lessThan($last);
    }

    /** @return string|null the message's id on the channel */
    public function send(ChatContact $contact, string $text): ?string
    {
        if (! $this->canReply($contact)) {
            throw new RuntimeException($contact->channel === ChatContact::WHATSAPP
                ? (string) __('chats.admin.inbox.outside_window')
                : 'This chat cannot be answered from here.');
        }

        try {
            if ($contact->channel === ChatContact::WHATSAPP) {
                return $this->ycloud->sendText((string) $contact->phone, $text)['id'] ?? null;
            }

            return (string) ($this->telegram->sendMessage($contact->bot, $contact->chatId(), e($text))['message_id'] ?? '') ?: null;
        } catch (TelegramError $error) {
            if ($error->getCode() === 403) {
                $contact->update(['blocked_at' => now()]);
            }

            throw new RuntimeException($error->getMessage(), 0, $error);
        } catch (WhatsAppError $error) {
            throw new RuntimeException($error->getMessage(), 0, $error);
        }
    }
}
