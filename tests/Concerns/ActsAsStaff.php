<?php

namespace Tests\Concerns;

use App\Http\Middleware\EnsureAdminTwoFactor;
use App\Models\User;
use App\Security\Totp;

/**
 * Staff test accounts with two-factor sign-in already set up and passed for the session.
 */
trait ActsAsStaff
{
    protected const STAFF_TOTP_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    protected function staff(string $role = 'owner', array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole($role);
        $user->forceFill([
            'two_factor_secret' => self::STAFF_TOTP_SECRET,
            'two_factor_recovery_codes' => [],
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user;
    }

    protected function actingAsStaff(User $user): static
    {
        return $this->actingAs($user)->withSession([EnsureAdminTwoFactor::SESSION_KEY => $user->getKey()]);
    }

    protected function currentStaffCode(): string
    {
        $totp = new Totp;

        return $totp->codeAt(self::STAFF_TOTP_SECRET, $totp->timeStep());
    }
}
