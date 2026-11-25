<?php

namespace App\Jobs;

use App\Models\TelegramChat;
use App\Services\Chats\ChatChannels;
use App\Services\Telegram\TelegramAnnouncer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/**
 * News for the Telegram channels (a blog post published, an announcement…), turned into
 * posts off the request, so whatever made the news never waits for Telegram or fails with it.
 */
class AnnounceOnTelegram implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly string $event,
        public readonly string $subjectType,
        public readonly int $subjectId,
        public readonly string $occasion = '',
        public readonly ?string $happenedAt = null,
    ) {}

    /** Queues the news, when some approved chat could receive it. */
    public static function about(string $event, Model $subject, string $occasion = ''): void
    {
        if (app(ChatChannels::class)->on('telegram', 'posts') && TelegramChat::query()->deliverable()->exists()) {
            self::dispatch($event, $subject->getMorphClass(), (int) $subject->getKey(), $occasion, now()->toIso8601String());
        }
    }

    public function handle(TelegramAnnouncer $announcer): void
    {
        $class = Relation::getMorphedModel($this->subjectType) ?? $this->subjectType;
        $subject = class_exists($class) ? $class::query()->find($this->subjectId) : null;

        if ($subject) {
            $announcer->announce($this->event, $subject, $this->occasion, $this->happenedAt ? Carbon::parse($this->happenedAt) : now());
        }
    }
}
