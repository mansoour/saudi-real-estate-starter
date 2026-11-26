<?php

namespace Database\Factories;

use App\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fictional saved addresses for tests and demos.
 *
 * @extends Factory<CustomerAddress>
 */
class CustomerAddressFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'label' => 'Home',
            'name' => 'Fictional Customer',
            'phone' => '+966500000001',
            'country' => 'SA',
            'city' => 'Riyadh',
            'district' => 'Fictional District',
            'street' => fake()->numberBetween(1, 99).' Fictional Street',
            'building' => (string) fake()->numberBetween(1, 900),
            'postal_code' => '12345',
            'notes' => null,
            'is_default' => false,
        ];
    }

    public function default(): static
    {
        return $this->state(fn () => ['is_default' => true]);
    }
}
