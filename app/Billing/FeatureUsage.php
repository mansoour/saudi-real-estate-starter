<?php

namespace App\Billing;

use App\Exceptions\ApiException;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\UsageCredit;
use App\Models\UsagePack;
use App\Models\User;
use App\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Counts uses of metered features against the member's plan allowance: AI requests per plan
 * month (from the day the current plan started, or the account was created when no plan was
 * taken; each subject counts once a month), assistant answers per day, and counted features
 * (tasks) by how many exist.
 *
 * Extra uses a member bought (UsageCredit) are a balance: spent once the month's allowance is
 * used up, kept from month to month and lasting until the paid plan ends (carried on to a
 * renewal, upgrade or plan bought for later). Extra places for a counted feature raise its size while
 * they last. The free plan is a one-month trial: once the member's trial has ended, its
 * allowances are 0 until they choose a paid plan.
 * A feature can draw from another's allowance (FeatureCatalog::allowanceOf()).
 */
class FeatureUsage
{
    /** @var array<int, array{start: CarbonImmutable, end: CarbonImmutable}> */
    private array $cycles = [];

    /** @var array<int, array{start: CarbonImmutable|null, end: CarbonImmutable|null}> */
    private array $periods = [];

    public function __construct(private readonly Entitlements $entitlements) {}

    /**
     * The member's current plan month: from the current plan's start day (or the account's
     * creation) a month at a time, in business-timezone days. A plan that started on the 31st starts
     * again on the last day of shorter months. A new plan starts a new plan month.
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable}
     */
    public function cycle(User $user): array
    {
        return $this->cycles[$user->id] ??= (function () use ($user) {
            $zone = config('saas.business_timezone');
            $anchorAt = Subscription::query()->current()->where('user_id', $user->id)->latest('starts_at')->value('starts_at') ?? $user->created_at ?? now();
            $anchor = CarbonImmutable::parse($anchorAt)->timezone($zone);
            $now = CarbonImmutable::now($zone);

            if ($now->lt($anchor)) {
                return ['start' => $anchor, 'end' => $anchor->addMonthsNoOverflow(1)];
            }

            $months = (int) floor($anchor->diffInMonths($now, true));
            if ($anchor->addMonthsNoOverflow($months)->gt($now)) {
                $months--;
            }

            return ['start' => $anchor->addMonthsNoOverflow($months), 'end' => $anchor->addMonthsNoOverflow($months + 1)];
        })();
    }

    /**
     * The member's current plan period: from the current plan's start to its end. Without a
     * plan (the default free plan): since the last plan ended, else the whole life of the
     * account, with no end.
     *
     * @return array{start: CarbonImmutable|null, end: CarbonImmutable|null}
     */
    public function period(User $user): array
    {
        return $this->periods[$user->id] ??= (function () use ($user) {
            $current = Subscription::query()->current()->where('user_id', $user->id)->latest('starts_at')->first(['starts_at', 'ends_at']);
            if ($current) {
                return ['start' => CarbonImmutable::parse($current->starts_at), 'end' => $current->ends_at ? CarbonImmutable::parse($current->ends_at) : null];
            }
            $lastEnded = Subscription::query()->where('user_id', $user->id)->where('ends_at', '<=', now())->max('ends_at');

            return ['start' => $lastEnded ? CarbonImmutable::parse($lastEnded) : null, 'end' => null];
        })();
    }

    /** Forgets the plan month and period worked out for this member (their plan changed). */
    public function forget(User $user): void
    {
        unset($this->cycles[$user->id], $this->periods[$user->id]);
    }

    /**
     * When the feature's uses start again: the next plan month, or the end of the plan
     * period; null when they never do (the free plan without an end).
     */
    public function resetsAt(User $user, string $featureCode): ?CarbonImmutable
    {
        $code = FeatureCatalog::allowanceOf($featureCode);

        return match (FeatureCatalog::meter($code)) {
            'monthly' => $this->cycle($user)['end'],
            'daily' => $this->today()['end'],
            // A list size never starts again; extra places end with the plan period.
            'lifetime', 'count' => $this->period($user)['end'],
            default => null,
        };
    }

    /**
     * The member's trial: a paid plan's (with its name) while one runs, else on the free plan its
     * trial and whether it has ended; null on a paid plan.
     *
     * @return array{ends: CarbonImmutable|null, ended: bool, plan: string|null}|null
     */
    public function trial(User $user): ?array
    {
        $paid = Subscription::query()->current()->where('user_id', $user->id)->where('source', Subscription::TRIAL)->with('plan')->latest('starts_at')->first();
        if ($paid !== null) {
            return ['ends' => CarbonImmutable::parse($paid->ends_at), 'ended' => false, 'plan' => $paid->plan?->localized('name')];
        }
        if (! $this->entitlements->planFor($user)?->is_free) {
            return null;
        }

        return ['ends' => $user->trial_ends_at ? CarbonImmutable::parse($user->trial_ends_at) : null, 'ended' => $this->trialEnded($user), 'plan' => null];
    }

    /** New accounts start on the free plan's trial: the default plan is the free one and the trial has days. */
    public function newAccountsStartWithTrial(): bool
    {
        return (bool) Plan::query()->where('is_default', true)->value('is_free') && (int) app(SettingsService::class)->get('trials.free_days') > 0;
    }

    /**
     * The member's trial as clients show it: the day it ends (business time zone) and whether
     * it has ended. Null off the free plan.
     *
     * @return array{ends_on: string|null, ended: bool, plan: string|null}|null
     */
    public function trialSummary(User $user): ?array
    {
        $trial = $this->trial($user);

        return $trial ? ['ends_on' => $trial['ends']?->timezone(config('saas.business_timezone'))->format('Y-m-d'), 'ended' => $trial['ended'], 'plan' => $trial['plan']] : null;
    }

    /** On the free plan after its trial month: its allowances are used up. */
    public function trialEnded(User $user): bool
    {
        return (bool) $this->entitlements->planFor($user)?->is_free && $user->trial_ends_at !== null && $user->trial_ends_at->isPast();
    }

    /**
     * Everything the member may use this month, as clients show it: the plan's allowance plus
     * the extra uses they have (left, and spent this month); for the list, its size with any
     * extra places. Null when unlimited (or not included; check allows() first).
     */
    public function limit(User $user, string $featureCode): ?int
    {
        $code = FeatureCatalog::allowanceOf($featureCode);
        $allowance = $this->allowance($user, $code);
        if ($allowance === null) {
            return null;
        }

        return FeatureCatalog::meter($code) === 'count'
            ? $allowance + $this->extra($user, $code)
            : $allowance + $this->extra($user, $code) + $this->uses($user, $code)->whereNotNull('usage_credit_id')->count();
    }

    /** Extra uses left in the member's balance (for the list: extra places it has). */
    public function extra(User $user, string $featureCode): int
    {
        $code = FeatureCatalog::allowanceOf($featureCode);

        return (int) $this->credits($user, $code)->sum(FeatureCatalog::meter($code) === 'count' ? DB::raw('amount') : DB::raw('amount - used'));
    }

    /** When the member's extra uses (or places) of a feature end: with their paid plan. */
    public function extraUntil(User $user, string $featureCode): ?CarbonImmutable
    {
        $until = $this->credits($user, FeatureCatalog::allowanceOf($featureCode))->min('expires_at');

        return $until ? CarbonImmutable::parse($until) : null;
    }

    /**
     * Whether extra uses are for this member: on a paid plan that limits at least one feature
     * (not the free plan, nor a plan where everything is unlimited).
     */
    public function buysExtra(User $user): bool
    {
        $plan = $this->entitlements->planFor($user);

        return $plan !== null && ! $plan->is_free && ($this->trial($user)['plan'] ?? null) === null
            && collect(FeatureCatalog::packable())->contains(fn (string $code) => $this->entitlements->allows($user, $code) && $this->entitlements->allowance($user, $code) !== null);
    }

    /** Whether nothing on the member's (paid) plan is limited: nothing can run out. */
    public function unlimited(User $user): bool
    {
        $plan = $this->entitlements->planFor($user);

        return $plan !== null && ! $plan->is_free && ! $this->buysExtra($user);
    }

    /**
     * Extra-use packs on sale for this member: on a paid plan, for the features it limits.
     *
     * @return Collection<int, UsagePack>
     */
    public function packsFor(User $user): Collection
    {
        $plan = $this->entitlements->planFor($user);
        if ($plan === null || $plan->is_free) {
            return new Collection;
        }

        return UsagePack::query()->active()->get()
            ->filter(fn (UsagePack $pack) => $this->entitlements->allows($user, $pack->feature_code) && $this->entitlements->allowance($user, $pack->feature_code) !== null)
            ->values();
    }

    /**
     * Uses counted so far this month (from the allowance and from the extra balance); for
     * the list, how many it holds.
     */
    public function used(User $user, string $featureCode): int
    {
        $code = FeatureCatalog::allowanceOf($featureCode);
        if (FeatureCatalog::meter($code) === 'count') {
            $model = FeatureCatalog::countedModel($code);

            return $model ? $model::query()->where('user_id', $user->id)->count() : 0;
        }

        // A subject is recorded once (record() skips one already counted), so rows are uses.
        return $this->uses($user, $code)->count();
    }

    /**
     * Uses left: null when unlimited, 0 when the feature is not available at all.
     */
    public function remaining(User $user, string $featureCode): ?int
    {
        if (! $this->entitlements->allows($user, $featureCode)) {
            return 0;
        }

        $code = FeatureCatalog::allowanceOf($featureCode);
        $allowance = $this->allowance($user, $code);
        if ($allowance === null) {
            return null;
        }
        if (FeatureCatalog::meter($code) === 'count') {
            return max(0, $allowance + $this->extra($user, $code) - $this->used($user, $code));
        }

        return max(0, $allowance - $this->uses($user, $code)->whereNull('usage_credit_id')->count()) + $this->extra($user, $code);
    }

    /**
     * Whether the member may use the feature now; something already counted (an
     * subject counted before) can always be used again.
     */
    public function canUse(User $user, string $featureCode, ?Model $subject = null): bool
    {
        if (! $this->entitlements->allows($user, $featureCode)) {
            return false;
        }

        if ($subject && $this->counted($user, $featureCode, $subject)) {
            return true;
        }

        $remaining = $this->remaining($user, $featureCode);

        return $remaining === null || $remaining > 0;
    }

    /**
     * Records a use, or refuses with `feature_unavailable` / `plan_limit_reached`.
     */
    public function record(User $user, string $featureCode, ?Model $subject = null): void
    {
        if (! $this->entitlements->allows($user, $featureCode)) {
            throw new ApiException('feature_unavailable', 403, ['feature' => $featureCode]);
        }

        $code = FeatureCatalog::allowanceOf($featureCode);

        DB::transaction(function () use ($user, $featureCode, $code, $subject) {
            // One use at a time per member: requests sent together cannot all take the last use.
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            if ($subject && $this->counted($user, $featureCode, $subject)) {
                return;
            }

            if (! $this->canUse($user, $featureCode, $subject)) {
                throw new ApiException('plan_limit_reached', 403, $this->limitParams($user, $code));
            }

            // The month's allowance first; then the extra balance, the pack ending soonest first.
            $allowance = $this->allowance($user, $code);
            $credit = null;
            if ($allowance !== null && $this->uses($user, $code)->whereNull('usage_credit_id')->count() >= $allowance) {
                $credit = $this->credits($user, $code)->whereColumn('used', '<', 'amount')->orderBy('expires_at')->orderBy('id')->lockForUpdate()->first()
                    ?? throw new ApiException('plan_limit_reached', 403, $this->limitParams($user, $code));
                $credit->increment('used');
            }

            DB::table('feature_usages')->insert([
                'user_id' => $user->id,
                'feature_code' => $code,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'period' => FeatureCatalog::meter($code) === 'monthly' ? now()->format('Y-m') : null,
                'usage_credit_id' => $credit?->id,
                'created_at' => now(),
            ]);
        });
    }

    /**
     * Metered features this member has, with what is used and the limit (null: none).
     *
     * @return array<string, array{used: int, limit: int|null}>
     */
    public function summary(User $user): array
    {
        $summary = [];
        foreach (array_keys(FeatureCatalog::FEATURES) as $code) {
            if (in_array(FeatureCatalog::meter($code), ['lifetime', 'monthly'], true) && $this->entitlements->allows($user, $code)) {
                $summary[$code] = ['used' => $this->used($user, $code), 'limit' => $this->limit($user, $code)];
            }
        }

        return $summary;
    }

    /**
     * Whether this subject (e.g. a task) already counts against the allowance.
     */
    public function counted(User $user, string $featureCode, Model $subject): bool
    {
        return $this->uses($user, FeatureCatalog::allowanceOf($featureCode))
            ->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->exists();
    }

    /**
     * What a plan_limit_reached error tells the client: the limit, the feature and, when the
     * uses start again, the day (Y-m-d, business timezone); or that the free trial has ended.
     *
     * @return array{limit: int, feature: string, resets_on?: string, trial_ended?: bool}
     */
    public function limitParams(User $user, string $featureCode): array
    {
        $code = FeatureCatalog::allowanceOf($featureCode);
        if ($this->trialEnded($user)) {
            return ['limit' => (int) $this->limit($user, $code), 'feature' => $code, 'trial_ended' => true];
        }
        $resets = $this->resetsAt($user, $code);

        return ['limit' => (int) $this->limit($user, $code), 'feature' => $code]
            + ($resets ? ['resets_on' => $resets->timezone(config('saas.business_timezone'))->toDateString()] : []);
    }

    /** The plan's own allowance: null when unlimited; 0 once the free trial has ended. */
    private function allowance(User $user, string $code): ?int
    {
        $allowance = $this->entitlements->allowance($user, $code);

        return $allowance !== null && FeatureCatalog::meter($code) !== 'count' && $this->trialEnded($user) ? 0 : $allowance;
    }

    /**
     * The member's extra uses (or places) of a feature that have not ended.
     *
     * @return EloquentBuilder<UsageCredit>
     */
    private function credits(User $user, string $code): EloquentBuilder
    {
        return UsageCredit::query()->where('user_id', $user->id)->where('feature_code', $code)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    private function uses(User $user, string $code): Builder
    {
        $window = $this->window($user, $code);

        return DB::table('feature_usages')->where('user_id', $user->id)->where('feature_code', $code)
            ->when($window['start'], fn ($q, $start) => $q->where('created_at', '>=', $start->utc()))
            ->when($window['end'], fn ($q, $end) => $q->where('created_at', '<', $end->utc()));
    }

    /**
     * The time uses are counted in: the plan month for monthly features, the day for daily
     * ones; for the others, the current plan period from its start.
     *
     * @return array{start: CarbonImmutable|null, end: CarbonImmutable|null}
     */
    private function window(User $user, string $code): array
    {
        return match (FeatureCatalog::meter($code)) {
            'monthly' => $this->cycle($user),
            'daily' => $this->today(),
            default => ['start' => $this->period($user)['start'], 'end' => null],
        };
    }

    /**
     * Today in the business timezone, for features counted per day.
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable}
     */
    private function today(): array
    {
        $start = CarbonImmutable::now(config('saas.business_timezone'))->startOfDay();

        return ['start' => $start, 'end' => $start->addDay()];
    }
}
