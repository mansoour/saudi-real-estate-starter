<?php

namespace App\Services\Telegram;

use App\Jobs\SendTelegramPost;
use App\Models\TelegramChat;
use App\Models\TelegramPost;
use App\Settings\SettingsService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * When each post goes out. Posts to the same channel or group are spaced by the interval set in
 * Telegram → Posts, so news that arrives together (several articles at once) reaches the chat
 * one at a time; a post with no other close to it goes at once. Staff can also choose the time.
 * Scheduled posts are sent by saas:telegram-tick (every five minutes) once their time comes.
 */
class TelegramPostQueue
{
    public function __construct(private readonly SettingsService $settings) {}

    /** Minutes between two posts in the same chat; 0: each goes at once. */
    public function interval(): int
    {
        return max(0, (int) $this->settings->get('telegram.post_interval_minutes'));
    }

    /**
     * Sends the post now, or schedules it: at the time given, else in the chat's next free slot.
     */
    public function place(TelegramPost $post, ?CarbonInterface $at = null): void
    {
        $at ??= $this->nextSlot($post->chat ?? $post->chat()->first(), $post->id);
        if ($at === null || $at->lessThanOrEqualTo(now())) {
            $post->update(['status' => TelegramPost::QUEUED, 'scheduled_at' => null]);
            SendTelegramPost::dispatch($post->id);

            return;
        }
        $post->update(['status' => TelegramPost::SCHEDULED, 'scheduled_at' => $at]);
    }

    /**
     * The chat's next free time: an interval after its latest post sent or scheduled, or now (null)
     * when that has passed or there is no interval.
     */
    public function nextSlot(?TelegramChat $chat, ?int $except = null): ?Carbon
    {
        $minutes = $this->interval();
        if ($minutes === 0 || ! $chat) {
            return null;
        }
        $latest = collect([
            TelegramPost::query()->where('telegram_chat_id', $chat->id)->when($except, fn ($q) => $q->whereKeyNot($except))->where('status', TelegramPost::SCHEDULED)->max('scheduled_at'),
            TelegramPost::query()->where('telegram_chat_id', $chat->id)->when($except, fn ($q) => $q->whereKeyNot($except))->whereIn('status', [TelegramPost::QUEUED, TelegramPost::SENT])->max(DB::raw('coalesce(sent_at, updated_at)')),
        ])->filter()->map(fn ($at) => Carbon::parse($at))->max();
        $next = $latest?->copy()->addMinutes($minutes);

        return $next && $next->isFuture() ? $next : null;
    }

    /** Scheduled posts whose time has come: sent now, each once. */
    public function releaseDue(): int
    {
        $released = 0;
        TelegramPost::query()->where('status', TelegramPost::SCHEDULED)->where('scheduled_at', '<=', now())->orderBy('scheduled_at')->limit(200)->pluck('id')
            ->each(function (int $id) use (&$released) {
                // Taken by this run only: another run finds it queued already.
                if (TelegramPost::query()->whereKey($id)->where('status', TelegramPost::SCHEDULED)->update(['status' => TelegramPost::QUEUED]) === 1) {
                    SendTelegramPost::dispatch($id);
                    $released++;
                }
            });

        return $released;
    }
}
