<?php

namespace Database\Factories;

use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fictional orders for tests (a paid one by default, with no items: add them with the order's items()).
 *
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'locale' => 'en',
            'status' => Order::PROCESSING,
            'payment_status' => 'paid',
            'payment_method' => 'online',
            'customer_name' => 'Fictional Customer',
            'customer_email' => 'customer@example.test',
            'customer_phone' => '+966500000001',
            'subtotal' => 100,
            'total' => 100,
            'currency' => 'SAR',
            'paid_at' => now(),
        ];
    }
}
