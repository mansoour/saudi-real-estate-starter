<?php

namespace App\Billing;

use App\Models\Feature;
use App\Models\User;

/**
 * What a member may use: every feature switched on (Admin → Features), each with one
 * allowance for every member (null: unlimited). The only place the application asks about
 * features and allowances.
 */
class Entitlements
{
    /** @var array<string, array{enabled: bool, allowance: int|null}>|null code => switch and allowance */
    private ?array $features = null;

    /**
     * Whether a feature is switched on for everyone. Core features always are; a catalog
     * feature without a row yet counts as on, an unknown code as off.
     */
    public function enabled(string $featureCode): bool
    {
        if (FeatureCatalog::isCore($featureCode)) {
            return true;
        }

        return $this->features()[$featureCode]['enabled'] ?? FeatureCatalog::has($featureCode);
    }

    /** Whether the member (or a visitor) may use a feature: it is switched on. */
    public function allows(?User $user, string $featureCode): bool
    {
        return $this->enabled($featureCode);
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

    /** A feature's allowance for each member: null when unlimited (check allows() first). */
    public function allowance(User $user, string $featureCode): ?int
    {
        return $this->features()[$featureCode]['allowance'] ?? null;
    }

    public function forget(?User $user = null): void
    {
        $this->features = null;
    }

    /** @return array<string, array{enabled: bool, allowance: int|null}> */
    private function features(): array
    {
        return $this->features ??= Feature::query()->get(['code', 'is_enabled', 'allowance'])
            ->mapWithKeys(fn (Feature $feature) => [$feature->code => [
                'enabled' => (bool) $feature->is_enabled,
                'allowance' => $feature->allowance === null ? null : (int) $feature->allowance,
            ]])->all();
    }
}
