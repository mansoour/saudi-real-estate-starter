<?php

namespace App\Listeners;

use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Verified;

/**
 * Orders placed as a guest join the account of the same email once that email is proven
 * (verified, or signing in with it verified), so they show under Orders and Downloads.
 */
class ClaimGuestOrders
{
    public function handleVerified(Verified $event): void
    {
        $this->claim($event->user);
    }

    public function handleLogin(Login $event): void
    {
        $this->claim($event->user);
    }

    private function claim(mixed $user): void
    {
        if (! $user instanceof User || ! $user->hasVerifiedEmail()) {
            return;
        }
        Order::query()->whereNull('user_id')->where('customer_email', mb_strtolower((string) $user->email))->update(['user_id' => $user->id]);
    }
}
