<?php

namespace Database\Factories;

use App\Models\BlogIdea;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BlogIdea>
 */
class BlogIdeaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => 'custom',
            'label' => 'Fixture article idea '.fake()->unique()->numberBetween(1, 99999),
            'status' => 'idea',
        ];
    }
}
