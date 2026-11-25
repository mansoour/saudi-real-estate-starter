<?php

namespace Database\Factories;

use App\Models\CancellationRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Members' requests to cancel their plan (test data), open by default.
 *
 * @extends Factory<CancellationRequest>
 */
class CancellationRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'reason' => 'not_needed', 'details' => 'Fixture reason text.', 'status' => CancellationRequest::OPEN];
    }
}
