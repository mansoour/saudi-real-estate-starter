<?php

namespace App\Jobs;

use App\Models\ForumThread;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Services\Community\ChatQuestions;
use App\Services\Community\ForumAccess;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells members that a chat question reached the forums, in batches: each on the channels
 * they chose for it (Account settings → Notifications), and only members who may view the
 * thread. The accounts that post the questions are left out.
 */
class NotifyTelegramQuestionJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public readonly int $threadId, public readonly string $type) {}

    public function handle(ForumAccess $access): void
    {
        $thread = ForumThread::query()->with('category.parent')->find($this->threadId);
        if (! $thread) {
            return;
        }
        $notification = new MemberNotification($this->type, ['thread' => $thread->title], $thread->url());

        User::query()->whereNotNull('email_verified_at')
            ->whereDoesntHave('memberProfile', fn ($q) => $q->whereIn('username', ChatQuestions::ACCOUNTS))
            ->chunkById(500, function ($users) use ($notification, $thread, $access): void {
                Notification::send($users->filter(fn (User $user) => $access->canView($user, $thread->category)), $notification);
            });
    }
}
