<?php

namespace App\Notifications;

use App\Models\MemberFollowUp;
use App\Models\SignInDevice;
use App\Models\User;
use App\Settings\SettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Follow-up emails, so no one who started is lost (Admin → Settings → Follow-ups). Each kind
 * can be switched off and timed; each is sent once per occasion (MemberFollowUp keeps what
 * went).
 *
 *   verify_email   signed up, email not confirmed: the confirmation link again, a few times
 *   onboarding     confirmed, but the guided start not finished some days after sign-up
 *   inactive       no sign-in for many days (once per stretch away)
 *
 * Members may switch each one off in their notification settings, like any other email,
 * except the confirmation link. Only confirmed addresses get anything else.
 */
final class FollowUps
{
    public const KINDS = ['verify_email', 'onboarding', 'inactive'];

    /** How far back a past occasion is still followed up (so switching one on never mails years of history). */
    private const WINDOW_DAYS = 7;

    public function __construct(private readonly SettingsService $settings) {}

    /** @return array<string, int> how many of each kind went */
    public function run(): array
    {
        $sent = array_fill_keys(self::KINDS, 0);
        foreach (self::KINDS as $kind) {
            if ($this->settings->get("follow_ups.{$kind}")) {
                $sent[$kind] = $this->{str_replace('_', '', ucwords($kind, '_'))}();
            }
        }

        return $sent;
    }

    /** The confirmation link again: first after some hours, then some hours apart, a set number of times. */
    private function verifyEmail(): int
    {
        if (! $this->settings->get('security.email_verification')) {
            return 0;
        }
        $first = (int) $this->settings->get('follow_ups.verify_email_first_hours');
        $between = (int) $this->settings->get('follow_ups.verify_email_between_hours');
        $count = (int) $this->settings->get('follow_ups.verify_email_count');
        $sent = 0;

        User::query()->whereNull('email_verified_at')->where('created_at', '<=', now()->subHours($first))
            ->where('created_at', '>=', now()->subHours($first + $between * $count)->subDays(self::WINDOW_DAYS))
            ->chunkById(200, function (Collection $users) use (&$sent, $between, $count): void {
                foreach ($users as $user) {
                    $record = $this->record($user, 'verify_email', 'account');
                    if ($record->sent_count >= $count || ($record->last_sent_at && $record->last_sent_at->gt(now()->subHours($between)))) {
                        continue;
                    }
                    $user->sendEmailVerificationNotification();
                    $this->mark($record);
                    $sent++;
                }
            });

        return $sent;
    }

    /** Confirmed, signed up some days ago, and the guided start not finished. */
    private function onboarding(): int
    {
        $after = (int) $this->settings->get('follow_ups.onboarding_after_days');

        return $this->each(
            $this->confirmed()->whereBetween('created_at', [now()->subDays($after + self::WINDOW_DAYS), now()->subDays($after)])
                ->whereDoesntHave('onboardingState', fn (Builder $q) => $q->whereNotNull('completed_at')),
            'onboarding', fn () => 'account', fn (User $user) => [[], route('dashboard')],
        );
    }

    /** No sign-in for many days: once per stretch away (the subject is the day they were last seen). */
    private function inactive(): int
    {
        $after = (int) $this->settings->get('follow_ups.inactive_after_days');
        $sent = 0;
        SignInDevice::query()->selectRaw('user_id, max(last_seen_at) as last_seen')->groupBy('user_id')
            ->havingBetween('last_seen', [now()->subDays($after + self::WINDOW_DAYS), now()->subDays($after)])
            ->get()
            ->each(function (SignInDevice $row) use (&$sent): void {
                $user = User::query()->find($row->user_id);
                if ($user?->hasVerifiedEmail()) {
                    $sent += $this->send($user, 'inactive', 'seen:'.substr((string) $row->last_seen, 0, 10), [], route('dashboard'));
                }
            });

        return $sent;
    }

    /**
     * Sends a follow-up to each member the query finds, once per subject; $params returns the
     * notification's parameters and link, or null to skip that member.
     *
     * @param  Builder<User>  $users
     * @param  callable(User): string  $subject
     * @param  callable(User): (array{0: array<string, string>, 1: string}|null)  $params
     */
    private function each(Builder $users, string $kind, callable $subject, callable $params): int
    {
        $sent = 0;
        $users->chunkById(200, function (Collection $chunk) use (&$sent, $kind, $subject, $params): void {
            foreach ($chunk as $user) {
                if ($found = $params($user)) {
                    $sent += $this->send($user, $kind, $subject($user), $found[0], $found[1]);
                }
            }
        });

        return $sent;
    }

    /** @param  array<string, string>  $params */
    private function send(?User $user, string $kind, string $subject, array $params, string $url): int
    {
        if ($user === null) {
            return 0;
        }
        $record = $this->record($user, $kind, $subject);
        if ($record->sent_count > 0) {
            return 0;
        }
        $user->notify(new MemberNotification('follow_up_'.$kind, $params, $url));
        $this->mark($record);

        return 1;
    }

    private function record(User $user, string $kind, string $subject): MemberFollowUp
    {
        return MemberFollowUp::query()->firstOrNew(['user_id' => $user->id, 'kind' => $kind, 'subject' => $subject]);
    }

    private function mark(MemberFollowUp $record): void
    {
        $record->fill(['sent_count' => $record->sent_count + 1, 'last_sent_at' => now()])->save();
    }

    /** @return Builder<User> */
    private function confirmed(): Builder
    {
        return User::query()->whereNotNull('email_verified_at');
    }
}
