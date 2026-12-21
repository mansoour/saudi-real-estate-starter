<?php

namespace App\Billing;

use App\Exceptions\ApiException;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Counts uses of metered features against their allowance (Admin → Features): AI requests
 * per calendar month (business timezone; each subject counts once a month), assistant
 * answers per day, and counted features (tasks) by how many exist.
 */
class FeatureUsage
{
    public function __construct(private readonly Entitlements $entitlements) {}

    /**
     * The current month in the business timezone: monthly allowances start again on the 1st.
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable}
     */
    public function cycle(User $user): array
    {
        $start = CarbonImmutable::now(config('saas.business_timezone'))->startOfMonth();

        return ['start' => $start, 'end' => $start->addMonthNoOverflow()];
    }

    /** Forgets the allowances read so far (staff changed them). */
    public function forget(User $user): void
    {
        $this->entitlements->forget($user);
    }

    /** When the feature's uses start again: the next month or day; null when they never do. */
    public function resetsAt(User $user, string $featureCode): ?CarbonImmutable
    {
        return match (FeatureCatalog::meter(FeatureCatalog::allowanceOf($featureCode))) {
            'monthly' => $this->cycle($user)['end'],
            'daily' => $this->today()['end'],
            default => null,
        };
    }

    /** The allowance: null when unlimited (or not included; check allows() first). */
    public function limit(User $user, string $featureCode): ?int
    {
        return $this->entitlements->allowance($user, FeatureCatalog::allowanceOf($featureCode));
    }

    /** Uses counted so far this month (or today); for a counted feature, how many it holds. */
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

    /** Uses left: null when unlimited, 0 when the feature is not available at all. */
    public function remaining(User $user, string $featureCode): ?int
    {
        if (! $this->entitlements->allows($user, $featureCode)) {
            return 0;
        }

        $limit = $this->limit($user, $featureCode);

        return $limit === null ? null : max(0, $limit - $this->used($user, $featureCode));
    }

    /**
     * Whether the member may use the feature now; something already counted (a subject
     * counted before) can always be used again.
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

    /** Records a use, or refuses with `feature_unavailable` / `limit_reached`. */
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
                throw new ApiException('limit_reached', 403, $this->limitParams($user, $code));
            }

            DB::table('feature_usages')->insert([
                'user_id' => $user->id,
                'feature_code' => $code,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'period' => FeatureCatalog::meter($code) === 'monthly' ? now()->format('Y-m') : null,
                'created_at' => now(),
            ]);
        });
    }

    /**
     * Monthly features this member has, with what is used and the limit (null: none).
     *
     * @return array<string, array{used: int, limit: int|null}>
     */
    public function summary(User $user): array
    {
        $summary = [];
        foreach (array_keys(FeatureCatalog::FEATURES) as $code) {
            if (FeatureCatalog::meter($code) === 'monthly' && $this->entitlements->allows($user, $code)) {
                $summary[$code] = ['used' => $this->used($user, $code), 'limit' => $this->limit($user, $code)];
            }
        }

        return $summary;
    }

    /** Whether this subject (e.g. a task) already counts against the allowance. */
    public function counted(User $user, string $featureCode, Model $subject): bool
    {
        return $this->uses($user, FeatureCatalog::allowanceOf($featureCode))
            ->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->exists();
    }

    /**
     * What a limit_reached error tells the client: the limit, the feature and, when the uses
     * start again, the day (Y-m-d, business timezone).
     *
     * @return array{limit: int, feature: string, resets_on?: string}
     */
    public function limitParams(User $user, string $featureCode): array
    {
        $code = FeatureCatalog::allowanceOf($featureCode);
        $resets = $this->resetsAt($user, $code);

        return ['limit' => (int) $this->limit($user, $code), 'feature' => $code]
            + ($resets ? ['resets_on' => $resets->timezone(config('saas.business_timezone'))->toDateString()] : []);
    }

    private function uses(User $user, string $code): Builder
    {
        $window = match (FeatureCatalog::meter($code)) {
            'monthly' => $this->cycle($user),
            'daily' => $this->today(),
            default => ['start' => null, 'end' => null],
        };

        return DB::table('feature_usages')->where('user_id', $user->id)->where('feature_code', $code)
            ->when($window['start'], fn ($q, $start) => $q->where('created_at', '>=', $start->utc()))
            ->when($window['end'], fn ($q, $end) => $q->where('created_at', '<', $end->utc()));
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
