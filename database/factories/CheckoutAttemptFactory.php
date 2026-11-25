<?php

namespace Database\Factories;

use App\Models\CheckoutAttempt;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CheckoutAttempt>
 */
class CheckoutAttemptFactory extends Factory
{
    /**
     * A member who opened checkout for Plus three hours ago and left.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'token' => Str::random(32),
            'user_id' => User::factory(),
            'plan_id' => fn () => Plan::query()->where('code', 'pro')->value('id'),
            'period' => 'month',
            'entry' => 'pricing',
            'stage' => 'checkout',
            'events' => [],
            'started_at' => now()->subHours(3),
            'last_seen_at' => now()->subHours(3),
            'locale' => 'ar',
        ];
    }

    /** A visitor who is not signed in. */
    public function visitor(): static
    {
        return $this->state(fn () => ['user_id' => null, 'visitor_uuid' => (string) Str::uuid()]);
    }
}
