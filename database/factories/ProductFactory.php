<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Fictional products for tests and demos.
 *
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->words(2, true));

        return [
            'type' => Product::PHYSICAL,
            'status' => 'active',
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'name' => ['en' => $name, 'ar' => 'منتج '.$name],
            'summary' => ['en' => 'A fictional product for the demo store.', 'ar' => 'منتج خيالي للمتجر التجريبي.'],
            'price' => 100,
            'track_stock' => true,
            'stock' => 10,
            'weight_grams' => 500,
            'is_taxable' => true,
            'published_at' => now()->subDay(),
        ];
    }

    /** Delivered online once paid: by $mode (download, keys, text or manual). */
    public function digital(string $mode = 'text'): static
    {
        return $this->state(fn () => [
            'type' => Product::DIGITAL,
            'delivery_mode' => $mode,
            'delivery_text' => $mode === 'text' ? ['en' => 'Your access link: https://example.test/access', 'ar' => 'رابط الدخول: https://example.test/access'] : null,
            'track_stock' => false,
            'stock' => 0,
            'weight_grams' => null,
        ]);
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => 'draft']);
    }
}
