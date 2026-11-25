<?php

namespace Database\Factories;

use App\Models\AiCall;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiCall>
 */
class AiCallFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'feature' => 'ai_basic',
            'user_id' => null,
            'operation' => 'json',
            'model' => 'gemini-flash-latest',
            'model_version' => 'gemini-2.5-flash',
            'status' => AiCall::OK,
            'error' => null,
            'input_tokens' => 1000,
            'output_tokens' => 200,
            'thinking_tokens' => 0,
            'tokens_estimated' => false,
            'searches' => 0,
            'cost_usd' => 0.0008,
            'duration_ms' => 1200,
            'created_at' => now(),
        ];
    }

    public function failed(string $error = 'http_429'): static
    {
        return $this->state(['status' => AiCall::FAILED, 'error' => $error, 'output_tokens' => 0, 'cost_usd' => 0, 'model_version' => null]);
    }
}
