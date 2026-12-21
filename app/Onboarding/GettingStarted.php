<?php

namespace App\Onboarding;

use App\Models\User;

/**
 * The "getting started" checklist (the Telegram app's menu): the first things a new member
 * does, each done or not, in order. Facts only.
 */
class GettingStarted
{
    /**
     * @return list<array{key: string, done: bool}>
     */
    public function for(User $user): array
    {
        $items = [
            'verify_email' => $user->hasVerifiedEmail(),
            'phone' => filled($user->phone),
            'two_factor' => $user->two_factor_confirmed_at !== null,
        ];

        return array_map(fn (string $key, bool $done) => ['key' => $key, 'done' => $done], array_keys($items), $items);
    }
}
