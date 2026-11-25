<?php

namespace Database\Factories;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'plan_id' => fn () => Plan::query()->where('code', 'pro')->value('id'),
            'provider' => 'tuwaiqpay',
            'period' => 'month',
            'amount' => 29,
            'currency' => 'SAR',
            'status' => Payment::PENDING,
            'transaction_id' => Str::lower(Str::random(32)),
            'merchant_transaction_id' => 'TEST_'.Str::random(12),
            'bill_id' => (string) fake()->numberBetween(100000, 999999),
            'payment_link' => 'https://uat-payment.tuwaiqpay.com.sa/pay/'.Str::random(8),
            'customer_mobile' => '+966500000000',
            'expires_at' => now()->addDay(),
        ];
    }

    public function paid(): static
    {
        return $this->state(fn () => ['status' => Payment::PAID, 'provider_status' => 'SETTLED', 'payment_method' => 'MADA', 'paid_at' => now()]);
    }
}
