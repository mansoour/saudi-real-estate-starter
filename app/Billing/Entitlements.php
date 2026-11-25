<?php

namespace App\Billing;

use App\Models\Feature;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;

/**
 * What a member may use: the plan of their current subscription, else the default plan,
 * and only features switched on (Admin → Plans). The only place the application asks
 * about plans, features and allowances.
 */
class Entitlements
{
    /** @var array<int, Plan|null> */
    private array $plans = [];

    /** @var array<string, bool>|null code => switched on */
    private ?array $switches = null;

    public function planFor(User $user): ?Plan
    {
        if (! array_key_exists($user->id, $this->plans)) {
            $subscription = Subscription::query()->current()->where('user_id', $user->id)->with('plan.features')->latest('starts_at')->first();
            $this->plans[$user->id] = $subscription?->plan ?? Plan::query()->with('features')->where('is_default', true)->first();
        }

        return $this->plans[$user->id];
    }

    /**
     * Whether a feature is switched on for everyone. Core features always are; a catalog
     * feature without a row yet counts as on, an unknown code as off.
     */
    public function enabled(string $featureCode): bool
    {
        if (FeatureCatalog::isCore($featureCode)) {
            return true;
        }

        $this->switches ??= Feature::query()->pluck('is_enabled', 'code')->map(fn ($on) => (bool) $on)->all();

        return $this->switches[$featureCode] ?? FeatureCatalog::has($featureCode);
    }

    /**
     * Whether the member may use a feature: switched on, and included in their plan. With
     * no plan at all (none set as default), nothing is limited by plan.
     */
    public function allows(?User $user, string $featureCode): bool
    {
        if (! $this->enabled($featureCode)) {
            return false;
        }

        if ($user === null || FeatureCatalog::isCore($featureCode)) {
            return true;
        }

        $plan = $this->planFor($user);

        return $plan === null || $plan->features->contains('code', $featureCode);
    }

    /**
     * Every catalog feature and whether this member (or a visitor) may use it, for clients.
     *
     * @return array<string, bool>
     */
    public function summary(?User $user): array
    {
        $summary = [];
        foreach (array_keys(FeatureCatalog::FEATURES) as $code) {
            $summary[$code] = $this->allows($user, $code);
        }

        return $summary;
    }

    /**
     * The allowance of a feature on the member's plan: null when unlimited or not included
     * (check allows() first).
     */
    public function allowance(User $user, string $featureCode): ?int
    {
        $feature = $this->planFor($user)?->features->firstWhere('code', $featureCode);

        return $feature?->pivot->allowance === null ? null : (int) $feature->pivot->allowance;
    }

    public function forget(User $user): void
    {
        unset($this->plans[$user->id]);
        $this->switches = null;
    }
}
