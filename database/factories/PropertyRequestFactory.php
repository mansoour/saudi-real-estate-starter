<?php

namespace Database\Factories;

use App\Models\PropertyRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyRequest>
 */
class PropertyRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => 'wanted',
            'status' => 'new',
            'name' => 'Fixture Visitor',
            'phone' => '+966500000001',
            'email' => 'visitor@example.test',
            'message' => 'A fictional request for tests.',
            'details' => ['purpose' => 'sale', 'type' => 'villa', 'city' => 'riyadh'],
            'locale' => 'en',
        ];
    }
}
