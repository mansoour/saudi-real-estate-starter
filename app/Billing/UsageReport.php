<?php

namespace App\Billing;

use App\Models\Feature;
use App\Models\User;

/**
 * What a member has used of their plan: each limited feature with what is used, the limit
 * (with any extra uses bought) and when it starts again. Features not on the plan are listed
 * as such. Shown on the usage page and in the extension.
 */
class UsageReport
{
    public function __construct(private Entitlements $entitlements, private FeatureUsage $usage) {}

    /**
     * @return list<array{code: string, name: string, meter: string, included: bool, used: int, limit: int|null, extra: int, extra_until: string|null, resets_on: string|null, percent: int|null}>
     */
    public function rows(User $member): array
    {
        $names = Feature::query()->get()->keyBy('code');
        $rows = [];

        foreach (FeatureCatalog::FEATURES as $code => $definition) {
            $meter = FeatureCatalog::meter($code);
            if ($meter === null || FeatureCatalog::allowanceOf($code) !== $code) {
                continue; // not limited, or counted under another feature
            }

            $included = $this->entitlements->allows($member, $code);
            $used = $included ? $this->usage->used($member, $code) : 0;
            $limit = $included ? $this->usage->limit($member, $code) : null;

            $rows[] = [
                'code' => $code,
                'name' => $names[$code]?->localized('name') ?? $code,
                'meter' => $meter,
                'included' => $included,
                'used' => $used,
                'limit' => $limit,
                // Extra uses bought for this period (already in the limit), and when the uses start again.
                'extra' => $included ? $this->usage->extra($member, $code) : 0,
                'extra_until' => $included ? $this->usage->extraUntil($member, $code)?->timezone(config('saas.business_timezone'))->toDateString() : null,
                // A list size never starts again.
                'resets_on' => $included && $limit !== null && $meter !== 'count' ? $this->usage->resetsAt($member, $code)?->timezone(config('saas.business_timezone'))->toDateString() : null,
                'percent' => $included && $limit ? min(100, (int) round($used / max(1, $limit) * 100)) : null,
            ];
        }

        return $rows;
    }
}
