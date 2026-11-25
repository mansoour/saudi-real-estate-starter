<?php

namespace App\Onboarding;

use App\Billing\Entitlements;
use App\Extension\ExtensionPairingService;
use App\Models\Task;
use App\Models\User;

/**
 * The dashboard's "getting started" checklist: the first things a new member does, each
 * done or not, in order. Facts only; add or remove items here and in the Vue HomePage.
 */
class GettingStarted
{
    public function __construct(
        private readonly OnboardingService $onboarding,
        private readonly Entitlements $entitlements,
    ) {}

    /**
     * @return list<array{key: string, done: bool}>
     */
    public function for(User $user): array
    {
        $items = [
            'verify_email' => $user->hasVerifiedEmail(),
            'onboarding' => $this->onboarding->stateFor($user)->completed_at !== null,
            'first_task' => Task::query()->where('user_id', $user->id)->exists(),
            'two_factor' => $user->two_factor_confirmed_at !== null,
        ];

        if ($this->entitlements->allows($user, 'extension')) {
            $items['extension'] = $user->tokens()->where('name', ExtensionPairingService::TOKEN_NAME)->exists();
        }

        return array_map(fn (string $key, bool $done) => ['key' => $key, 'done' => $done], array_keys($items), $items);
    }
}
