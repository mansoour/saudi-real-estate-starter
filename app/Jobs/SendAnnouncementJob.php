<?php

namespace App\Jobs;

use App\Extension\ExtensionPairingService;
use App\Mail\NewsletterIssueMail;
use App\Models\Announcement;
use App\Models\NewsletterSubscriber;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\MemberNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Delivers an announcement to its audience in batches. Each member gets it in-app and,
 * when the announcement asks for email, by email unless they switched announcement
 * emails off. Sent once: the announcement is claimed before the first batch, so a retry or a
 * second copy of the job never sends it again.
 */
class SendAnnouncementJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public readonly int $announcementId) {}

    public function handle(): void
    {
        $announcement = Announcement::query()->find($this->announcementId);

        $claimed = $announcement && Announcement::query()->whereKey($announcement->id)->whereNull('sent_at')->update(['sent_at' => now()]) === 1;
        if (! $claimed) {
            return;
        }

        $count = 0;
        // Without email chosen for this announcement, members get it in-app only.
        $notification = new MemberNotification('announcement', ['announcement' => $announcement->id], $announcement->url ?: route('notifications.index'), allowEmail: $announcement->send_email);

        self::audience($announcement->audience)->chunkById(500, function ($users) use ($notification, &$count) {
            Notification::send($users, $notification);
            $count += $users->count();
        });

        // Visitors on the newsletter list have no account: they get the email only.
        if ($announcement->audience === 'newsletter' && $announcement->send_email) {
            NewsletterSubscriber::query()->active()->whereNull('user_id')->chunkById(500, function ($subscribers) use ($announcement, &$count) {
                foreach ($subscribers as $subscriber) {
                    Mail::to($subscriber->email)->locale($subscriber->locale)->queue(new NewsletterIssueMail($announcement, $subscriber));
                }
                $count += $subscribers->count();
            });
        }

        $announcement->forceFill(['recipients' => $count])->save();

        // An announcement for everyone is also news for the Telegram channels (ADR-015).
        if ($announcement->audience === 'all') {
            AnnounceOnTelegram::about('announcement', $announcement);
        }
    }

    /**
     * @return Builder<User>
     */
    public static function audience(string $audience): Builder
    {
        $query = User::query()->whereNotNull('email_verified_at');

        if ($audience === 'staff') {
            return $query->whereHas('roles');
        }

        // Members who chose news and offers by email (at sign-up or in their notifications).
        if ($audience === 'newsletter') {
            return $query->where('marketing_opt_in', true);
        }

        // Members with a linked Chrome extension (it shows the announcement as an alert).
        if ($audience === 'extension') {
            return $query->whereIn('id', PersonalAccessToken::query()->where('name', ExtensionPairingService::TOKEN_NAME)
                ->where('tokenable_type', (new User)->getMorphClass())
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->select('tokenable_id'));
        }

        if (str_starts_with($audience, 'plan:')) {
            $code = substr($audience, 5);
            $default = Plan::default();

            return $query->where(fn ($w) => $w->whereHas('subscriptions', fn ($s) => $s->current()->whereHas('plan', fn ($p) => $p->where('code', $code)))
                ->when($default?->code === $code, fn ($none) => $none->orWhereDoesntHave('subscriptions', fn ($s) => $s->current())));
        }

        return $query;
    }
}
