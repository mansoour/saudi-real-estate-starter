<?php

namespace App\Billing;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Settings\SettingsService;
use Illuminate\Support\Facades\DB;

/**
 * Free trials. Two kinds, both set by staff:
 *
 * - The free plan's trial (Admin → Settings → Trials): a new account may use the free plan's
 *   allowances for that many days from sign-up; 0 means they never run out.
 * - A paid plan's trial (Admin → Plans, "Free trial (days)" on each plan): a member starts it
 *   from the plan's card and has that plan, without paying, for its days. It is a subscription
 *   with the source "trial"; when it ends the member is back on the default plan. Paying for a
 *   plan during a trial ends the trial at once (no days carried). Each account gets one trial,
 *   or one per plan, as set in Admin → Settings → Trials.
 */
final class Trials
{
    public const POLICIES = ['once', 'each_plan'];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly Entitlements $entitlements,
        private readonly FeatureUsage $usage,
        private readonly AuditLogger $audit,
    ) {}

    /** Days of the free plan's trial for a new account; 0 when its allowances never run out. */
    public function freeDays(): int
    {
        return max(0, (int) $this->settings->get('trials.free_days'));
    }

    /** Whether the plan offers a trial at all: a paid plan on sale and shown, with trial days set. */
    public function offers(Plan $plan): bool
    {
        return ! $plan->is_free && $plan->on_sale && $plan->is_public && (int) $plan->trial_days > 0;
    }

    /** Whether this member may start the plan's trial now (a visitor sees it as on offer). */
    public function canStart(?User $user, Plan $plan): bool
    {
        if (! $this->offers($plan)) {
            return false;
        }
        if ($user === null) {
            return true;
        }

        // Not while on a paid plan or another trial.
        if (Subscription::query()->current()->where('user_id', $user->id)->where(fn ($q) => $q->where('source', Subscription::TRIAL)->orWhereHas('plan', fn ($p) => $p->where('is_free', false)))->exists()) {
            return false;
        }

        $used = Subscription::query()->where('user_id', $user->id)->where('source', Subscription::TRIAL)
            ->when($this->settings->get('trials.plan_trials') === 'each_plan', fn ($q) => $q->where('plan_id', $plan->id));

        return $used->doesntExist();
    }

    /** Starts the plan's trial: the member has the plan until it ends. */
    public function start(User $user, Plan $plan): Subscription
    {
        $subscription = DB::transaction(function () use ($user, $plan): Subscription {
            // A free plan given by staff steps aside for the trial.
            Subscription::query()->current()->where('user_id', $user->id)->update(['ends_at' => now()]);

            return Subscription::query()->create([
                'user_id' => $user->id, 'plan_id' => $plan->id, 'status' => Subscription::ACTIVE, 'source' => Subscription::TRIAL,
                'starts_at' => now(), 'ends_at' => now()->addDays((int) $plan->trial_days),
            ]);
        });

        $this->entitlements->forget($user);
        $this->usage->forget($user);
        $this->audit->record('billing.trial_started', $subscription, ['plan' => $plan->code, 'days' => (int) $plan->trial_days], actor: $user);

        return $subscription;
    }

    /** The member's running trial of a paid plan, if any. */
    public function current(User $user): ?Subscription
    {
        return Subscription::query()->current()->where('user_id', $user->id)->where('source', Subscription::TRIAL)->with('plan')->latest('starts_at')->first();
    }
}
