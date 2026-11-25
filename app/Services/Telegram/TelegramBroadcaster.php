<?php

namespace App\Services\Telegram;

use App\Jobs\SendTelegramPost;
use App\Models\TelegramBroadcast;
use App\Models\TelegramChat;
use App\Models\TelegramPost;
use App\Services\Chats\ChatChannels;

/**
 * Sends a message staff wrote to its chosen channels and groups: each gets the text in its
 * language (both texts for a chat in both languages; the other one when only one is written).
 * Staff wrote it, so it goes out even in chats that approve automatic posts first.
 */
class TelegramBroadcaster
{
    /** @return int posts made */
    public function send(TelegramBroadcast $broadcast): int
    {
        // Telegram posts switched off (Admin → Chats → Channels): it waits, still scheduled.
        if (! app(ChatChannels::class)->on('telegram', 'posts')) {
            return 0;
        }
        $made = 0;
        $chats = TelegramChat::query()->deliverable()->whereKey($broadcast->chat_ids ?? [])->get();

        foreach ($chats as $chat) {
            $parts = collect($chat->locales())
                ->map(fn (string $locale) => [$broadcast->{'text_'.$locale}, $broadcast->{'button_label_'.$locale}])
                ->filter(fn (array $part) => filled($part[0]));
            if ($parts->isEmpty()) {
                $other = $chat->language === 'ar' ? 'en' : 'ar';
                $parts = collect([[$broadcast->{'text_'.$other}, $broadcast->{'button_label_'.$other}]])->filter(fn (array $part) => filled($part[0]));
            }
            if ($parts->isEmpty()) {
                continue;
            }

            $post = TelegramPost::query()->firstOrCreate(['telegram_chat_id' => $chat->id, 'dedupe_key' => 'broadcast:'.$broadcast->id], [
                'telegram_broadcast_id' => $broadcast->id,
                'event' => 'broadcast',
                'subject_type' => $broadcast->getMorphClass(),
                'subject_id' => $broadcast->id,
                'text' => $parts->pluck(0)->implode("\n\n———\n\n"),
                'button_label' => $broadcast->button_url ? ($parts->pluck(1)->filter()->unique()->implode(' | ') ?: null) : null,
                'button_url' => $broadcast->button_url,
                'status' => TelegramPost::QUEUED,
            ]);

            if ($post->wasRecentlyCreated) {
                SendTelegramPost::dispatch($post->id);
                $made++;
            }
        }

        $broadcast->update(['status' => TelegramBroadcast::SENT, 'sent_at' => now()]);

        return $made;
    }
}
