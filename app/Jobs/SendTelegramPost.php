<?php

namespace App\Jobs;

use App\Models\TelegramChat;
use App\Models\TelegramPost;
use App\Services\Telegram\TelegramClient;
use App\Services\Telegram\TelegramError;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Sends one post to its channel or group. When Telegram asks to slow down, it waits as long
 * as Telegram says; when the bot was removed from the chat, the chat is marked removed and
 * gets nothing more. Each try is counted on the post, and its last error is kept for staff.
 */
class SendTelegramPost implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public readonly int $postId) {}

    public function handle(TelegramClient $telegram): void
    {
        $post = TelegramPost::query()->with('chat.bot')->find($this->postId);
        if (! $post || $post->status !== TelegramPost::QUEUED || ! $post->chat?->bot) {
            return;
        }

        $post->increment('attempts');

        try {
            // A Studio post carries its picture; the text becomes its caption.
            $image = $post->image_path && Storage::disk('media')->exists($post->image_path) ? Storage::disk('media')->get($post->image_path) : null;
            $message = $image !== null
                ? $telegram->sendPhoto($post->chat->bot, $post->chat->chat_id, $image, $post->text, $post->button_label, $post->button_url)
                : $telegram->sendMessage($post->chat->bot, $post->chat->chat_id, $post->text, $post->button_label, $post->button_url);
            $post->update(['status' => TelegramPost::SENT, 'message_id' => $message['message_id'] ?? null, 'sent_at' => now(), 'error' => null]);
        } catch (TelegramError $error) {
            if ($error->retryAfter > 0) {
                $post->update(['error' => $error->getMessage()]);
                $this->release($error->retryAfter + 1);

                return;
            }
            if ($error->lostTheChat()) {
                $post->chat->update(['status' => TelegramChat::REMOVED]);
            }
            // A refusal (bad HTML, removed from the chat) does not get better by trying again.
            $post->update(['status' => TelegramPost::FAILED, 'error' => $error->getMessage()]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        TelegramPost::query()->whereKey($this->postId)->where('status', TelegramPost::QUEUED)
            ->update(['status' => TelegramPost::FAILED, 'error' => mb_substr((string) $exception?->getMessage(), 0, 1000)]);
    }
}
