<?php

namespace Database\Factories;

use App\Models\UsagePack;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Extra-use packs (test data): 10 autofilled applications for SAR 29 by default.
 *
 * @extends Factory<UsagePack>
 */
class UsagePackFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['feature_code' => 'ai_writing', 'amount' => 10, 'discount_percent' => 0, 'price' => 29, 'currency' => 'SAR', 'is_active' => true, 'sort_order' => 0];
    }
}
