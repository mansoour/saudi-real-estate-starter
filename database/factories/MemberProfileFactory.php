<?php

namespace Database\Factories;

use App\Models\MemberProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MemberProfile>
 */
class MemberProfileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'username' => 'fixture_'.fake()->unique()->numberBetween(1000, 999999),
            'display_name' => 'Fixture Member',
            'bio' => 'Fixture bio.',
            'headline' => fake()->jobTitle(),
            'visibility' => 'members',
        ];
    }
}
