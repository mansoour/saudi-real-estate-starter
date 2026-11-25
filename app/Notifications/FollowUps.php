<?php

namespace App\Notifications;

use App\Billing\Entitlements;
use App\Models\MemberFollowUp;
use App\Models\Plan;
use App\Models\SignInDevice;
use App\Models\Subscription;
use App\Models\User;
use App\Settings\SettingsService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Follow-up emails, so no one who started is lost (Admin → Settings → Follow-ups). Each kind
 * can be switched off and timed; each is sent once per occasion (MemberFollowUp keeps what
 * went). Reminders of an unpaid checkout are set in Billing → Abandoned checkouts.
 *
 *   verify_email   signed up, email not confirmed: the confirmation link again, a few times
 *   onboarding     confirmed, but the guided start not finished some days after sign-up
 *   trial_ending   the free plan's trial, or a paid plan's trial, ends within some days
 *   trial_ended    a trial ended some days ago and no paid plan was chosen
 *   plan_ended     a paid plan ended some days ago without a renewal (a win-back)
 *   inactive       no sign-in for many days (once per stretch away)
 *
 * Members may switch each one off in their notification settings, like any other email,
 * except the confirmation link. Only confirmed addresses get anything else.
 */
final class FollowUps
{
    public const KINDS = ['verify_email', 'onboarding', 'trial_ending', 'trial_ended', 'plan_ended', 'inactive'];

    /** How far back a past occasion is still followed up (so switching one on never mails years of history). */
    private const WINDOW_DAYS = 7;

    public function __construct(private readonly SettingsService $settings, private readonly Entitlements $entitlements) {}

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

    /** The free plan's trial or a paid plan's trial ends within some days. */
    private function trialEnding(): int
    {
        $days = (int) $this->settings->get('follow_ups.trial_ending_days');
        $sent = $this->each(
            $this->confirmed()->whereBetween('trial_ends_at', [now(), now()->addDays($days)]),
            'trial_ending', fn () => 'free', fn (User $user) => $this->onFreePlan($user) ? [['date' => $this->date($user->trial_ends_at, $user), 'plan' => ''], route('pricing')] : null,
        );

        foreach ($this->trials()->whereBetween('ends_at', [now(), now()->addDays($days)])->get() as $trial) {
            $sent += $this->send($trial->user, 'trial_ending', 'trial:'.$trial->id, ['date' => $this->date($trial->ends_at, $trial->user), 'plan' => $this->planName($trial->plan, $trial->user)], route('billing.checkout', $trial->plan));
        }

        return $sent;
    }

    /** A trial ended some days ago and no paid plan was chosen. */
    private function trialEnded(): int
    {
        $after = (int) $this->settings->get('follow_ups.trial_ended_after_days');
        $window = [now()->subDays($after + self::WINDOW_DAYS), now()->subDays($after)];
        $sent = $this->each(
            $this->confirmed()->whereBetween('trial_ends_at', $window),
            'trial_ended', fn () => 'free', fn (User $user) => $this->onFreePlan($user) ? [['plan' => ''], route('pricing')] : null,
        );

        foreach ($this->trials()->where('status', Subscription::ACTIVE)->whereBetween('ends_at', $window)->get() as $trial) {
            if ($trial->user && $this->onFreePlan($trial->user)) {
                $sent += $this->send($trial->user, 'trial_ended', 'trial:'.$trial->id, ['plan' => $this->planName($trial->plan, $trial->user)], route('billing.checkout', $trial->plan));
            }
        }

        return $sent;
    }

    /** A paid plan ended some days ago, not renewed: back to the plans. */
    private function planEnded(): int
    {
        $after = (int) $this->settings->get('follow_ups.plan_ended_after_days');
        $sent = 0;
        Subscription::query()->paid()->with(['user', 'plan'])->where('status', Subscription::ACTIVE)
            ->whereHas('plan', fn (Builder $q) => $q->where('is_free', false))
            ->whereBetween('ends_at', [now()->subDays($after + self::WINDOW_DAYS), now()->subDays($after)])
            ->get()
            ->each(function (Subscription $subscription) use (&$sent): void {
                if ($subscription->user?->hasVerifiedEmail() && $this->onFreePlan($subscription->user)) {
                    $sent += $this->send($subscription->user, 'plan_ended', 'subscription:'.$subscription->id, ['plan' => $this->planName($subscription->plan, $subscription->user)], route('pricing'));
                }
            });

        return $sent;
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

    /** @return Builder<Subscription> */
    private function trials(): Builder
    {
        return Subscription::query()->where('source', Subscription::TRIAL)->with(['user', 'plan'])
            ->whereHas('user', fn (Builder $q) => $q->whereNotNull('email_verified_at'));
    }

    private function onFreePlan(User $user): bool
    {
        $this->entitlements->forget($user);

        return (bool) $this->entitlements->planFor($user)?->is_free;
    }

    private function date(CarbonInterface $date, User $user): string
    {
        return $date->timezone(config('saas.business_timezone'))->locale((string) $user->preferredLocale())->translatedFormat('j F Y');
    }

    private function planName(?Plan $plan, User $user): string
    {
        return (string) $plan?->localized('name', $user->preferredLocale());
    }
}
